<?php

namespace App\Services\Dashboard;

use App\Services\GoServices\Money;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * A cashier invoice or an approved expense cancelled after its shift was closed is corrected inside that same
 * shift, not carried into the next one. Each shift opens with the expected cash (expected_cents) and drawer anchor
 * (till_balance_cents) of the one before it, so an invoice cancelled in an older shift also moves the opening and
 * expected cash of every shift closed after it; their sales stay as they are. The open shift reads both from the
 * latest closing, so the cancellation's cash movement stays out of its count. A shift whose drawer was reset, or that
 * has such a shift after it, is never rewritten. An expense is corrected only in the latest closed shift. Every
 * correction is saved in the shift's snapshot under «amendments».
 */
class ShiftAmendment
{
    /** The closed shift that counted this source, or null. */
    public function closing(string $branch, string $source, $sourceId): ?object
    {
        if (!Schema::hasTable('branch_shift_sources') || !Schema::hasTable('branch_shift_closings')) return null;
        // A store's order is counted in Shubra's shift (BranchShiftClosing::build).
        $id = DB::table('branch_shift_sources')->whereIn('branch', array_values(array_unique([$branch, FasakhanstaStoreFulfillment::branch($branch)])))->where('source', $source)->where('source_id', $sourceId)->value('closing_id');
        return $id ? DB::table('branch_shift_closings')->where('id', $id)->first() : null;
    }

    /** Why this closed shift cannot be corrected, or null when it can. */
    public function blocker(object $closing): ?string
    {
        $snapshots = DB::table('branch_shift_closings')->where('branch', $closing->branch)->where('sequence', '>=', $closing->sequence)->orderBy('sequence')->pluck('snapshot');
        foreach ($snapshots as $snapshot) {
            if (isset((json_decode($snapshot, true) ?: [])['till_reset'])) return 'الدرج اتصفّر في الوردية دي أو في وردية بعدها؛ لا يمكن تعديلها.';
        }
        return null;
    }

    private function isLatest(object $closing): bool
    {
        return !DB::table('branch_shift_closings')->where('branch', $closing->branch)->where('sequence', '>', $closing->sequence)->exists();
    }

    /** A cancelled cashier invoice leaves its closed shift's sales, cash and expected cash. */
    public function invoiceVoided(object $closing, object $order, int $tillCash, string $label, int $actorId): void
    {
        $total = (int) $order->total_cents; $delivery = (int) ($order->delivery_cents ?? 0);
        $cash = $order->payment_method === 'cash' ? $total : 0;
        if ($order->payment_method === 'mixed') foreach (json_decode($order->tenders_snapshot ?? '[]', true) ?: [] as $part) if (($part['method'] ?? '') === 'cash') $cash += (int) $part['amount_cents'];
        $cashDelivery = $order->payment_method === 'cash' ? $delivery : 0;
        $channel = in_array($order->channel ?? null, ['dine', 'phone'], true) ? $order->channel : 'takeaway';
        $this->apply($closing, [
            'channel'=>$channel, 'gross'=>-$total, 'delivery'=>-$delivery, 'cash_sales'=>-$cash, 'noncash_sales'=>-($total - $cash),
            'cash_delivery'=>-$cashDelivery, 'till'=>-$tillCash, 'expected'=>-$tillCash + $cashDelivery,
        ], ['kind'=>'invoice_void', 'ref'=>$label, 'amount'=>Money::decimal($total)], $actorId);
    }

