<?php

namespace App\Services\Clients;

use App\Models\User;
use App\Services\Dashboard\DashboardLoginIdentity;
use App\Support\HostedRestaurant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The restaurants whose dashboards open from this site (App\Support\HostedRestaurant): preparing a new one's empty
 * database, and finding whose account signs in on the shared page. Runs on the main owner's own dashboard only.
 */
class HostedRestaurants
{
    /** Kept in erp_clients.domain, which must be unique: these restaurants have no address of their own. */
    public const NO_DOMAIN = '.hosted';
    private const ENTRY_SECONDS = 120;

    public static function ready(): bool
    {
        return ClientRegistry::enabled() && Schema::hasTable('erp_clients') && Schema::hasColumn('erp_clients', 'hosted_ready_at');
    }

    public function newCode(): string
    {
        do $code = 'r'.Str::lower(Str::random(9)); while (DB::table('erp_clients')->where('code', $code)->exists());
        return $code;
    }

    public static function database(string $code): string
    {
        return config('client.database_prefix').str_replace('-', '_', $code);
    }

    /**
     * The restaurant's empty database, folders and owner account. One that stopped half way is started again from
     * nothing; one that was ever ready is never touched here.
     */
    public function prepare(object $row, string $password): void
    {
        abort_unless($row->hosted && $row->hosted_ready_at === null, 409, 'المطعم ده متجهز بالفعل.');
        @set_time_limit(300);
        ignore_user_abort(true);
        $lock = Cache::lock('hosted-restaurant:'.$row->code, 300);
        abort_unless($lock->get(), 409, 'المطعم ده بيتجهز دلوقتي. استنى دقيقة وحدّث الصفحة.');
        try {
            $current = DB::table('erp_clients')->where('id', $row->id)->first();
            abort_unless($current && $current->hosted_ready_at === null, 409, 'المطعم ده متجهز بالفعل.');
            $database = self::database($row->code);
            $exists = DB::select('SELECT 1 FROM information_schema.schemata WHERE schema_name = ?', [$database]) !== [];
            if ($exists && !$current->hosted_started) throw new \RuntimeException('A database with this name is already there: '.$database);
            DB::table('erp_clients')->where('id', $row->id)->update(['hosted_started' => true]);
            // Only a half-made one of ours: it was started here and never became ready.
            if ($exists) DB::statement('DROP DATABASE `'.$database.'`');
            DB::statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            HostedRestaurant::save($this->profile($current));
            HostedRestaurant::within($row->code, fn () => app(BlankCopy::class)
                ->install((string) $current->owner_name, (string) $current->owner_email, $password));
            DB::table('erp_clients')->where('id', $row->id)->update(['hosted_ready_at' => now('UTC')]);
        } finally {
            $lock->release();
        }
    }

    /** The name everywhere in the restaurant's dashboard and on its receipts. */
    public function refresh(object $row): void
    {
        $old = HostedRestaurant::profile($row->code) ?? [];
        $new = $this->profile($row) + $old;
        if ($new != $old) HostedRestaurant::save($new);
    }

    private function profile(object $row): array
    {
        return ['code' => $row->code, 'name' => $row->name, 'database' => self::database($row->code)];
    }

    /** A new password for the owner; a device that remembered the old sign-in asks for it again. */
    public function resetOwner(object $row, string $password): void
    {
        abort_unless($row->hosted && $row->hosted_ready_at !== null, 409, 'المطعم ده لسه ما اتجهزش.');
        $changed = DB::table(DB::raw('`'.self::database($row->code).'`.`users`'))->where('id', 1)->where('account_type', 'admin')
            ->update(['password' => Hash::make($password), 'remember_token' => null]);
        abort_unless($changed === 1, 409, 'حساب الأونر مش موجود.');
    }

    /** Every restaurant that can be opened, stopped ones too: they get the page that says so. */
    public function open(): array
    {
        return self::ready() ? DB::table('erp_clients')->where('hosted', true)->whereNotNull('hosted_ready_at')->orderBy('id')->get()->all() : [];
    }

    /** The restaurant's account with this email or mobile and this password: [code, user id], or null. */
    public function find(string $identity, string $password): ?array
    {
        $identity = trim($identity);
        if ($identity === '') return null;
        $mobiles = array_values(array_unique([$identity, ...DashboardLoginIdentity::mobileVariants($identity)]));
        foreach ($this->open() as $row) {
            try {
                $accounts = DB::table(DB::raw('`'.self::database($row->code).'`.`users`'))->where(function ($query) use ($identity, $mobiles) {
                    $query->where('email', $identity)->orWhereIn('mobile', $mobiles);
                })->whereIn('account_type', DashboardLoginIdentity::ACCOUNT_TYPES)->orderBy('id')->limit(10)->get(['id', 'email', 'password'])
                    ->sortBy(fn ($account) => strcasecmp((string) $account->email, $identity) === 0 ? 0 : 1);
            } catch (\Illuminate\Database\QueryException $error) {
                // One restaurant's trouble must not close the sign-in page for the others.
                report($error);
                continue;
            }
            foreach ($accounts as $account)
                if (is_string($account->password) && Hash::check($password, $account->password)) return [$row->code, (int) $account->id];
        }
        return null;
    }

    /** Sends the browser from the sign-in page into the restaurant's dashboard. */
    public function enter(Request $request, string $code, int $user, bool $remember)
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $pass = json_encode(['code' => $code, 'user' => $user, 'remember' => $remember, 'until' => time() + self::ENTRY_SECONDS, 'once' => Str::random(32)]);
        Cookie::queue(Cookie::make(HostedRestaurant::ENTRY, $pass, 2, '/', null, $request->isSecure(), true, false, 'Lax'));
        return redirect('admin/enter')->withCookie(HostedRestaurant::cookie($code, $remember, $request->isSecure()));
    }

    /** Inside the restaurant: the account the pass names, once. */
    public function arrive(Request $request): ?array
    {
        $pass = json_decode((string) $request->cookie(HostedRestaurant::ENTRY), true);
        Cookie::queue(Cookie::forget(HostedRestaurant::ENTRY));
        if (!is_array($pass) || !HostedRestaurant::active() || ($pass['code'] ?? null) !== HostedRestaurant::code() || ($pass['until'] ?? 0) < time()
            || !is_string($pass['once'] ?? null) || !Cache::add('restaurant-entry:'.$pass['once'], 1, self::ENTRY_SECONDS * 2)) return null;
        $user = User::withoutGlobalScopes()->whereKey((int) ($pass['user'] ?? 0))->whereIn('account_type', DashboardLoginIdentity::ACCOUNT_TYPES)->first();
        return $user ? [$user, (bool) ($pass['remember'] ?? false)] : null;
    }
}
