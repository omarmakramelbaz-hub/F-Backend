<?php

namespace App\Http\Middleware;

use App\Support\Client;
use Closure;
use Illuminate\Support\Facades\Auth;

/** A trader's own pages: only his account opens them, only while it is active, and only with its current password. */
class TraderGate
{
    public const KEY = 'trader_key';

    public static function key(object $account): string { return substr(hash('sha256', (string) $account->password), 0, 32); }

    public function handle($request, Closure $next)
    {
        abort_unless(Client::isHome(), 404);
        $guard = Auth::guard('trader');
        if (!$guard->check()) return redirect('admin/login');
        $account = $guard->user();
        if ($guard->viaRemember()) $request->session()->put(self::KEY, self::key($account));
        if (!$account->active || !hash_equals(self::key($account), (string) $request->session()->get(self::KEY))) {
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            return redirect('admin/login')->with('error', $account->active ? 'كلمة السر اتغيرت. سجّل الدخول مرة أخرى.' : 'الحساب ده متوقف. كلّم إدارة GO ERP.');
        }
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        return $response;
    }
}
