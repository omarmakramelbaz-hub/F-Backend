<?php

namespace App\Http\Middleware;

use App\Services\Clients\ClientSite;
use App\Services\Clients\ClientSubscription;
use App\Support\Client;
use App\Support\HostedRestaurant;
use Closure;

/**
 * Only for another restaurant's copy of GO ERP; Fasakhansta's own site passes straight through. A stopped subscription
 * closes the dashboard, the desktop program, the website and the apps while every record stays as it is. The restaurant's
 * own website opens when its owner switches it on; Fasakhansta's other public pages are not part of another copy.
 */
class ClientGate
{
    /** Notices from the payment company and from Meta are still recorded while stopped: no payment may be lost. */
    private const ALWAYS = [ClientSubscription::PATH, 'api/*/webhook', 'api/*/paymob/notify', 'api/*/paymob/return', 'api/*pament/callback'];

    private const HOME_PAGES = ['products', 'products/*', 'sitemap.xml', 'downloadApp', 'term-conditions',
        'about-us', 'contact-us', 'store-contact', 'screens', 'features', 'subscriber-store', 'test-test', 'send_order_email', 'linkstoragse', 'trader', 'trader/*'];

    /** Dashboard pages of the GO apps and their marketplace. */
    public const PLATFORM_PAGES = ['go-stores', 'applies-orders', 'orders', 'pending_vendors', 'contracts', 'app-update', 'wallet', 'wallets',
        'get/charging/wallet', 'resturant-reports', 'coupon_wheels', 'fcm_notifications', 'bulk-notifications', 'banners', 'slidears',
        'advertising', 'advertisings', 'features', 'question_answers', 'contacts', 'complaints', 'chat', 'env-setting', 'delegate_map', 'choose_type'];

    public function handle($request, Closure $next)
    {
        if (!HostedRestaurant::active()) return $this->answer($request, $next);
        // A visitor of its website is no dashboard user: nothing of the browser's sign-in changes.
        if (HostedRestaurant::visited()) {
            abort_if($request->is('/') && !app(ClientSubscription::class)->blocked() && !app(ClientSite::class)->open(), 404);
            return $this->answer($request, $next);
        }
        $response = $this->answer($request, $next);
        // Signed out, or stopped: the browser leaves the restaurant and the shared sign-in page opens for anyone.
        $login = $response->isRedirection() && preg_match('~/admin/login(?:\?|\z)~', (string) $response->headers->get('Location'));
        if ($login || $response->getStatusCode() === 402) {
            $response->headers->setCookie(HostedRestaurant::forgetCookie());
            $response->headers->set('Clear-Site-Data', '"storage"');
        }
        return $response;
    }

    private function answer($request, Closure $next)
    {
        if (Client::isHome() || $request->is(...self::ALWAYS)) return $next($request);
        if (app(ClientSubscription::class)->blocked()) {
            $message = 'اشتراك GO ERP متوقف. بياناتك كلها محفوظة، وهيرجع يشتغل أول ما الاشتراك يتجدد.';
            $response = $request->expectsJson() || $request->ajax() || $request->is('api/*')
                ? response()->json(['success' => false, 'status' => false, 'message' => $message], 402)
                : response()->view('clients.suspended', ['message' => $message], 402);
            return $response->header('X-GO-Subscription', 'stopped')->header('Cache-Control', 'private, no-store, max-age=0');
        }
        if ($request->is('/', 'shop/*') && !app(ClientSite::class)->open())
            return $request->is('/') ? redirect('admin/login') : abort(404);
        abort_if($request->is(...self::HOME_PAGES), 404);
        foreach (self::PLATFORM_PAGES as $page) abort_if($request->is('admin/'.$page, 'admin/'.$page.'/*'), 404);
        return $next($request);
    }
}
