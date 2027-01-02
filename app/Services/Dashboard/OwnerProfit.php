<?php
namespace App\Services\Dashboard;

use App\Services\GoServices\Money;
use App\Support\ServiceBranches;
use Carbon\Carbon;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;

/**
 * Net profit for the primary owner, as he set it: sales (less the delivery service, which is the courier's) less the
 * cost of the goods sold (recipes × cost prices) and the branches' salaries, rent, ads, expenses and packaging per order.
 * Taxes are not deducted: the restaurants are exempt. The figures are kept on the goods page.
 */
class OwnerProfit
{
    private const PACKAGING = 'packaging_order_cents';
    private const EXPENSE_RULES = 'expense_included';
    private const ADS = 'ads_monthly';
    private const ADS_MONTHS = 6;
    private TakeawayAccess $access;
    private ?bool $ready = null;
    private ?array $costed = null;

    public function __construct(TakeawayAccess $access) { $this->access = $access; }

    public function ready(): bool
    {
        return $this->ready ??= Schema::hasTable('branch_fixed_costs') && Schema::hasTable('owner_profit_settings');
    }

    public function canManage($actor): bool
    {
        return $actor && DashboardAccountRole::isOwner($this->access->actor($actor));
    }

    private function setting(string $name, $default)
    {
        $value = DB::table('owner_profit_settings')->where('name', $name)->value('payload');
        return $value === null ? $default : json_decode($value, true);
    }

    private function putSetting(string $name, $value, int $actor): void
    {
        DB::table('owner_profit_settings')->updateOrInsert(['name'=>$name],
            ['payload'=>json_encode($value, JSON_UNESCAPED_UNICODE), 'actor_id'=>$actor, 'updated_at'=>now('UTC'), 'created_at'=>now('UTC')]);
    }

    /** Expense items already counted another way: salaries and advances (salaries come from the employees' pay), rent
     * and packaging (fixed amounts), and money the branch only passed on (a paid delivery-app order, cash collected).
     * Decided by the item's name as the expenses page shows it: the built-in items were renamed («أخرى» is «أوردر مدفوع
     * إنستا باي», «إيجار» is «توصيل مرتجع»…), so their keys say nothing about what they hold. */
    public static function excludedByDefault(string $key, string $name): bool
    {
        if (self::salesTransfer($name)) return true;
        return (bool) preg_match('/سل[فه]|^\s*سل\s|رواتب|مرتب|ايجار|إيجار|تغليف|تحصيل|مدفوع\s*تطبيق/u', $name);
    }

    /** Sales money recorded as an expense on its way to the owner: cash collected, and orders paid by InstaPay, Vodafone Cash
     * or a delivery app. It is never an expense, so it counts neither against profit nor in the expenses total. */
    public static function salesTransfer(string $name): bool
    {
        return (bool) preg_match('/تحصيل|مدفوع|[اإأ]نستا\s*باي|insta\s*pay|فودافون|vodafone/iu', $name);
    }

    /**
     * An entry described as «تحصيل …» is money leaving the drawer that is not an operating cost, whatever category it was
     * filed under: cash handed to the owner, or a supplier paid for goods (charged already as cost of goods sold).
     * An entry whose description starts «اوردر طلبات …» is an app order paid by card, filed under the wrong category: a
     * sales transfer, not a cost. «توصيل اوردر طلبات …» and the like stay counted, since only the start is matched.
     */
    public static function withoutCollections($query)
    {
        return $query->where(fn ($q) => $q->whereNull('description')->orWhere(function ($q) {
            $q->where('description', 'not like', '%تحصيل%');
            foreach (['اوردر', 'أوردر', 'إوردر', 'اوردرر', 'أوردرر'] as $word) $q->whereRaw('TRIM(description) NOT LIKE ?', [$word.' طلبات%']);
        }));
    }

    /** Buying goods: charged when the goods are sold (cost of goods sold), never again as an expense. */
    /** Rent paid from a drawer: each branch's rent is charged from its monthly rent setting, never again as an expense. */
    public static function rentPaid(string $name): bool
    {
        return (bool) preg_match('/ايجار|إيجار/u', $name);
    }

