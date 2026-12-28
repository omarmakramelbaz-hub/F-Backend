<?php

namespace App\Http\Middleware;

use App\Services\Clients\ClientSubscription;
use App\Support\Client;
use Closure;

/**
 * Only for another restaurant's copy of GO ERP; Fasakhansta's own site passes straight through. A stopped subscription
 * closes the dashboard, the desktop program, the website and the apps while every record stays as it is, and
 * Fasakhansta's public website pages are not part of another restaurant's copy.
 */
class ClientGate
{
    /** Notices from the payment company and from Meta are still recorded while stopped: no payment may be lost. */
    private const ALWAYS = [ClientSubscription::PATH, 'api/*/webhook', 'api/*/paymob/notify', 'api/*/paymob/return', 'api/*pament/callback'];

    private const HOME_PAGES = ['shop/*', 'products', 'products/*', 'sitemap.xml', 'm/*', 'downloadApp', 'term-conditions',
        'about-us', 'contact-us', 'store-contact', 'screens', 'features', 'subscriber-store', 'test-test', 'send_order_email', 'linkstoragse'];

    public function handle($request, Closure $next)
    {
        if (Client::isHome() || $request->is(...self::ALWAYS)) return $next($request);
        if (app(ClientSubscription::class)->blocked()) {
            $message = 'اشتراك GO ERP متوقف. بياناتك كلها محفوظة، وهيرجع يشتغل أول ما الاشتراك يتجدد.';
            $response = $request->expectsJson() || $request->ajax() || $request->is('api/*')
                ? response()->json(['success' => false, 'status' => false, 'message' => $message], 402)
                : response()->view('clients.suspended', ['message' => $message], 402);
            return $response->header('X-GO-Subscription', 'stopped')->header('Cache-Control', 'private, no-store, max-age=0');
        }
        if ($request->is('/')) return redirect('admin/login');
        abort_if($request->is(...self::HOME_PAGES), 404);
        return $next($request);
    }
}
