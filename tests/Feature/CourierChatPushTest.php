<?php
namespace Tests\Feature;

use App\Http\Controllers\Api\V1\Delegate\ChatPushController;
use App\Models\User;
use App\Services\Chat\ChatPush;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CourierChatPushTest extends TestCase
{
    private const TABLES = ['orders', 'resturants', 'users'];
    private ChatPush $push;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::TABLES as $table) Schema::dropIfExists($table);
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('account_type'); $t->string('name'); $t->string('fcm_id')->nullable(); $t->string('device_token')->nullable(); $t->timestamps();
        });
        Schema::create('resturants', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->timestamps(); });
        Schema::create('orders', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('delegate_id')->nullable(); $t->unsignedBigInteger('resturant_id')->nullable(); $t->timestamps();
        });
        DB::table('users')->insert([
            ['id' => 1, 'account_type' => 'admin', 'name' => 'Support', 'fcm_id' => null, 'device_token' => 'dev-admin'],
            ['id' => 2, 'account_type' => 'delegate', 'name' => 'Courier', 'fcm_id' => 'dev-courier', 'device_token' => null],
            ['id' => 3, 'account_type' => 'user', 'name' => 'Customer', 'fcm_id' => 'dev-customer', 'device_token' => null],
            ['id' => 4, 'account_type' => 'vendor', 'name' => 'Branch', 'fcm_id' => 'dev-branch', 'device_token' => 'web-branch'],
            ['id' => 5, 'account_type' => 'vendor', 'name' => 'Other branch', 'fcm_id' => 'dev-other', 'device_token' => null],
        ]);
        DB::table('resturants')->insert([['id' => 40, 'user_id' => 4], ['id' => 50, 'user_id' => 5]]);
        DB::table('orders')->insert([
            ['id' => 10, 'user_id' => 3, 'delegate_id' => 2, 'resturant_id' => 40],
            ['id' => 11, 'user_id' => 3, 'delegate_id' => 9, 'resturant_id' => 50],
        ]);
        $this->push = new class extends ChatPush {
            public array $sent = [];
            public function send(array $tokens, array $body): void { $this->sent[] = [array_values($tokens), $body]; }
        };
    }

    protected function tearDown(): void
    {
        foreach (self::TABLES as $table) Schema::dropIfExists($table);
        parent::tearDown();
    }

    private function ask(array $values, int $actor = 2): int
    {
        auth('api')->setUser(User::findOrFail($actor));
        return app()->call([new ChatPushController(), '__invoke'], ['request' => Request::create('/', 'POST', $values), 'push' => $this->push])->getStatusCode();
    }

    public function test_the_customer_of_his_own_order_is_told(): void
    {
        $this->assertSame(200, $this->ask(['chat' => 'order', 'chat_id' => 'DC10', 'message' => ' وصلت ']));
        [$tokens, $body] = $this->push->sent[0];
        $this->assertSame(['dev-customer'], $tokens);
        $this->assertSame(['Courier', 'وصلت', '8', 'DC10'], [$body['title'], $body['text'], $body['data']['notification_type'], $body['data']['order_id']]);
    }

    public function test_someone_elses_order_or_branch_is_refused(): void
    {
        $this->assertSame(404, $this->ask(['chat' => 'order', 'chat_id' => 'DC11', 'message' => 'x']));
        $this->assertSame(404, $this->ask(['chat' => 'branch', 'receiver_id' => 5, 'message' => 'x']));
        $this->assertSame(404, $this->ask(['chat' => 'branch', 'receiver_id' => 3, 'message' => 'x']));
        $this->assertSame([], $this->push->sent);
    }

    public function test_branch_and_support_get_the_message(): void
    {
        $this->assertSame(200, $this->ask(['chat' => 'branch', 'receiver_id' => 4, 'message' => 'x']));
        $this->assertSame(200, $this->ask(['chat' => 'support', 'message' => 'x']));
        $this->assertSame(200, $this->ask(['chat' => 'branch', 'receiver_id' => 1, 'message' => 'x']));
        $this->assertSame([['dev-branch', 'web-branch'], ['dev-admin'], ['', 'dev-admin']], array_column($this->push->sent, 0));
        $this->assertSame('2', $this->push->sent[0][1]['data']['sender_id']);
    }

    public function test_only_couriers_with_a_valid_request(): void
    {
        $this->assertSame(403, $this->ask(['chat' => 'support', 'message' => 'x'], 3));
        $this->expectException(ValidationException::class);
        $this->ask(['chat' => 'order', 'chat_id' => '10', 'message' => 'x']);
    }
}
