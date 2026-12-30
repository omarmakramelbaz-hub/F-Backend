<?php

namespace App\Services\Trader;

use App\Http\Middleware\TraderGate;
use App\Models\TraderAccount;
use App\Services\Dashboard\DashboardLoginIdentity;
use App\Support\Client;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/** The shared sign-in page, for a trader's mobile and password. */
class TraderSignIn
{
    public static function find(string $identity, string $password): ?TraderAccount
    {
        $mobile = DashboardLoginIdentity::mobile($identity);
        if ($mobile === null || !Client::isHome() || !Schema::hasTable('trader_accounts')) return null;
        $account = TraderAccount::where('mobile', $mobile)->first();
        return $account && Hash::check($password, $account->password) ? $account : null;
    }

    public static function enter(Request $request, TraderAccount $account, bool $remember)
    {
        Auth::guard('trader')->login($account, $remember);
        $request->session()->regenerate();
        $request->session()->put(TraderGate::KEY, TraderGate::key($account));
        return redirect('trader')->withCookie(\App\Support\HostedRestaurant::forgetCookie());
    }
}
