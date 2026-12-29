<?php

namespace App\Services\Dashboard;

use App\Models\User;
use App\Notifications\DashboardDeviceNotice;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Only the devices the owner approved open the dashboard. A device is a long-lived cookie, and it is approved for one
 * account at a time: a phone signed in to a branch account needs the owner's approval, whichever account it was. An
 * unknown device waits on a page while the owner is notified; a refused one is signed out. The owner's own account is
 * never held (he approves from it), and the devices already signed in when this started keep working.
 */
class DashboardDeviceGate
{
    public const COOKIE = 'go_device';
    /** Set at sign-in: a session without it was signed in before devices were checked (or by a remembered login). */
    public const LOGIN_FLAG = 'go_device_login';
    private const SESSION_TOKEN = 'go_device_token';
    private const SESSION_CHECK = 'go_device_checked';
    /** The devices already signed in keep working until then; later, every unknown device needs approval. */
    public const GRANDFATHER_UNTIL = '2026-12-28 00:00:00';
    /** Devices the owner removed when this started: signed out at once instead of kept. */
    public const REMOVED_AT_START = ['SM-A175F'];
    private const KNOWN_MODELS = ['SM-A175F'=>'Samsung Galaxy A17', 'SM-S938B'=>'Samsung Galaxy S25 Ultra', 'SM-A107F'=>'Samsung Galaxy A10s',
        'RMX3760'=>'Realme C53', '220333QAG'=>'Xiaomi Redmi 10C', 'M2003J15SC'=>'Xiaomi Redmi Note 9'];

    public function ready(): bool
    {
        if (config('desktop_dashboard.local') === true && getenv('DESKTOP_DASHBOARD_WORKSPACE_LOCAL') === 'true') return false;
        return (bool) \App\Support\RequestFacts::remember('dashboard.devices-ready', fn () => Schema::hasTable('dashboard_devices'));
    }

    public function handle(Request $request, User $user, Closure $next)
    {
        if (!$this->ready() || $request->is('admin/adminLogout')) return $next($request);
        $token = (string) ($request->cookie(self::COOKIE) ?: $request->session()->get(self::SESSION_TOKEN, ''));
        if (!preg_match('/\A[A-Za-z0-9]{40}\z/', $token)) $token = Str::random(40);
        $request->session()->put(self::SESSION_TOKEN, $token);
        if ($request->cookie(self::COOKIE) !== $token) Cookie::queue(Cookie::make(self::COOKIE, $token, 60 * 24 * 365 * 5, '/', null, $request->isSecure(), true, false, 'Lax'));
        $hash = hash('sha256', $token.'|'.$user->id);

        // An approved device is checked again at most once a minute, so a refusal reaches it within a minute.
        $checked = $request->session()->get(self::SESSION_CHECK);
        if (is_array($checked) && ($checked['hash'] ?? '') === $hash && (int) ($checked['at'] ?? 0) > time() - 60) return $next($request);

        $device = DB::table('dashboard_devices')->where('token_hash', $hash)->first() ?? $this->register($request, $user, $hash);
        if ($device->status === 'approved') {
            if (!$device->last_seen_at || Carbon::parse($device->last_seen_at, 'UTC')->lt(now('UTC')->subMinutes(10)))
                DB::table('dashboard_devices')->where('id', $device->id)->update(['last_seen_at'=>now('UTC'), 'ip'=>$request->ip()]);
            $request->session()->put(self::SESSION_CHECK, ['hash'=>$hash, 'at'=>time()]);
            return $next($request);
        }
        $request->session()->forget(self::SESSION_CHECK);
        if ($device->status === 'rejected') return $this->signOut($request);
        return $this->waiting($request, $device);
    }

    private function register(Request $request, User $user, string $hash): object
    {
        $agent = mb_substr((string) $request->userAgent(), 0, 500);
        $legacy = !$request->session()->has(self::LOGIN_FLAG) && now('Africa/Cairo')->lt(Carbon::parse(self::GRANDFATHER_UNTIL, 'Africa/Cairo'));
        $removed = $legacy && collect(self::REMOVED_AT_START)->contains(fn ($marker) => str_contains($agent, $marker));
        $status = DashboardAccountRole::isOwner($user) ? 'approved' : ($removed ? 'rejected' : ($legacy ? 'approved' : 'pending'));
        $now = now('UTC');
        $inserted = DB::table('dashboard_devices')->insertOrIgnore(['token_hash'=>$hash, 'user_id'=>$user->id, 'status'=>$status, 'label'=>self::label($agent),
            'user_agent'=>$agent, 'ip'=>$request->ip(), 'grandfathered'=>$legacy && $status !== 'pending', 'decided_at'=>$status === 'pending' ? null : $now,
            'last_seen_at'=>$now, 'created_at'=>$now, 'updated_at'=>$now]);
        $device = DB::table('dashboard_devices')->where('token_hash', $hash)->first();
        // Only the request that recorded the device tells the owner, once.
        if ($inserted && $device->status === 'pending') $this->notifyOwner($user, $device);
        return $device;
    }

