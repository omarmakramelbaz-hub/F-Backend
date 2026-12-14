<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\DashboardDeviceNotice;
use App\Services\Dashboard\DashboardDeviceGate;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DashboardDeviceGateTest extends TestCase
{
    private const PHONE = 'Mozilla/5.0 (Linux; Android 16; SM-A175F Build/BP4A.251205.006; wv) AppleWebKit/537.36 Chrome/158 Mobile Safari/537.36';
    private const PC = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 GOERPDesktop/1.20.10 Chrome/152 Electron/44 Safari/537.36';
    private const OTHER_PHONE = 'Mozilla/5.0 (Linux; Android 15; RMX3760 Build/AP3A; wv) AppleWebKit/537.36 Chrome/158 Mobile Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('d', 32)), 'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array']);
        DB::purge('sqlite'); Schema::clearResolvedInstance('db.schema');
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00', 'Africa/Cairo'));
        Notification::fake();
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('account_type'); $t->string('mobile')->nullable(); $t->string('password')->nullable();
            $t->string('remember_token')->nullable(); $t->unsignedBigInteger('owner_resturant_id')->nullable(); $t->unsignedBigInteger('added_by')->nullable(); $t->timestamps();
        });
        require_once base_path('database/migrations/2022_08_17_095029_create_notifications_table.php');
        (new \CreateNotificationsTable())->up();
        require_once base_path('database/migrations/2026_12_14_120000_create_dashboard_devices.php');
        (new \CreateDashboardDevices())->up();
        foreach ([1 => 'admin', 10 => 'vendor'] as $id => $type) DB::table('users')->insert(['id' => $id, 'name' => 'Account '.$id, 'account_type' => $type]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow(); parent::tearDown();
    }

    private function actor(int $id): User
    {
        return User::withoutGlobalScopes()->findOrFail($id);
    }

    private function open(int $id, string $agent, ?string $device = null, bool $signedInNow = false)
    {
        $request = $this->actingAs($this->actor($id), 'admin')->withHeader('User-Agent', $agent);
        if ($device) $request = $request->withCookie(DashboardDeviceGate::COOKIE, $device);
        if ($signedInNow) $request = $request->withSession([DashboardDeviceGate::LOGIN_FLAG => time()]);
        return $request->getJson('/admin/dashboard-inbox/notifications');
    }

    public function test_a_device_signed_in_before_the_check_keeps_working_and_is_recorded(): void
    {
        $this->open(10, self::PC, str_repeat('a', 40))->assertOk();
        $device = DB::table('dashboard_devices')->first();
        $this->assertSame('approved', $device->status);
        $this->assertSame(1, (int) $device->grandfathered);
        $this->assertSame('كمبيوتر — برنامج GO ERP', $device->label);
        Notification::assertNothingSent();
    }

    public function test_a_new_sign_in_waits_for_the_owner_who_is_told_once_then_approves_it(): void
    {
        $token = str_repeat('b', 40);
        $this->open(10, self::OTHER_PHONE, $token, true)->assertForbidden()->assertHeader('X-GO-Device', 'pending');
        $this->open(10, self::OTHER_PHONE, $token, true)->assertForbidden();
        Notification::assertSentToTimes($this->actor(1), DashboardDeviceNotice::class, 1);
        $device = DB::table('dashboard_devices')->first();
        $this->assertSame('pending', $device->status);
        $this->assertSame('موبايل Realme C53 — تطبيق GO ERP', $device->label);

        $this->actingAs($this->actor(10), 'admin')->withHeader('User-Agent', self::PC)
            ->postJson('/admin/dashboard-devices/'.$device->id, ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->actor(1), 'admin')->withHeader('User-Agent', self::PC)
            ->postJson('/admin/dashboard-devices/'.$device->id, ['decision' => 'approve'])->assertOk()->assertJson(['status' => 'approved']);
        $this->open(10, self::OTHER_PHONE, $token, true)->assertOk();
    }

    public function test_the_owner_is_never_held_and_his_devices_cannot_be_refused(): void
    {
        $this->open(1, self::OTHER_PHONE, str_repeat('c', 40), true)->assertOk();
        $device = DB::table('dashboard_devices')->first();
        $this->assertSame('approved', $device->status);
        $this->actingAs($this->actor(1), 'admin')->postJson('/admin/dashboard-devices/'.$device->id, ['decision' => 'reject'])->assertStatus(422);
    }

    public function test_the_removed_phone_is_signed_out_but_the_same_account_elsewhere_is_not(): void
    {
        $this->open(10, self::PHONE, str_repeat('d', 40))->assertUnauthorized()->assertHeader('X-GO-Device', 'rejected');
        $this->assertSame('rejected', DB::table('dashboard_devices')->value('status'));
        $this->open(10, self::PC, str_repeat('e', 40))->assertOk();
    }

    public function test_a_refused_device_is_signed_out(): void
    {
        $token = str_repeat('f', 40);
        $this->open(10, self::OTHER_PHONE, $token, true)->assertForbidden();
        $id = DB::table('dashboard_devices')->value('id');
        $this->actingAs($this->actor(1), 'admin')->postJson('/admin/dashboard-devices/'.$id, ['decision' => 'reject'])->assertOk();
        $this->open(10, self::OTHER_PHONE, $token, true)->assertUnauthorized()->assertHeader('X-GO-Device', 'rejected');
    }

    public function test_after_the_transition_an_unknown_device_waits_even_without_a_new_sign_in(): void
    {
        Carbon::setTestNow(Carbon::parse(DashboardDeviceGate::GRANDFATHER_UNTIL, 'Africa/Cairo')->addMinute());
        $this->open(10, self::PC, str_repeat('g', 40))->assertForbidden()->assertHeader('X-GO-Device', 'pending');
    }

    public function test_the_same_device_needs_approval_for_each_account(): void
    {
        $token = str_repeat('h', 40);
        $this->open(1, self::OTHER_PHONE, $token, true)->assertOk();
        $this->open(10, self::OTHER_PHONE, $token, true)->assertForbidden();
        $this->assertSame(2, DB::table('dashboard_devices')->count());
    }
}
