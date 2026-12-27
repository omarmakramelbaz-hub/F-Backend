<?php
namespace Tests\Feature;

use App\Http\Controllers\Api\V1\Delegate\DeviceController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PartnerDeviceTest extends TestCase
{
    private const PHONE = 'phone-token-0123456789-abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dropTables();
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('account_type'); $t->string('fcm_id')->nullable(); $t->timestamps(); });
        Schema::create('user_tokens', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->string('token'); $t->timestamps(); });
        DB::table('users')->insert([
            ['id' => 2, 'account_type' => 'delegate', 'fcm_id' => null], ['id' => 3, 'account_type' => 'delegate', 'fcm_id' => self::PHONE],
            ['id' => 4, 'account_type' => 'user', 'fcm_id' => self::PHONE],
        ]);
        DB::table('user_tokens')->insert([['user_id' => 3, 'token' => self::PHONE], ['user_id' => 4, 'token' => self::PHONE]]);
    }

    protected function tearDown(): void { $this->dropTables(); parent::tearDown(); }

    private function dropTables(): void { foreach (['user_tokens', 'users'] as $table) Schema::dropIfExists($table); }

    private function ask(int $actor, string $token = self::PHONE): int
    {
        auth('api')->setUser(User::findOrFail($actor));
        return (new DeviceController())(Request::create('/', 'POST', ['fcm_id' => $token]))->getStatusCode();
    }

    public function test_the_phone_is_saved_once_and_leaves_the_previous_partner(): void
    {
        $this->assertSame(200, $this->ask(2));
        $this->assertSame(200, $this->ask(2));
        $this->assertSame([2 => self::PHONE, 3 => null, 4 => self::PHONE], DB::table('users')->pluck('fcm_id', 'id')->all());
        $this->assertSame([2, 4], DB::table('user_tokens')->orderBy('user_id')->pluck('user_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_customers_and_bad_values_are_refused(): void
    {
        $this->assertSame(403, $this->ask(4));
        $this->expectException(ValidationException::class);
        $this->ask(2, 'short');
    }
}
