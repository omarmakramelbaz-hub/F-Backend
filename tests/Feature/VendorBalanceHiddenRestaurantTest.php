<?php
namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class VendorBalanceHiddenRestaurantTest extends TestCase
{
    private const TABLES = ['resturant_products', 'resturants', 'users'];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::TABLES as $table) Schema::dropIfExists($table);
        Schema::create('users', function ($t) {
            $t->id(); $t->string('account_type'); $t->string('status')->nullable(); $t->decimal('balance', 10, 2)->default(0);
            $t->decimal('min_wallet', 10, 2)->nullable(); $t->dateTime('expiration_date')->nullable(); $t->string('decline_reason')->nullable(); $t->timestamps();
        });
        Schema::create('resturants', function ($t) {
            $t->id(); $t->unsignedBigInteger('user_id'); $t->string('status')->nullable(); $t->string('lat')->nullable(); $t->string('lng')->nullable(); $t->timestamps();
        });
        Schema::create('resturant_products', function ($t) {
            $t->id(); $t->unsignedBigInteger('resturant_id'); $t->unsignedBigInteger('category_id')->nullable(); $t->timestamps();
        });
    }

    protected function tearDown(): void
    {
        foreach (self::TABLES as $table) Schema::dropIfExists($table);
        parent::tearDown();
    }

    public function test_nightly_wallet_check_leaves_a_hidden_branch_hidden(): void
    {
        Notification::fake();
        foreach ([1 => 'hide', 2 => 'closed', 3 => null] as $id => $status) {
            DB::table('users')->insert(['id' => $id, 'account_type' => 'vendor', 'status' => 'accepted', 'balance' => 0,
                'min_wallet' => 0, 'expiration_date' => now()->subDays(10)]);
            DB::table('resturants')->insert(['id' => $id, 'user_id' => $id, 'status' => $status, 'lat' => '30', 'lng' => '31']);
            DB::table('resturant_products')->insert(['resturant_id' => $id]);
        }

        $this->artisan('notify:vendor_balance')->assertExitCode(0);

        $this->assertSame([1 => 'hide', 2 => 'disabled', 3 => 'disabled'], DB::table('resturants')->orderBy('id')->pluck('status', 'id')->all());
        $this->assertSame('accepted', DB::table('users')->where('id', 1)->value('status'));
    }
}
