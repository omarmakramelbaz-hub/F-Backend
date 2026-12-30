<?php

namespace App\Services\Trader;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * One trader's books. Every query carries his account, so no number of another trader can appear or change.
 * A balance is read from the other side: minus is what he owes the trader, plus is what the trader owes him.
 */
class TraderBooks
{
    public const CUSTOMER = 'customer';
    public const SUPPLIER = 'supplier';
    /** The operations of each side: the goods, then the money. */
    public const GOODS = [self::CUSTOMER => 'sale', self::SUPPLIER => 'purchase'];
    public const MONEY = [self::CUSTOMER => 'collect', self::SUPPLIER => 'pay'];
    /** What was between them before the program: he owes the trader, or the trader owes him. Never a profit or a loss. */
    public const OPENING = ['owes' => 'open_owes', 'has' => 'open_has'];

    private int $account;
    private ?array $profit = null;

    public function __construct(int $account) { $this->account = $account; }

    /** Digits typed in Arabic or English, with at most this many decimals, as a whole number; null when it is not one. */
    public static function scaled($value, int $decimals): ?int
    {
        $value = strtr(trim((string) $value), ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
            '٫'=>'.', '٬'=>'', ','=>'', ' '=>'']);
        if (!preg_match('/\A(\d{1,8})(?:\.(\d{1,'.$decimals.'}))?\z/', $value, $match)) return null;
        return (int) ($match[1].str_pad($match[2] ?? '', $decimals, '0'));
    }

    private function table(string $name) { return DB::table('trader_'.$name)->where('account_id', $this->account); }

    private function movements() { return $this->table('movements')->whereNull('voided_at'); }

    private static function name(string $value): string { return trim(preg_replace('/\s+/u', ' ', $value)); }

    // The people

    public function parties(string $kind): array
    {
        $sums = $this->movements()->whereNotNull('party_id')->groupBy('party_id', 'kind')
            ->get(['party_id', 'kind', DB::raw('SUM(total_cents) AS total')]);
        $balances = [];
        foreach ($sums as $sum) $balances[$sum->party_id] = ($balances[$sum->party_id] ?? 0) + self::signed($sum->kind, (int) $sum->total);
        return $this->table('parties')->where('kind', $kind)->orderBy('name')->get()->map(function ($row) use ($balances) {
            $row->balance = $balances[$row->id] ?? 0;
            return $row;
        })->all();
    }

    /** What an operation adds to the balance of the person it is with. */
    public static function signed(string $kind, int $total): int
    {
        return in_array($kind, ['sale', 'pay', 'withdraw', 'open_owes'], true) ? -$total : $total;
    }

    public function party(int $id): object
    {
        $row = $this->table('parties')->where('id', $id)->first();
        abort_unless($row, 404);
        return $row;
    }

    public function saveParty(string $kind, string $name, ?string $phone, ?int $id = null): int
    {
        $name = self::name($name);
        if ($this->table('parties')->where('kind', $kind)->where('name', $name)->where('id', '<>', $id ?? 0)->exists())
            throw ValidationException::withMessages(['name' => 'الاسم ده متسجل قبل كده.']);
        if ($id === null) return (int) DB::table('trader_parties')->insertGetId(['account_id' => $this->account, 'kind' => $kind, 'name' => $name, 'phone' => $phone,
            'created_at' => now(), 'updated_at' => now()]);
        $this->table('parties')->where('id', $id)->update(['name' => $name, 'phone' => $phone, 'updated_at' => now()]);
        return $id;
    }

    /** Written once for a person; a wrong one is cancelled first. */
    public function opening(int $party, string $side, int $amount, string $request): void
    {
        $this->party($party);
        if ($this->hasOpening($party)) throw ValidationException::withMessages(['opening' => 'الرصيد السابق متسجل. لو غلط، الغيه من العمليات وسجله تاني.']);
        $this->record(['kind' => self::OPENING[$side], 'party_id' => $party, 'total_cents' => $amount], $request);
    }

    public function hasOpening(int $party): bool
    {
        return $this->movements()->where('party_id', $party)->whereIn('kind', self::OPENING)->exists();
    }

    public function products(): array { return $this->table('products')->orderBy('name')->pluck('name')->all(); }

    private function product(string $name): int
    {
        $name = self::name($name);
        DB::table('trader_products')->insertOrIgnore(['account_id' => $this->account, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        return (int) $this->table('products')->where('name', $name)->value('id');
    }

    // The operations

    public function goods(string $kind, int $party, string $product, int $millis, int $price, int $discount, string $request): void
    {
        abort_unless($this->party($party)->kind === $kind, 404);
        $gross = (int) round($millis * $price / 1000);
        if ($gross < 1) throw ValidationException::withMessages(['price' => 'اكتب كمية وسعر أكبر من صفر.']);
        if ($discount > $gross) throw ValidationException::withMessages(['discount' => 'الخصم أكبر من قيمة البضاعة.']);
        DB::transaction(fn () => $this->record(['kind' => self::GOODS[$kind], 'party_id' => $party, 'product_id' => $this->product($product), 'quantity_millis' => $millis,
            'unit_price_cents' => $price, 'discount_cents' => $discount, 'total_cents' => $gross - $discount], $request));
    }

    public function money(string $kind, int $party, int $amount, ?string $note, string $request): void
    {
        abort_unless($this->party($party)->kind === $kind, 404);
        $this->record(['kind' => self::MONEY[$kind], 'party_id' => $party, 'total_cents' => $amount, 'note' => $note], $request);
    }

    public function expense(string $note, int $amount, string $request): void
    {
        $this->record(['kind' => 'expense', 'total_cents' => $amount, 'note' => $note], $request);
    }

    public function withdraw(int $partner, int $amount, string $request): void
    {
        $this->partner($partner);
        $this->record(['kind' => 'withdraw', 'partner_id' => $partner, 'total_cents' => $amount], $request);
    }

    /** The form's own number makes a double press, or a page sent again, one operation. */
    private function record(array $values, string $request): void
    {
        DB::table('trader_movements')->insertOrIgnore($values + ['account_id' => $this->account, 'request_id' => $request, 'created_at' => now(), 'updated_at' => now()]);
        abort_unless($this->table('movements')->where('request_id', $request)->exists(), 500, 'العملية ما اتسجلتش. جرّب تاني.');
        $this->profit = null;
    }

    public function void(int $id): void
    {
        abort_unless($this->table('movements')->where('id', $id)->exists(), 404);
        $this->table('movements')->where('id', $id)->whereNull('voided_at')->update(['voided_at' => now(), 'updated_at' => now()]);
        $this->profit = null;
    }

    /** A person's operations, newest first, each with the balance after it; cancelled ones change nothing. */
    public function statement(int $party): array
    {
        $balance = 0;
        $rows = $this->table('movements')->where('party_id', $party)->orderBy('id')->get()->map(function ($row) use (&$balance) {
            $row->signed = self::signed($row->kind, (int) $row->total_cents);
            if ($row->voided_at === null) $balance += $row->signed;
            $row->after = $balance;
            return $row;
        })->all();
        $names = $this->table('products')->pluck('name', 'id');
        foreach ($rows as $row) $row->product = $row->product_id ? $names[$row->product_id] ?? '' : null;
        return ['rows' => array_reverse($rows), 'balance' => $balance];
    }

    public function expenses(Carbon $month): array
    {
        $rows = $this->table('movements')->where('kind', 'expense')->where('created_at', '>=', $month->copy()->startOfMonth())
            ->where('created_at', '<', $month->copy()->startOfMonth()->addMonth())->orderByDesc('id')->get();
        return ['rows' => $rows->all(), 'total' => (int) $rows->whereNull('voided_at')->sum('total_cents')];
    }

    // The profit

    /**
     * Month by month: what was sold, less what those goods cost (their average purchase price), less the expenses.
     * A previous balance counts on the day it was written (the owner's choice): what they owed the trader is a gain, what he owed them a loss.
     * Goods still in stock are not a loss, and money paid between the trader and the others changes nothing here.
     */
    public function profit(): array
    {
        if ($this->profit !== null) return $this->profit;
        $months = []; $days = []; $stock = [];
        foreach ($this->movements()->whereIn('kind', ['sale', 'purchase', 'expense', 'open_owes', 'open_has'])->orderBy('id')
            ->get(['kind', 'product_id', 'quantity_millis', 'total_cents', 'created_at']) as $row) {
            $month = substr((string) $row->created_at, 0, 7);
            $months[$month] ??= ['sales' => 0, 'cost' => 0.0, 'expenses' => 0, 'opening' => 0];
            $day = substr((string) $row->created_at, 0, 10);
            $days[$day] ??= 0.0;
            $total = (int) $row->total_cents;
            if ($row->kind === 'expense') { $months[$month]['expenses'] += $total; $days[$day] -= $total; continue; }
            if (in_array($row->kind, self::OPENING, true)) { $before = -self::signed($row->kind, $total); $months[$month]['opening'] += $before; $days[$day] += $before; continue; }
            $item = &$stock[$row->product_id];
            $item ??= ['left' => 0, 'value' => 0.0, 'unit' => 0.0, 'known' => false];
            $quantity = (int) $row->quantity_millis;
            if ($row->kind === 'sale') {
                $months[$month]['sales'] += $total;
                $cost = $quantity * $item['unit'];
                $months[$month]['cost'] += $cost;
                $days[$day] += $total - $cost;
                $item['left'] -= $quantity; $item['value'] -= $cost;
            } else {
                $unit = $total / $quantity;
                if ($item['left'] < 0) {
                    // Sold before its purchase was written: those units get this purchase's price now.
                    $late = min($quantity, -$item['left']);
                    $fix = $late * ($unit - $item['value'] / $item['left']);
                    $months[$month]['cost'] += $fix;
                    $days[$day] -= $fix;
                    $item['value'] -= $fix;
                }
                $item['left'] += $quantity; $item['value'] += $total;
                $item['unit'] = $item['left'] > 0 ? $item['value'] / $item['left'] : ($item['known'] ? $item['unit'] : $unit);
                $item['known'] = true;
            }
            unset($item);
        }
        ksort($months);
        $sum = ['sales' => 0, 'cost' => 0, 'expenses' => 0, 'opening' => 0, 'net' => 0];
        foreach ($months as $key => $month) {
            $month['cost'] = (int) round($month['cost']);
            $month['net'] = $month['sales'] - $month['cost'] - $month['expenses'] + $month['opening'];
            foreach ($sum as $name => $value) $sum[$name] += $month[$name];
            $months[$key] = $month;
        }
        $names = $this->table('products')->pluck('name', 'id');
        $goods = []; $value = 0;
        foreach ($stock as $id => $item) {
            if ($item['left'] === 0) continue;
            $worth = $item['left'] > 0 ? (int) round($item['value']) : 0;
            $value += $worth;
            $goods[] = ['name' => $names[$id] ?? '', 'left' => $item['left'], 'value' => $worth];
        }
        return $this->profit = ['months' => array_reverse($months, true), 'days' => $days, 'total' => $sum, 'stock' => $goods, 'stock_value' => $value,
            'oversold' => array_values(array_map(fn ($item) => $item['name'], array_filter($goods, fn ($item) => $item['left'] < 0)))];
    }

    // The partners

    public function partners(): array
    {
        $taken = $this->movements()->where('kind', 'withdraw')->groupBy('partner_id')->pluck(DB::raw('SUM(total_cents)'), 'partner_id');
        $rates = $this->rates();
        return $this->table('partners')->orderBy('id')->get()->map(function ($row) use ($taken, $rates) {
            $row->rates = $rates[$row->id] ?? [];
            $row->share_bp = self::rateOn($row->rates, now()->format('Y-m-d'));
            $row->months = $this->shares($row->rates);
            $row->share = array_sum($row->months);
            $row->taken = (int) ($taken[$row->id] ?? 0);
            $row->balance = $row->share - $row->taken;
            return $row;
        })->all();
    }

    /** Every partner's percentages, by the day each one starts. */
    private function rates(): array
    {
        $rates = [];
        foreach ($this->table('partner_shares')->orderBy('from_day')->get() as $row) $rates[$row->partner_id][substr((string) $row->from_day, 0, 10)] = (int) $row->share_bp;
        return $rates;
    }

    private static function rateOn(array $rates, string $day): int
    {
        $rate = 0;
        foreach ($rates as $from => $share) if ($from <= $day) $rate = $share;
        return $rate;
    }

    /** The partner's part of every month: each day's profit or loss by the percentage he had on that day. */
    private function shares(array $rates): array
    {
        $months = [];
        foreach ($this->profit()['days'] as $day => $net) {
            $rate = self::rateOn($rates, (string) $day);
            if ($rate > 0) $months[substr((string) $day, 0, 7)] = ($months[substr((string) $day, 0, 7)] ?? 0) + $net * $rate / 10000;
        }
        krsort($months);
        return array_map(fn ($net) => (int) round($net), $months);
    }

    public function partner(int $id): object
    {
        foreach ($this->partners() as $partner) if ((int) $partner->id === $id) return $partner;
        abort(404);
    }

    public function withdrawals(int $partner): array
    {
        return $this->table('movements')->where('kind', 'withdraw')->where('partner_id', $partner)->orderByDesc('id')->get()->all();
    }

    /** A new partner, or his new percentage from a day on. Together they never pass 100% on any day. */
    public function savePartner(string $name, ?string $phone, int $percentage, string $from, ?int $id = null): void
    {
        if ($id !== null) $this->partner($id);
        DB::transaction(function () use ($name, $phone, $percentage, $from, $id) {
            DB::table('trader_accounts')->where('id', $this->account)->lockForUpdate()->first();
            $name = self::name($name);
            if ($this->table('partners')->where('id', '<>', $id ?? 0)->where('name', $name)->exists())
                throw ValidationException::withMessages(['name' => 'الاسم ده متسجل قبل كده.']);
            $rates = $this->rates();
            $mine = $rates[$id ?? 0] ?? [];
            $changed = self::rateOn($mine, $from) !== $percentage;
            if ($changed) {
                $mine[$from] = $percentage;
                ksort($mine);
                $rates[$id ?? 0] = $mine;
                $days = [];
                foreach ($rates as $list) foreach ($list as $day => $share) $days[$day] = true;
                foreach (array_keys($days) as $day) {
                    $sum = array_sum(array_map(fn ($list) => self::rateOn($list, (string) $day), $rates));
                    if ($sum > 10000 && self::rateOn($mine, (string) $day) > 0) {
                        $left = 10000 - $sum + self::rateOn($mine, (string) $day);
                        throw ValidationException::withMessages(['share' => 'مجموع نسب الشركاء هيعدّي 100% من يوم '.$day.'. أقصى نسبة ممكنة '.max(0, $left / 100).'%.']);
                    }
                }
            }
            $values = ['name' => $name, 'phone' => $phone, 'updated_at' => now()];
            if ($id === null) $id = (int) DB::table('trader_partners')->insertGetId($values + ['account_id' => $this->account, 'created_at' => now()]);
            else $this->table('partners')->where('id', $id)->update($values);
            if ($changed) DB::table('trader_partner_shares')->updateOrInsert(['account_id' => $this->account, 'partner_id' => $id, 'from_day' => $from],
                ['share_bp' => $percentage, 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    /** The latest operations of every kind, with the name each one is about. */
    public function recent(int $count = 6): array
    {
        $rows = $this->table('movements')->whereNull('voided_at')->orderByDesc('id')->limit($count)->get();
        $names = fn (string $table, string $column) => $this->table($table)->whereIn('id', $rows->pluck($column)->filter()->unique())->pluck('name', 'id');
        [$parties, $partners, $products] = [$names('parties', 'party_id'), $names('partners', 'partner_id'), $names('products', 'product_id')];
        foreach ($rows as $row) {
            $row->name = $parties[$row->party_id] ?? $partners[$row->partner_id] ?? null;
            $row->product = $products[$row->product_id] ?? null;
        }
        return $rows->all();
    }

    public function overview(): array
    {
        return ['customers' => -array_sum(array_column($this->parties(self::CUSTOMER), 'balance')),
            'suppliers' => array_sum(array_column($this->parties(self::SUPPLIER), 'balance')),
            'expenses' => $this->expenses(now())['total'], 'profit' => $this->profit(), 'partners' => $this->partners(), 'recent' => $this->recent()];
    }
}