    /**
     * Rent written under another item («ايجار» in the miscellaneous expenses). Only the branch's own rent is meant: hiring
     * a car or a machine is an ordinary expense, so nothing but the month, the place or a number may follow the word.
     */
    public static function rentDescription(?string $description): bool
    {
        return (bool) preg_match('/^\s*(?:(?:دفع[ةه]?|باقي|باقى|جزء|نص|نصف)\s+(?:من\s+)?)?(?:ال)?[اإأ]يجار(?:\s+(?:(?:ال)?(?:فرع|محل|شهر|مكان)|يناير|فبراير|مارس|[اأإ]بريل|مايو|يوني[وه]|يولي[وه]|[اأإ]غسطس|سبتمبر|[اأإ]كتوبر|نوفمبر|ديسمبر|شبرا|المنصور[ةه]|المحل[ةه]|نبرو[هة])(?:\s.*)?)?[\s\d٠-٩.\/\\-]*$/u', (string) $description);
    }

    /**
     * Those entries between two days, as branch => category => cents, for the branches whose monthly rent is charged from
     * the setting: the same rent would otherwise come off the profit twice. A branch with no rent set keeps them.
     */
    private function rentUnderOtherItems(array $branches, string $fromDate, string $toDate): array
    {
        $out = [];
        foreach (DB::table('branch_expenses')->whereIn('branch', $branches)->where('status', 'approved')->whereBetween('occurred_on', [$fromDate, $toDate])
            ->where('description', 'like', '%يجار%')->where('description', 'not like', '%تحصيل%')->get(['branch', 'category', 'description', 'amount_cents']) as $x)
            if (self::rentDescription($x->description)) $out[$x->branch][(string) $x->category] = ($out[$x->branch][(string) $x->category] ?? 0) + (int) $x->amount_cents;
        return $out;
    }

    private function rentedBranches(): array
    {
        return DB::table('branch_fixed_costs')->where('rent_monthly_cents', '>', 0)->pluck('branch')->all();
    }

    /**
     * Buying goods the recipes already charge: a stock purchase item whose ingredient has a cost price is costed when
     * the dish is sold (cost of goods sold), so it is never an expense too. Items no recipe costs (oil, vinegar and
     * tahini for frying, garnish and keeping the goods) are ordinary expenses the owner ticks like any other.
     */
    public function goodsPurchase(string $key): bool
    {
        if (!isset(ExpenseStockPurchases::CATEGORIES[$key])) return false;
        if ($this->costed === null) {
            $this->costed = Schema::hasTable('stock_ingredients') && Schema::hasTable('stock_ingredient_prices')
                ? DB::table('stock_ingredients as i')->join('stock_ingredient_prices as p', 'p.ingredient_id', '=', 'i.id')
                    ->where('p.cost_cents', '>', 0)->pluck('i.name')->map(fn ($n) => trim((string) $n))->all()
                : [];
        }
        return in_array(ExpenseStockPurchases::ingredientName($key), $this->costed, true);
    }

    /** Expense categories that are sales transfers. */
    public function salesTransferKeys(): array
    {
        return array_keys(array_filter($this->names(), fn ($name) => self::salesTransfer((string) $name)));
    }

    private function names(): array
    {
        $names = [];
        foreach (BranchExpenses::CATEGORIES as $key) $names[$key] = __('expenses.cat_'.$key);
        foreach (ExpenseStockPurchases::CATEGORIES as $key => $name) $names[$key] = 'مشتريات '.$name;
        if (Schema::hasTable('branch_expense_categories')) foreach (DB::table('branch_expense_categories')->get(['id', 'name']) as $row) $names['custom_'.$row->id] = $row->name;
        // The names the expenses page shows, renamed built-in items included.
        try { foreach (app(ExpenseCategories::class)->options() as $key => $name) if (is_string($name) && trim($name) !== '') $names[$key] = $name; }
        catch (\Throwable $e) { /* the defaults above */ }
        return $names;
    }

