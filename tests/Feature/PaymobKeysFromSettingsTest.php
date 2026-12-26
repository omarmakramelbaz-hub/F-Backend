<?php
namespace Tests\Feature;

use App\Http\Controllers\Payment\PaymobController;
use App\Models\Order;
use App\Models\User;
use App\Scopes\OrderScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PaymobKeysFromSettingsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Order::addGlobalScope(OrderScope::class, fn ($query) => $query); // account visibility is not what is tested here
        foreach (['payments', 'wallets', 'orders'] as $table) Schema::dropIfExists($table);
        Schema::create('orders', function ($t) {
            $t->id(); $t->unsignedBigInteger('user_id'); $t->string('type'); $t->decimal('updated_total', 10, 2); $t->unsignedBigInteger('wallet_id'); $t->timestamps();
        });
        Schema::create('wallets', function ($t) {
            $t->id(); $t->unsignedBigInteger('order_id'); $t->decimal('amount', 10, 2); $t->timestamps();
        });
        Schema::create('payments', function ($t) {
            $t->id(); $t->unsignedBigInteger('order_id'); $t->unsignedBigInteger('user_id'); $t->string('intention_order_id');
            $t->decimal('total_price', 10, 2); $t->timestamps();
        });
        DB::table('orders')->insert(['id' => 5, 'user_id' => 7, 'type' => 'wallet', 'updated_total' => 50, 'wallet_id' => 3]);
        DB::table('wallets')->insert(['id' => 3, 'order_id' => 5, 'amount' => 50]);
        $user = (new User())->forceFill(['id' => 7, 'name' => 'Test User', 'mobile' => '01000000000', 'email' => 'test@example.test']);
        Auth::shouldReceive('user')->andReturn($user);
        Auth::shouldReceive('check')->andReturn(false);
        Auth::shouldReceive('guard')->andReturnSelf();
        Auth::shouldReceive('id')->andReturn(7);
        Http::fake(['accept.paymob.com/*' => Http::response(['client_secret' => 'egy_csk_test_0123456789', 'intention_order_id' => 99,
            'intention_detail' => ['amount' => 5000, 'currency' => 'EGP']])]);
    }

    protected function tearDown(): void
    {
        foreach (['payments', 'wallets', 'orders'] as $table) Schema::dropIfExists($table);
        Order::addGlobalScope(new OrderScope());
        parent::tearDown();
    }

    public function test_checkout_uses_the_keys_in_the_server_settings(): void
    {
        config(['go_payments.secret_key' => 'sk_from_settings', 'go_payments.public_key' => 'pk_from_settings']);

        $response = (new PaymobController())->checkingOut('paymob_card_payment', '123', 5, null);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('publicKey=pk_from_settings&', $response->getTargetUrl());
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Token sk_from_settings'));
    }

    public function test_missing_keys_stop_before_calling_paymob(): void
    {
        config(['go_payments.secret_key' => null, 'go_payments.public_key' => null]);

        (new PaymobController())->checkingOut('paymob_card_payment', '123', 5, null);

        Http::assertNothingSent();
        $this->assertSame(0, DB::table('payments')->count());
    }

    public function test_no_live_key_is_written_in_the_controller(): void
    {
        $this->assertDoesNotMatchRegularExpression('/egy_[sp]k_live_[A-Za-z0-9]/', file_get_contents(app_path('Http/Controllers/Payment/PaymobController.php')));
    }
}
