<?php

namespace App\Services\Dashboard;

use App\Services\GoServices\Money;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The owner cancels a cashier invoice recorded by mistake. Everything the sale did is undone in one transaction:
 * its cash leaves the drawer again (a «void» entry beside the original sale entry), the goods it took return to the
 * stock, and the invoice leaves the sales, the profit, the barber's commission and the customer's history. A full copy
 * stays in takeaway_order_voids with who cancelled it and why. An invoice counted in the branch's latest closed shift
 * is taken out of that same shift's report (ShiftAmendment); one in an older shift is not cancelled.
 */
class TakeawayVoid
{
    private TakeawayAccess $access;

    public function __construct(TakeawayAccess $access) { $this->access = $access; }

    public function ready(): bool { return Schema::hasTable('takeaway_order_voids'); }

    public function canVoid($actor): bool
    {
        return $actor && $this->ready() && DashboardAccountRole::isOwner($this->access->actor($actor));
    }

    /** Why this invoice cannot be cancelled, or null when it can. */
    public function blocker(object $order): ?string
    {
        $closing = app(ShiftAmendment::class)->closing($order->branch, 'pos', $order->id);
        return $closing ? app(ShiftAmendment::class)->blocker($closing) : null;
    }

    public function void(int $id, $reason, $actor): array
    {
        abort_unless($this->canVoid($actor), 403, 'إلغاء الفاتورة للمالك فقط.');
        $reason = trim((string) $reason);
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 300) {
            throw ValidationException::withMessages(['reason'=>'اكتب سبب الإلغاء (من 3 لـ 300 حرف).']);
        }
        $owner = $this->access->actor($actor);
        return DB::transaction(function () use ($id, $reason, $owner) {
            $order = DB::table('takeaway_orders')->where('id', $id)->first();
            abort_unless($order, 404, 'الفاتورة غير موجودة أو اتلغت قبل كده.');
            // The branch lock every sale and stock writer takes first, then the invoice itself.
            $this->access->branch($order->branch, $owner, true);
            $order = DB::table('takeaway_orders')->where('id', $id)->lockForUpdate()->first();
            abort_unless($order, 404, 'الفاتورة غير موجودة أو اتلغت قبل كده.');
            if ($blocker = $this->blocker($order)) abort(422, $blocker);

            $items = DB::table('takeaway_order_items')->where('order_id', $id)->orderBy('id')->get();
            $sale = DB::table('takeaway_till_entries')->where('order_id', $id)->lockForUpdate()->first();
            $cash = $sale ? (int) $sale->amount_cents : 0;
            $now = now('UTC');

            // The drawer: the sale's cash leaves it again.
            if ($sale) {
                $till = DB::table('takeaway_tills')->where('id', $sale->till_id)->lockForUpdate()->first();
                abort_unless($till, 409, 'خزنة الفاتورة غير موجودة.');
                $balance = (int) $till->balance_cents - $cash;
                DB::table('takeaway_tills')->where('id', $till->id)->update(['balance_cents'=>$balance, 'revision'=>(int) $till->revision + 1, 'updated_at'=>$now]);
                $key = (string) Str::uuid();
                DB::table('takeaway_till_entries')->insert([
                    'till_id'=>$till->id, 'branch'=>$order->branch, 'actor_id'=>$owner->id, 'order_id'=>null,
                    'request_key'=>$key, 'request_hash'=>hash('sha256', 'void:'.$id.':'.$key), 'kind'=>'void',
                    'amount_cents'=>-$cash, 'balance_cents'=>$balance, 'business_date'=>OperatingDay::date(),
                    'note'=>mb_substr('إلغاء فاتورة '.$this->number($order).' — '.$reason, 0, 500),
                    'metadata'=>json_encode(['voided_order_id'=>(int) $id, 'total_cents'=>(int) $order->total_cents, 'reason'=>$reason], JSON_UNESCAPED_UNICODE),
                    'created_at'=>$now, 'updated_at'=>$now,
                ]);
                // The sale entry stays in the register history; only its link to the removed invoice goes.
                DB::table('takeaway_till_entries')->where('id', $sale->id)->update(['order_id'=>null, 'updated_at'=>$now]);
            }

            // Counted in the latest closed shift: that shift's report loses it, the next shift never sees it.
            if ($closing = app(ShiftAmendment::class)->closing($order->branch, 'pos', $order->id)) {
                app(ShiftAmendment::class)->invoiceVoided($closing, $order, $cash, $this->number($order), (int) $owner->id);
            }

            // The stock it took, and its cost of goods sold.
            app(BranchInventory::class)->voidSale('pos', (string) $id, (int) $owner->id);

            // A dine-in or phone bill paid by this invoice is cancelled with it.
            if (Schema::hasTable('pos_service_tickets')) {
                DB::table('pos_service_tickets')->where('paid_order_id', $id)
                    ->update(['paid_order_id'=>null, 'status'=>'cancelled', 'revision'=>DB::raw('revision + 1'), 'updated_at'=>$now]);
            }

            // No feedback message for a sale that did not happen.
            if (Schema::hasTable('crm_purchases')) {
                DB::table('crm_purchases')->where('source_type', 'takeaway_orders')->where('source_id', (string) $id)
                    ->where('feedback_status', 'pending')->update(['feedback_status'=>'cancelled', 'updated_at'=>$now]);
            }

            DB::table('takeaway_order_voids')->insert([
                'order_id'=>$id, 'branch'=>$order->branch, 'cashier_id'=>$order->actor_id, 'request_key'=>$order->request_key,
                'number'=>mb_substr($this->number($order), 0, 60), 'business_date'=>$order->business_date,
                'total_cents'=>(int) $order->total_cents, 'cash_cents'=>$cash, 'voided_by'=>$owner->id, 'reason'=>$reason,
                'snapshot'=>json_encode(['order'=>$order, 'items'=>$items, 'till_entry'=>$sale], JSON_UNESCAPED_UNICODE),
                'created_at'=>$now, 'updated_at'=>$now,
            ]);
            DB::table('takeaway_order_items')->where('order_id', $id)->delete();
            DB::table('takeaway_orders')->where('id', $id)->delete();

            return ['success'=>true, 'number'=>$this->number($order), 'total'=>Money::decimal((int) $order->total_cents),
                'cash'=>Money::decimal($cash), 'branch'=>$order->branch];
        }, 3);
    }

    /** A cancelled invoice sent again under its operation number (a device retrying) is never recorded anew. */
    public function cancelled(string $branch, int $cashierId, string $requestKey): ?object
    {
        if (!$this->ready()) return null;
        return DB::table('takeaway_order_voids')->where('branch', $branch)->where('cashier_id', $cashierId)->where('request_key', $requestKey)->first();
    }

    private function number(object $order): string
    {
        return BranchOrderSequence::display($order, $order->branch, $order->channel ?? 'takeaway', 'TA-'.strtoupper(str_replace(':', '-', $order->branch)).'-'.str_pad((string) $order->id, 7, '0', STR_PAD_LEFT));
    }
}