    /** Every expense item used in the last 90 days, with its last 30 days and whether it counts against profit. */
    private function expenseItems(array $rules): array
    {
        $names = $this->names(); $today = Carbon::parse(OperatingDay::date(), 'Africa/Cairo');
        $totals = self::withoutCollections(DB::table('branch_expenses'))->where('status', 'approved')->where('occurred_on', '>=', $today->copy()->subDays(89)->toDateString())
            ->select('category')->selectRaw('SUM(CASE WHEN occurred_on >= ? THEN amount_cents ELSE 0 END) AS month_cents', [$today->copy()->subDays(29)->toDateString()])
            ->groupBy('category')->get();
        $rent = [];
        foreach ($this->rentUnderOtherItems($this->rentedBranches(), $today->copy()->subDays(29)->toDateString(), $today->toDateString()) as $byCategory)
            foreach ($byCategory as $key => $cents) $rent[$key] = ($rent[$key] ?? 0) + $cents;
        $items = [];
        foreach ($totals as $row) {
            $key = (string) $row->category; $name = $names[$key] ?? $key; $default = !self::excludedByDefault($key, $name); $transfer = self::salesTransfer($name); $goods = !$transfer && $this->goodsPurchase($key); $rentPaid = !$transfer && !$goods && self::rentPaid($name);
            if (!$rentPaid) $row->month_cents = max(0, (int) $row->month_cents - ($rent[$key] ?? 0));
            $items[] = ['key'=>$key, 'name'=>$name, 'month'=>Money::decimal((int) $row->month_cents), 'month_cents'=>(int) $row->month_cents,
                'default_included'=>$default, 'sales_transfer'=>$transfer, 'goods_purchase'=>$goods, 'rent_paid'=>$rentPaid, 'included'=>!$transfer && !$goods && !$rentPaid && (array_key_exists($key, $rules) ? (bool) $rules[$key] : $default)];
        }
        usort($items, fn ($a, $b) => $b['month_cents'] <=> $a['month_cents']);
        return $items;
    }

    private function branches($actor): array
    {
        return array_values(array_filter($this->access->branches($actor), fn ($b) => $b['kind'] === 'f'));
    }

    public function settings($actor): array
    {
        abort_unless($this->canManage($actor), 403);
        abort_unless($this->ready(), 503, 'حساب صافي الربح يحتاج تحديث قاعدة البيانات.');
        $rents = DB::table('branch_fixed_costs')->pluck('rent_monthly_cents', 'branch');
        $salaries = $this->payrollCosts(array_column($this->branches($actor), 'value'), substr(OperatingDay::date(), 0, 7).'-01', OperatingDay::date());
        $branches = array_map(fn ($b) => ['value'=>$b['value'], 'name'=>$b['name'],
            'rent'=>isset($rents[$b['value']]) && (int) $rents[$b['value']] > 0 ? Money::decimal((int) $rents[$b['value']]) : '',
            'salaries'=>Money::decimal($salaries[$b['value']] ?? 0)], $this->branches($actor));
        $packaging = $this->setting(self::PACKAGING, null);
        return ['success'=>true, 'branches'=>$branches, 'month_days'=>Carbon::parse(OperatingDay::date(), 'Africa/Cairo')->daysInMonth,
            'packaging'=>$packaging === null ? '' : Money::decimal((int) $packaging),
            'ads'=>$this->adsForm(array_column($branches, 'value')),
            'expenses'=>$this->expenseItems((array) $this->setting(self::EXPENSE_RULES, []))];
    }

    /** The months an ad spend can be entered for, newest first, with what is saved for each branch. */
    private function adsForm(array $branches): array
    {
        $saved = (array) $this->setting(self::ADS, []); $out = [];
        foreach ($this->adsMonths() as $month) {
            $values = [];
            foreach ($branches as $branch) $values[$branch] = (int) ($saved[$month][$branch] ?? 0) > 0 ? Money::decimal((int) $saved[$month][$branch]) : '';
            $out[] = ['month'=>$month, 'branches'=>$values];
        }
        return $out;
    }

