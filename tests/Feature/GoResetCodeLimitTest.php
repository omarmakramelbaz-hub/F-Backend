<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class GoResetCodeLimitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\EnsureGoSchema::class);
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array']);
        DB::purge('sqlite');
        DB::connection()->getSchemaBuilder()->create('users', function ($t) {
            $t->id();
            foreach (['email', 'mobile', 'account_type', 'app_scope', 'email_code'] as $c) $t->string($c)->nullable();
            $t->boolean('forget_password')->default(false);
            $t->softDeletes();
            $t->timestamps();
        });
        DB::table('users')->insert(['id' => 1, 'email' => 'a@example.test', 'account_type' => 'user', 'app_scope' => 'go', 'email_code' => '1111']);
        RateLimiter::clear('reset-code:'.sha1('go|a@example.test'));
    }

    protected function tearDown(): void
    {
        // Eloquent remembers this test's small users table; later tests need their own columns.
        $columns = new \ReflectionProperty(\Illuminate\Database\Eloquent\Model::class, 'guardableColumns');
        $columns->setAccessible(true);
        $columns->setValue(null, []);
        parent::tearDown();
    }

    private function attempt(string $code, string $ip = '10.0.0.1')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->withHeaders(['X-App-Scope' => 'go'])
            ->postJson('/api/user/check_code', ['email' => 'a@example.test', 'code' => $code]);
    }

    public function test_five_wrong_codes_cancel_the_code_from_any_address(): void
    {
        foreach (range(1, 5) as $i) $this->attempt('222'.$i, '10.0.0.'.$i)->assertStatus(500);
        $this->attempt('1111', '10.0.0.9')->assertStatus(429);
        $this->assertNull(DB::table('users')->value('email_code'));
        $this->assertSame(0, (int) DB::table('users')->value('forget_password'));
    }

    public function test_the_right_code_still_works_after_a_mistake(): void
    {
        $this->attempt('2222')->assertStatus(500);
        $this->attempt('1111')->assertOk();
        $this->assertSame(1, (int) DB::table('users')->value('forget_password'));
    }
}
