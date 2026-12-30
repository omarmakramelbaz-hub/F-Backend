<?php
namespace App\Services\Dashboard;

use Illuminate\Support\Facades\Route;

/**
 * Where each section of the GO live home screen leads. A section gets a link only when the
 * sidebar would show that page to the same account, so a click never ends on a refused page.
 */
class HomeHudLinks
{
    /** @return array<string,string> section key => page URL */
    public static function for($user): array
    {
        if (!$user) return [];
        $links = [];
        $add = function (array $keys, string $route, array $parameters = []) use (&$links) {
            if (!Route::has($route)) return;
            foreach ($keys as $key) $links[$key] = route($route, $parameters);
        };
        if (\App\Support\Client::isHome() && app(OrderBoardService::class)->canAccess($user)) $add(['ch-app'], 'orders.applies');
        // Before a new restaurant's first branch these lead to adding it (App\Exceptions\Handler).
        $new = \App\Services\Clients\RestaurantSetup::waiting($user);
        if ($new || app(TakeawayService::class)->canAccess($user)) {
            $add(['ch-takeaway'], 'takeaway.index');
            $add(['ch-phone'], 'phone-orders.index');
            $add(['ch-dine'], 'dining.index');
            $add(['expenses', 'expenses-today'], 'branch-expenses.index');
            if ($new || count(app(BranchStock::class)->branches($user))) $add(['stock'], 'branch-stock.index');
            if ($new || count(app(BranchShiftClosing::class)->branches($user))) $add(['drawer'], 'branch-shifts.index');
            $add(['sales', 'active', 'branches', 'cancelled'], 'branch-orders.index');
            $add(['customers'], 'customers.index');
            if (in_array($user->account_type ?? null, ['admin', 'vendor', 'resturant_owner'], true)) $add(['employees'], 'employees.index');
        }
        if (\App\Support\Client::isHome() && ($user->account_type ?? null) === 'admin' && ((int) $user->id === 1 || $user->can('resturant-list'))) $add(['go-stores'], 'go-stores.index');
        if ($user->can('delegate-list')) $add(['go-partners'], 'users.index', ['account_type' => 'delegate']);
        if ($user->can('pending_vendor-list')) $add(['pending'], 'pending_vendors.index');
        return $links;
    }
}