    private function adsMonths(): array
    {
        $first = Carbon::parse(substr(OperatingDay::date(), 0, 7).'-01', 'Africa/Cairo');
        return array_map(fn ($back) => $first->copy()->subMonths($back)->format('Y-m'), range(0, self::ADS_MONTHS - 1));
    }

    private function amount($value, string $field): ?int
    {
        $value = trim(strtr((string) $value, ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9','٫'=>'.', ','=>'']));
        if ($value === '') return null;
        try { $cents = Money::minor($value); }
        catch (\InvalidArgumentException $e) { throw ValidationException::withMessages([$field=>'أدخل مبلغ صحيح بالجنيه.']); }
        if ($cents < 0 || $cents > 100000000) throw ValidationException::withMessages([$field=>'المبلغ من صفر لحد مليون جنيه.']);
        return $cents;
    }

    public function save(array $values, $actor): array
    {
        abort_unless($this->canManage($actor), 403);
        abort_unless($this->ready(), 503, 'حساب صافي الربح يحتاج تحديث قاعدة البيانات.');
        $actorId = (int) $this->access->actor($actor)->id;
        $branches = array_column($this->branches($actor), 'value');
        $rents = [];
        foreach ((array) ($values['rents'] ?? []) as $branch => $value) {
            abort_unless(in_array($branch, $branches, true), 422, 'فرع غير معروف.');
            $rents[$branch] = $this->amount($value, 'rents.'.$branch);
        }
        $packaging = array_key_exists('packaging', $values) ? $this->amount($values['packaging'], 'packaging') : false;
        $rules = null;
        if (isset($values['expenses']) && is_array($values['expenses'])) {
            $rules = [];
            foreach ($values['expenses'] as $key => $included) {
                abort_unless(is_string($key) && preg_match('/^[a-z0-9_]{1,40}$/D', $key), 422, 'بند مصروف غير صالح.');
                $rules[$key] = filter_var($included, FILTER_VALIDATE_BOOLEAN);
            }
        }
        $ads = [];
        foreach ((array) ($values['ads'] ?? []) as $month => $amounts) {
            abort_unless(in_array($month, $this->adsMonths(), true) && is_array($amounts), 422, 'شهر إعلانات غير صالح.');
            foreach ($amounts as $branch => $value) {
                abort_unless(in_array($branch, $branches, true), 422, 'فرع غير معروف.');
                $ads[$month][$branch] = $this->amount($value, 'ads.'.$month.'.'.$branch) ?? 0;
            }
        }
        DB::transaction(function () use ($rents, $packaging, $rules, $ads, $actorId) {
            $now = now('UTC');
            foreach ($rents as $branch => $cents) DB::table('branch_fixed_costs')->updateOrInsert(['branch'=>$branch], ['rent_monthly_cents'=>$cents ?? 0, 'actor_id'=>$actorId, 'updated_at'=>$now, 'created_at'=>$now]);
            if ($packaging !== false) {
                if ($packaging === null) DB::table('owner_profit_settings')->where('name', self::PACKAGING)->delete();
                else $this->putSetting(self::PACKAGING, $packaging, $actorId);
            }
            if ($rules !== null) $this->putSetting(self::EXPENSE_RULES, $rules, $actorId);
            if ($ads) {
                $saved = (array) $this->setting(self::ADS, []);
                foreach ($ads as $month => $amounts) $saved[$month] = array_filter(array_merge($saved[$month] ?? [], $amounts));
                $this->putSetting(self::ADS, array_filter($saved), $actorId);
            }
        });
        return $this->settings($actor);
    }

    /**
     * Profit for the given branches and operating days. $sales holds, per branch key, the period's gross, delivery and
     * order count exactly as the home overview counted them, so profit and the sales figure always agree.
     * The total is the food branches'. A service branch (the barber shop) has its own business and its own costs: it
     * keeps its row and comes back in «separate», outside the total, unless only service branches were asked for.
     */
    public function compute(array $sales, string $fromDate, string $toDate): ?array
    {
        if (!$this->ready()) return null;
        $keys = array_keys($sales);
        $empty = ['gross_cents'=>0, 'delivery_cents'=>0, 'orders'=>0, 'goods_cents'=>0, 'salaries_cents'=>0, 'rent_cents'=>0,
            'packaging_cents'=>0, 'ads_cents'=>0, 'expenses_cents'=>0, 'net_cents'=>0];
        $rows = [];
        foreach ($sales as $key => $s) $rows[$key] = ['gross_cents'=>(int) $s['gross_cents'], 'delivery_cents'=>(int) $s['delivery_cents'], 'orders'=>(int) $s['count']] + $empty;

        // Rent and ads: each month's amount spread over its days.
        $ads = (array) $this->setting(self::ADS, []);
        $months = [];
        for ($day = Carbon::parse($fromDate, 'Africa/Cairo'); $day->toDateString() <= $toDate; $day->addDay()) $months[$day->format('Y-m')][] = $day->toDateString();
        $rents = DB::table('branch_fixed_costs')->whereIn('branch', $keys)->pluck('rent_monthly_cents', 'branch');
        foreach ($months as $month => $days) {
            $length = Carbon::parse($month.'-01', 'Africa/Cairo')->daysInMonth;
            foreach ($keys as $key) {
                $rows[$key]['rent_cents'] += intdiv((int) ($rents[$key] ?? 0) * count($days), $length);
                $rows[$key]['ads_cents'] += intdiv((int) ($ads[$month][$key] ?? 0) * count($days), $length);
            }
        }
        foreach ($this->payrollCosts($keys, $fromDate, $toDate) as $key => $cents) $rows[$key]['salaries_cents'] += $cents;
        $goods = $this->goodsSold($keys, $fromDate, $toDate);
        foreach ($goods['branches'] as $key => $cents) $rows[$key]['goods_cents'] += $cents;

        // Packaging per order, and the expense items that count.
        $packaging = (int) $this->setting(self::PACKAGING, 0);
        $rules = (array) $this->setting(self::EXPENSE_RULES, []);
        $names = $this->names();
        $expenses = self::withoutCollections(DB::table('branch_expenses'))->whereIn('branch', $keys)->where('status', 'approved')
            ->whereBetween('occurred_on', [$fromDate, $toDate])->select('branch', 'category')->selectRaw('SUM(amount_cents) AS amount')->groupBy('branch', 'category')->get();
        $rentTwice = $this->rentUnderOtherItems($rents->filter(fn ($v) => (int) $v > 0)->keys()->all(), $fromDate, $toDate);
        foreach ($expenses as $x) {
            $key = (string) $x->category;
            $counts = !self::salesTransfer($names[$key] ?? '') && !$this->goodsPurchase($key) && !self::rentPaid($names[$key] ?? '') && (array_key_exists($key, $rules) ? (bool) $rules[$key] : !self::excludedByDefault($key, $names[$key] ?? ''));
            if ($counts) $rows[$x->branch]['expenses_cents'] += (int) $x->amount - ($rentTwice[$x->branch][$key] ?? 0);
        }
        $total = $empty;
        $separate = array_values(array_filter($keys, fn ($key) => ServiceBranches::is($key)));
        if (count($separate) === count($keys)) $separate = [];
        foreach ($rows as $key => &$r) {
            $r['packaging_cents'] = $r['orders'] * $packaging;
            $r['net_cents'] = $r['gross_cents'] - $r['delivery_cents'] - $r['goods_cents'] - $r['salaries_cents'] - $r['rent_cents'] - $r['packaging_cents'] - $r['ads_cents'] - $r['expenses_cents'];
            if (!in_array($key, $separate, true)) foreach ($empty as $field => $_) $total[$field] += $r[$field];
        }
        unset($r);
        return ['ready'=>true, 'total'=>$total, 'branches'=>$rows, 'separate'=>$separate, 'packaging_set'=>$packaging > 0,
            'goods_lines'=>$goods['lines'], 'goods_coverage'=>$goods['lines'] ? round($goods['covered'] * 100 / $goods['lines'], 1) : null,
            'rent_set'=>$rents->filter(fn ($v) => (int) $v > 0)->count() > 0];
    }

    /**
     * What each branch's employees earned on these days, exactly as the payroll sheet accrues it: each day worked is the
     * month's salary over the month's days (part-time contracts at their share of the full day, leave days at the full
     * rate since their deduction is recorded separately), plus that day's bonuses and minus its deductions. Advances are
     * part of the salary already paid out, so they cost nothing more. Days after the current operating day accrue nothing.
     */
    private function payrollCosts(array $keys, string $fromDate, string $toDate): array
    {
        if (!$keys || !Schema::hasTable('branch_employees') || !Schema::hasTable('branch_employee_salaries')) return [];
        $toDate = min($toDate, OperatingDay::date());
        if ($toDate < $fromDate) return [];
        $employees = DB::table('branch_employees')->whereIn('branch', $keys)->get(['id', 'branch', 'hired_on', 'left_on', 'active'])->keyBy('id');
        if (!$employees->count()) return [];
        $ids = $employees->keys()->all();
        $salaries = DB::table('branch_employee_salaries')->whereIn('employee_id', $ids)->orderBy('effective_month')->get()->groupBy('employee_id');
        $hours = Schema::hasTable('branch_employee_pay_hours')
            ? DB::table('branch_employee_pay_hours')->whereIn('employee_id', $ids)->orderBy('effective_month')->get()->groupBy('employee_id') : collect();
        $entries = Schema::hasTable('branch_employee_entries')
            ? DB::table('branch_employee_entries')->whereIn('employee_id', $ids)->whereBetween('day', [$fromDate, $toDate])->whereNull('voided_at')
                ->whereIn('kind', ['bonus', 'deduction'])->get(['employee_id', 'day', 'kind', 'amount_cents', 'source_key']) : collect();
        $leave = [];
        foreach ($entries as $x) if ($x->kind === 'deduction' && $x->source_key === 'attendance.leave') $leave[$x->employee_id][$x->day] = true;
        $stopped = [];
        if (EmployeeSuspension::ready()) foreach (DB::table('branch_employee_suspensions')->whereIn('employee_id', $ids)->where('starts_on', '<=', $toDate)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $fromDate))->get() as $s)
            for ($d = Carbon::parse(max($fromDate, substr($s->starts_on, 0, 10))), $end = min($toDate, $s->ends_on ? substr($s->ends_on, 0, 10) : $toDate); $d->toDateString() <= $end; $d->addDay())
                $stopped[$s->employee_id][$d->toDateString()] = true;
        $out = []; $full = [];
        for ($day = Carbon::parse($fromDate, 'Africa/Cairo'); $day->toDateString() <= $toDate; $day->addDay()) {
            $date = $day->toDateString(); $month = $day->format('Y-m'); $length = $day->daysInMonth;
            foreach ($employees as $e) {
                if (!$e->active && !$e->left_on) continue;
                if ($date < $e->hired_on || ($e->left_on && $date > $e->left_on)) continue;
                if (isset($stopped[$e->id][$date])) continue;
                $salary = 0;
                foreach ($salaries[$e->id] ?? [] as $row) if ($row->effective_month <= $month) $salary = (int) $row->amount_cents;
                if (!$salary) continue;
                $fullMinutes = $full[$e->branch][$month] ??= EmployeePayHours::branch($e->branch, $month)['full_time_minutes'];
                $scheduled = null;
                foreach ($hours[$e->id] ?? [] as $row) if ($row->effective_month <= $month) $scheduled = $row->scheduled_minutes === null ? null : (int) $row->scheduled_minutes;
                $minutes = isset($leave[$e->id][$date]) || $scheduled === null ? $fullMinutes : min($fullMinutes, $scheduled);
                $out[$e->branch] = ($out[$e->branch] ?? 0) + intdiv($salary * $minutes + intdiv($length * $fullMinutes, 2), $length * $fullMinutes);
            }
        }
        foreach ($entries as $x) {
            $branch = $employees[$x->employee_id]->branch;
            $out[$branch] = ($out[$branch] ?? 0) + ($x->kind === 'bonus' ? 1 : -1) * (int) $x->amount_cents;
        }
        return $out;
    }

