<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Auth;
class GuestAdmin
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle($request, Closure $next, $guard = null) {
        if (Auth::guard('admin')->check()) {
            $user = Auth::guard('admin')->user();
            // Rebuild branch context when a remembered login creates a fresh session.
            session()->put('id_user', $user->id);
            session()->put('guard', 'admin');
            if($user->account_type=='admin'){
            return redirect('admin/dashboard');
           }elseif($user->account_type=='vendor'){
               return redirect(\App\Support\Client::isHome() ? 'admin/applies-orders' : 'admin/dashboard');
           }
           elseif($user->account_type=='resturant_owner'){
               return redirect('admin/resturants');
           }
           
           
            // return redirect(url('/admin/dashboard'));
        }else{
            // Already inside a hosted restaurant: its own dashboard answers, or sends back here once its session ended.
            if ($request->isMethod('GET') && \App\Support\HostedRestaurant::fromCookie($request) !== null) return redirect('admin/dashboard');
            // A trader who is already in opens his books; a new sign-in from this page still works.
            if ($request->isMethod('GET') && \App\Support\Client::isHome() && Auth::guard('trader')->check() && Auth::guard('trader')->user()->active) return redirect('trader');
            return $next($request);
        }
    }
}
