<?php

namespace App\Services\Clients;

use App\Models\GeneralSettings;
use App\Models\User;
use App\Support\Client;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Prepares an empty database for a new restaurant: the tables, the permissions, neutral settings and its owner's
 * account. It never runs on Fasakhansta's own site, nor on a database that already holds anything.
 */
class BlankCopy
{
    /** Settings that must be numbers; every other one starts empty. */
    private const NUMBERS = ['min_order_price', 'service_fees', 'km_price', 'vendor_tax', 'tax', 'app_balance', 'advertise_resturant_id',
        'shipping_km_price', 'shipping_min_price', 'shipping_cancelled_block_no', 'default_0_1', 'default_1_2', 'default_2_3',
        'min_wallet', 'wallet_card_activate', 'payment_card_activate'];

    /** Permissions of the GO apps and their marketplace, which another restaurant does not have. */
    private const PLATFORM = ['banner', 'contact', 'contract', 'coupon_wheel', 'delegate', 'fcm_notification', 'feature', 'paymob',
        'pending_vendor', 'question_answer', 'slidear', 'support_contact', 'user', 'wallet'];

    /** Why this database cannot be prepared, or null when it can. */
    public function refusal(): ?string
    {
        if (Client::isHome()) return 'CLIENT_CODE مش مكتوب في الإعدادات. الأمر ده لنسخة مطعم جديد بس.';
        if (DB::connection()->getDriverName() !== 'mysql') return 'قاعدة البيانات لازم تكون MySQL أو MariaDB.';
        if (DB::select('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() LIMIT 1'))
            return 'قاعدة البيانات دي مش فاضية، فمفيش حاجة اتغيرت فيها.';
        return null;
    }

    /** The owner signs in with the email, the mobile (10xxxxxxxx), or either. */
    public function install(string $ownerName, ?string $email, string $password, ?string $mobile = null): User
    {
        if (!$email && !$mobile) throw new \RuntimeException('الأونر محتاج إيميل أو موبايل يدخل بيه.');
        $refusal = $this->refusal();
        if ($refusal !== null) throw new \RuntimeException($refusal);
        $this->tables();
        if (Artisan::call('migrate', ['--force' => true]) !== 0) throw new \RuntimeException('تحديثات قاعدة البيانات ما كملتش.');
        // The web server reads this file: Fasakhansta's own pages and pictures in public/ stop opening (public/.htaccess).
        // A restaurant hosted on the main site shares public/ with it, so nothing is written there.
        if (!\App\Support\HostedRestaurant::active()) file_put_contents(public_path(Client::MARKER), "GO ERP\n");
        return DB::transaction(function () use ($ownerName, $email, $password, $mobile) {
            $this->settings((string) $email);
            $this->starters();
            $role = $this->permissions();
            // The first account is the owner everywhere in the dashboard (DashboardAccountRole).
            $owner = new User();
            $owner->forceFill(['id' => 1, 'name' => $ownerName, 'email' => $email ?: null, 'account_type' => 'admin',
                'status' => 'accepted', 'app_scope' => Client::HOME, 'email_verified_at' => $email ? now() : null]
                + ($mobile ? ['mobile' => $mobile, 'country_code' => '20'] : []));
            $owner->password = $password;
            $owner->save();
            $owner->assignRole($role);
            return $owner;
        });
    }

    private function tables(): void
    {
        $sql = file_get_contents(database_path('client/schema.sql'));
        preg_match_all('/^CREATE TABLE `[^`]+` \(.*?^\)[^\n]*;$/ms', str_replace("\r", '', $sql), $found);
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try { foreach ($found[0] as $statement) DB::unprepared($statement); }
        finally { DB::statement('SET FOREIGN_KEY_CHECKS=1'); }
        \App\Database\SchemaMemory::forgetEverything();
        $done = array_values(array_filter(array_map('trim', file(database_path('client/migrations.txt')))));
        DB::table('migrations')->insert(array_map(fn ($name) => ['migration' => $name, 'batch' => 1], $done));
    }

    private function settings(string $email): void
    {
        $rows = [];
        foreach ((new \ReflectionClass(GeneralSettings::class))->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic() || $property->getDeclaringClass()->getName() !== GeneralSettings::class) continue;
            $name = $property->getName();
            $value = in_array($name, self::NUMBERS, true) ? '0' : '';
            if ($name === 'site_name') $value = Client::name('ar');
            if ($name === 'site_active') $value = true;
            if ($name === 'email') $value = $email;
            if ($name === 'app_banner_background_color') $value = '#1677ff';
            $rows[] = ['group' => 'general', 'name' => $name, 'locked' => false, 'payload' => json_encode($value, JSON_UNESCAPED_UNICODE),
                'created_at' => now(), 'updated_at' => now()];
        }
        DB::table('settings')->where('group', 'general')->delete();
        DB::table('settings')->insert($rows);
    }

    /** The single rows the messages pages expect, all switched off, as their own migrations write them. */
    private function starters(): void
    {
        $now = now('UTC');
        $times = ['created_at' => $now, 'updated_at' => $now];
        DB::table('meta_ai_controls')->insertOrIgnore(['id' => 1, 'policy' => json_encode(['enabled' => false,
            'channels' => ['whatsapp', 'messenger', 'instagram'], 'schedule' => ['enabled' => false, 'days' => [0, 1, 2, 3, 4, 5, 6],
                'start' => '09:00', 'end' => '23:00', 'all_day' => true]]), 'activations' => '{}', 'revision' => 0] + $times);
        DB::table('meta_comment_ai_settings')->insertOrIgnore(['id' => 1, 'enabled' => false, 'mode' => 'always',
            'days' => '[1,2,3,4,5,6,7]', 'start' => '10:00', 'end' => '23:00', 'revision' => 0] + $times);
        DB::table('crm_whatsapp_settings')->insertOrIgnore(['id' => 1, 'enabled' => false, 'feedback_enabled' => false,
            'feedback_template_name' => '', 'feedback_language' => 'ar']);
        DB::table('crm_whatsapp_dispatch_gate')->insertOrIgnore(['id' => 1, 'window_count' => 0]);
        DB::table('crm_customer_sync_states')->insertOrIgnore(['source' => 'phone_requirement_cutover', 'activated_at' => $now] + $times);
    }

    private function permissions(): Role
    {
        $names = array_values(array_filter(array_map('trim', file(database_path('client/permissions.txt')))));
        DB::table('permissions')->insert(array_map(fn ($name) => ['name' => $name, 'guard_name' => 'admin',
            'created_at' => now(), 'updated_at' => now()], $names));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $role = Role::create(['name' => 'Super Admin', 'guard_name' => 'admin']);
        $role->syncPermissions(Permission::where('guard_name', 'admin')->get()
            ->reject(fn ($permission) => in_array(strstr($permission->name, '-', true), self::PLATFORM, true)));
        // What a branch's own account needs; the owner changes it, or adds others, on the roles page.
        Role::create(['name' => RestaurantSetup::BRANCH_ROLE, 'guard_name' => 'admin'])->syncPermissions(
            Permission::where('guard_name', 'admin')->whereIn('name', ['home-list', 'order-list', 'product-list', 'report-list'])->get());
        return $role;
    }
}
