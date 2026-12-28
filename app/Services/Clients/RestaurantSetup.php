<?php

namespace App\Services\Clients;

use App\Models\Resturant;
use App\Models\User;
use App\Services\Dashboard\DashboardAccountRole;
use App\Support\Client;
use Illuminate\Support\Facades\DB;

/** The first steps of a new restaurant on its own copy: its branches, menu, employees and accounts. */
class RestaurantSetup
{
    public const BRANCH_ROLE = 'فرع';

    public static function for($user): bool
    {
        return !Client::isHome() && !config('desktop_dashboard.local') && $user && DashboardAccountRole::isOwner($user);
    }

    /** The owner has no branch yet, so the dashboard has nothing to show. */
    public static function waiting($user): bool
    {
        return self::for($user) && !DB::table('resturants')->exists();
    }

    public function branches(): array
    {
        return DB::table('resturants')->leftJoin('users', 'users.id', '=', 'resturants.user_id')->orderBy('resturants.id')
            ->get(['resturants.id', 'resturants.name', 'users.mobile', DB::raw('(SELECT COUNT(*) FROM resturant_products WHERE resturant_products.resturant_id = resturants.id) AS items')])->all();
    }

    public function counts(): array
    {
        return ['products' => DB::table('resturant_products')->count(), 'employees' => DB::table('branch_employees')->count(),
            'sales' => DB::table('takeaway_orders')->count()];
    }

    /** A branch with the account its cashier signs in with (the mobile and the password the owner chose). */
    public function addBranch(string $name, string $mobile, string $password, ?string $address, User $owner): Resturant
    {
        return DB::transaction(function () use ($name, $mobile, $password, $address, $owner) {
            // The owner's row makes two presses wait for each other, so one mobile never gets two branches.
            DB::table('users')->where('id', $owner->id)->lockForUpdate()->first();
            abort_if(User::withoutGlobalScopes()->where('mobile', $mobile)->exists(), 409, 'رقم الموبايل ده متسجل لحساب تاني.');
            $account = new User();
            $account->forceFill(['name' => $name, 'mobile' => $mobile, 'account_type' => 'vendor', 'status' => 'accepted', 'app_scope' => Client::HOME,
                'added_by' => $owner->id, 'roles_name' => json_encode([self::BRANCH_ROLE], JSON_UNESCAPED_UNICODE)]);
            $account->password = $password;
            $account->save();
            $account->assignRole(self::BRANCH_ROLE);
            return Resturant::create(['added_by' => $owner->id, 'user_id' => $account->id, 'name' => $name, 'status' => 'opened',
                'address' => $address, 'resturant_phone' => '0'.$mobile]);
        });
    }
}