    private function notifyOwner(User $user, object $device): void
    {
        try {
            $owner = User::withoutGlobalScopes()->where('id', 1)->where('account_type', 'admin')->first();
            if ($owner) $owner->notify(new DashboardDeviceNotice((string) $user->name, (string) $device->label));
        } catch (\Throwable $e) {
            // The device still waits for approval on the devices page; a failed push must not break the request.
            Log::warning('dashboard device notice failed', ['device'=>$device->id, 'error'=>$e->getMessage()]);
        }
    }

    private function waiting(Request $request, object $device)
    {
        $message = 'الجهاز ده لسه مستني موافقة الإدارة علشان يفتح الداشبورد.';
        if ($request->expectsJson() || $request->ajax())
            return response()->json(['success'=>false, 'message'=>$message], 403)->header('X-GO-Device', 'pending');
        return response()->view('admin.dashboard_devices.waiting', ['device'=>$device, 'message'=>$message], 403)
            ->header('X-GO-Device', 'pending')->header('Cache-Control', 'private, no-store, max-age=0');
    }

    private function signOut(Request $request)
    {
        // This device only: the account's other devices (the branch computer) stay signed in.
        Auth::guard('admin')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $message = 'الجهاز ده مش مسموح له يفتح الداشبورد.';
        if ($request->expectsJson() || $request->ajax())
            return response()->json(['success'=>false, 'message'=>$message], 401)->header('X-GO-Session', 'expired')->header('X-GO-Device', 'rejected');
        // A hosted restaurant's session does not reach the shared sign-in page, so the address says why.
        if (\App\Support\HostedRestaurant::active()) return redirect(url('admin/login?notice=device'));
        return redirect(url('admin/login'))->with('error', $message);
    }

    /** The owner's view of the devices: those waiting first. */
    public function listing(): array
    {
        $rows = DB::table('dashboard_devices')->leftJoin('users', 'users.id', '=', 'dashboard_devices.user_id')
            ->select('dashboard_devices.*', 'users.name as account_name', 'users.account_type')
            ->orderByRaw("CASE dashboard_devices.status WHEN 'pending' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END")
            ->orderByDesc('dashboard_devices.last_seen_at')->orderByDesc('dashboard_devices.id')->get();
        return $rows->all();
    }

    public function pendingCount(): int
    {
        return $this->ready() ? DB::table('dashboard_devices')->where('status', 'pending')->count() : 0;
    }

    public function decide(int $id, string $decision, User $actor): object
    {
        abort_unless(DashboardAccountRole::isOwner($actor), 403);
        abort_unless(in_array($decision, ['approve', 'reject'], true), 422);
        $device = DB::table('dashboard_devices')->where('id', $id)->first();
        abort_unless($device, 404);
        $owner = User::withoutGlobalScopes()->find($device->user_id);
        abort_if($decision === 'reject' && $owner && DashboardAccountRole::isOwner($owner), 422, 'أجهزة حساب الأونر لا يمكن رفضها.');
        DB::table('dashboard_devices')->where('id', $id)->update(['status'=>$decision === 'approve' ? 'approved' : 'rejected',
            'decided_by'=>$actor->id, 'decided_at'=>now('UTC'), 'updated_at'=>now('UTC')]);
        return DB::table('dashboard_devices')->where('id', $id)->first();
    }

    /** A plain name for a device from its browser's description. */
    public static function label(string $agent): string
    {
        if (str_contains($agent, 'GOERPDesktop')) return 'كمبيوتر — برنامج GO ERP';
        if (preg_match('/; ([^;()]+) Build\//', $agent, $m) || preg_match('/Android [0-9.]+; ([^;)]+)\)/', $agent, $m)) {
            $model = trim($m[1]);
            $name = self::KNOWN_MODELS[$model] ?? ($model === 'K' ? 'أندرويد' : $model);
            return 'موبايل '.$name.(str_contains($agent, '; wv)') ? ' — تطبيق GO ERP' : ' — متصفح');
        }
        if (str_contains($agent, 'iPhone')) return 'آيفون — متصفح';
        if (str_contains($agent, 'iPad')) return 'آيباد — متصفح';
        if (str_contains($agent, 'Windows')) return 'كمبيوتر ويندوز — متصفح';
        if (str_contains($agent, 'Macintosh')) return 'ماك — متصفح';
        return 'جهاز غير معروف';
    }
}