    /**
     * Cost of the goods sold on these operating days: every completed invoice and app order keeps the recipe it was
     * deducted by, so each line costs its ingredients at the owner's cost prices. A line is covered when it has a recipe
     * and every ingredient in it has a cost price; the share of covered lines says how complete the figure is.
     */
    private function goodsSold(array $keys, string $fromDate, string $toDate): array
    {
        $out = ['branches'=>[], 'lines'=>0, 'covered'=>0];
        if (!$keys || !Schema::hasTable('branch_recipe_sales') || !Schema::hasTable('stock_ingredient_prices')) return $out;
        $costs = DB::table('stock_ingredient_prices')->whereNotNull('cost_cents')->pluck('cost_cents', 'ingredient_id')->map(fn ($v) => (int) $v)->all();
        $from = OperatingDay::start($fromDate)->copy()->utc()->toDateTimeString();
        $until = OperatingDay::end($toDate)->copy()->utc()->toDateTimeString();
        DB::table('branch_recipe_sales')->whereIn('branch', $keys)->whereIn('source_type', ['pos', 'app'])
            ->where('created_at', '>=', $from)->where('created_at', '<', $until)->select('id', 'branch', 'snapshot')
            ->chunkById(500, function ($rows) use (&$out, $costs) {
                foreach ($rows as $row) {
                    $snapshot = json_decode((string) $row->snapshot, true);
                    foreach ($snapshot['lines'] ?? [] as $line) {
                        $out['lines']++;
                        $components = $line['recipe']['components'] ?? [];
                        $qty = (int) ($line['quantity_millis'] ?? 0);
                        $known = (bool) $components; $cents = 0;
                        foreach ($components as $c) {
                            $cost = $costs[(int) ($c['ingredient_id'] ?? 0)] ?? null;
                            if ($cost === null) { $known = false; continue; }
                            // quantity_units are millionths of a kilo or piece per one unit sold; quantity_millis thousandths of units.
                            $units = intdiv((int) $c['quantity_units'] * $qty + 500, 1000); $cents += intdiv($units * $cost + 500000, 1000000);
                        }
                        if ($known) $out['covered']++;
                        $out['branches'][$row->branch] = ($out['branches'][$row->branch] ?? 0) + $cents;
                    }
                }
            });
        return $out;
    }