    /**
     * An approved expense voided after its shift closed: its refund belongs to that shift. Called with the void's
     * command id; does nothing when the expense was not counted in the branch's latest closed shift.
     */
    public function expenseVoided(int $voidCommandId, int $actorId): bool
    {
        if (!Schema::hasTable('branch_shift_sources')) return false;
        $void = DB::table('branch_expense_commands')->where('id', $voidCommandId)->where('kind', 'void')->first();
        if (!$void || DB::table('branch_shift_sources')->where('branch', $void->branch)->where('source', 'expense')->where('source_id', $void->id)->exists()) return false;
        $counted = DB::table('branch_expense_commands')->where('branch', $void->branch)->where('expense_id', $void->expense_id)->where('id', '<', $void->id)->where('kind', '!=', 'void')->pluck('id');
        $closingId = DB::table('branch_shift_sources')->where('branch', $void->branch)->where('source', 'expense')->whereIn('source_id', $counted)->value('closing_id');
        if (!$closingId) return false;
        $closing = DB::table('branch_shift_closings')->where('id', $closingId)->first();
        if (!$closing || !$this->isLatest($closing) || $this->blocker($closing)) return false;
        $row = json_decode($void->snapshot, true) ?: [];
        $amount = (int) ($row['amount_cents'] ?? 0); $cash = ($row['payment_method'] ?? '') === 'cash' ? $amount : 0;
        $this->apply($closing, ['expenses'=>-$amount, 'cash_expenses'=>-$cash, 'till'=>$cash, 'expected'=>$cash],
            ['kind'=>'expense_void', 'ref'=>'EXP-'.str_pad((string) $void->expense_id, 6, '0', STR_PAD_LEFT), 'amount'=>Money::decimal($amount)], $actorId);
        DB::table('branch_shift_sources')->insert(['closing_id'=>$closing->id, 'branch'=>$void->branch, 'source'=>'expense', 'source_id'=>$void->id]);
        return true;
    }

    private function apply(object $closing, array $d, array $note, int $actorId): void
    {
        $rows = DB::table('branch_shift_closings')->where('branch', $closing->branch)->where('sequence', '>=', $closing->sequence)->orderBy('sequence')->lockForUpdate()->get();
        $note += ['by'=>$actorId, 'at'=>now('UTC')->toDateTimeString()];
        $this->correct($rows->shift(), $d, $note);
        // The shifts closed after it opened with this cash: only their opening and expected cash move.
        $carried = ['opening'=>$d['expected'] ?? 0, 'till'=>$d['till'] ?? 0, 'expected'=>$d['expected'] ?? 0];
        foreach ($rows as $later) $this->correct($later, $carried, $note + ['from_sequence'=>(int) $closing->sequence]);
    }

    private function correct(object $closing, array $d, array $note): void
    {
        $s = json_decode($closing->snapshot, true) ?: [];
        $add = function (string $key, int $cents) use (&$s) { if ($cents !== 0 || isset($s[$key])) $s[$key] = Money::decimal($this->cents($s[$key] ?? 0) + $cents); };
        if (isset($d['channel'])) {
            $c = $s['channels'][$d['channel']] ?? ['count'=>0, 'gross'=>'0.00', 'delivery'=>'0.00', 'net'=>'0.00'];
            $c['count'] = max(0, (int) $c['count'] - 1);
            foreach (['gross'=>$d['gross'], 'delivery'=>$d['delivery'], 'net'=>$d['gross'] - $d['delivery']] as $k=>$v) $c[$k] = Money::decimal($this->cents($c[$k] ?? 0) + $v);
            $s['channels'][$d['channel']] = $c;
        }
        $gross = $d['gross'] ?? 0; $delivery = $d['delivery'] ?? 0; $expenses = $d['expenses'] ?? 0;
        $add('sales_total', $gross); $add('delivery_total', $delivery); $add('expenses_total', $expenses);
        $add('net_sales', $gross - $delivery - $expenses);
        $add('cash_sales', $d['cash_sales'] ?? 0); $add('noncash_sales', $d['noncash_sales'] ?? 0);
        $add('cash_delivery', $d['cash_delivery'] ?? 0); $add('cash_expenses', $d['cash_expenses'] ?? 0);
        $add('opening_cash', $d['opening'] ?? 0);
        $expected = (int) $closing->expected_cents + (int) ($d['expected'] ?? 0);
        $variance = (int) $closing->counted_cents - $expected;
        $s['expected_cash'] = Money::decimal($expected); $s['next_shift_opening_cash'] = Money::decimal($expected);
        $s['variance'] = Money::decimal($variance); $s['variance_label'] = $variance === 0 ? 'مطابق' : ($variance > 0 ? 'زيادة' : 'عجز');
        $s['amendments'][] = $note;
        DB::table('branch_shift_closings')->where('id', $closing->id)->update([
            'expected_cents'=>$expected, 'variance_cents'=>$variance,
            'till_balance_cents'=>(int) $closing->till_balance_cents + (int) ($d['till'] ?? 0),
            'snapshot'=>json_encode($s, JSON_UNESCAPED_UNICODE), 'updated_at'=>now('UTC'),
        ]);
    }

    private function cents($amount): int { return (int) round(((float) str_replace(',', '', (string) $amount)) * 100); }
}