    /**
     * Goods a branch will run out of soon: its balance against what it sold a day on average over the last 7 days.
     * @return array<int,array{branch:string,name:string,days:float,unit:string}>
     */
    public function forecasts(array $keys, int $withinDays = 3): array
    {
        if (!Schema::hasTable('branch_inventory_movements') || !Schema::hasTable('branch_inventory')) return [];
        $since = OperatingDay::start(Carbon::parse(OperatingDay::date(), 'Africa/Cairo')->subDays(6)->toDateString())->utc()->toDateTimeString();
        $rates = DB::table('branch_inventory_movements')->whereIn('branch', $keys)->whereIn('source_type', ['pos', 'app'])->where('created_at', '>=', $since)
            ->select('branch', 'ingredient_id')->selectRaw('-SUM(quantity_units) AS units')->groupBy('branch', 'ingredient_id')->get();
        $stock = DB::table('branch_inventory')->whereIn('branch', $keys)->get()->keyBy(fn ($r) => $r->branch.'|'.$r->ingredient_id);
        $items = DB::table('stock_ingredients')->get()->keyBy('id');
        $out = [];
        foreach ($rates as $r) {
            $daily = (int) $r->units / 7; $row = $stock[$r->branch.'|'.$r->ingredient_id] ?? null; $item = $items[$r->ingredient_id] ?? null;
            if ($daily <= 0 || !$row || !$item || (int) $row->quantity_units <= 0) continue;
            $days = (int) $row->quantity_units / $daily;
            if ($days <= $withinDays) $out[] = ['branch'=>$r->branch, 'name'=>$item->name, 'days'=>round($days, 1), 'unit'=>$item->unit];
        }
        usort($out, fn ($a, $b) => $a['days'] <=> $b['days']);
        return array_slice($out, 0, 6);
    }
}
