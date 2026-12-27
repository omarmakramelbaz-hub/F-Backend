<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Clients\ClientRegistry;
use App\Services\Clients\ClientSubscription;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** The register on the main dashboard, the signed message, and the client's copy that obeys it. */
class ErpClientsTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('d', 32)), 'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array',
            'client.code' => 'fasakhansta', 'client.registry' => true]);
        DB::purge('sqlite'); Schema::clearResolvedInstance('db.schema');
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('account_type'); $t->string('remember_token')->nullable();
            $t->unsignedBigInteger('owner_resturant_id')->nullable(); $t->unsignedBigInteger('added_by')->nullable(); $t->timestamps();
        });
        require_once base_path('database/migrations/2026_12_28_000100_create_erp_clients.php');
        (new \CreateErpClients())->up();
        foreach ([1, 2] as $id) DB::table('users')->insert(['id' => $id, 'name' => 'Account '.$id, 'account_type' => 'admin']);
        $this->directory = sys_get_temp_dir().'/erp-client-'.bin2hex(random_bytes(6));
        $this->app->bind(ClientSubscription::class, fn () => new ClientSubscription($this->directory));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        foreach (glob($this->directory.'/*') ?: [] as $file) unlink($file);
        if (is_dir($this->directory)) rmdir($this->directory);
        parent::tearDown();
    }

    private function add(array $changes = []): string
    {
        return app(ClientRegistry::class)->create($changes + ['code' => 'sharkawy', 'name' => 'الشرقاوي', 'domain' => 'sharkawy.example.com',
            'yearly_fee' => 12000, 'paid_until' => today('Africa/Cairo')->addYear()->format('Y-m-d'), 'grace_days' => 7], 1);
    }

    /** The two copies in one test: the message the register sends is taken by the client's own code. */
    private function connect(string $secret): void
    {
        $this->asClient(fn () => app(ClientSubscription::class)->link($secret));
        Http::fake(function ($request) {
            return $this->asClient(function () use ($request) {
                try { return Http::response(app(ClientSubscription::class)->receive($request->body(), $request->header(ClientSubscription::SIGNATURE)[0])); }
                catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) { return Http::response([], $error->getStatusCode()); }
            });
        });
    }

    private function asClient(\Closure $work)
    {
        config(['client.code' => 'sharkawy']);
        try { return $work(); } finally { config(['client.code' => 'fasakhansta']); }
    }

    private function owner(int $id = 1): self
    {
        return $this->actingAs(User::withoutGlobalScopes()->findOrFail($id), 'admin');
    }

    public function test_only_the_main_owner_reaches_the_clients(): void
    {
        $this->owner(2)->postJson('/admin/erp-clients/1/suspend')->assertForbidden();
        config(['client.registry' => false]);
        $this->owner(1)->postJson('/admin/erp-clients/1/suspend')->assertNotFound();
    }

    public function test_adding_a_client_shows_its_code_once_and_keeps_it_encrypted(): void
    {
        $fields = ['code' => 'sharkawy', 'name' => 'الشرقاوي', 'domain' => 'sharkawy.example.com', 'yearly_fee' => 12000,
            'paid_until' => '2027-12-31', 'grace_days' => 7];
        $code = $this->owner()->post('/admin/erp-clients', $fields)->assertRedirect()->getSession()->get('erp_link_code');
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $code);
        $this->assertStringNotContainsString($code, DB::table('erp_clients')->value('secret'));
        foreach (app(ClientRegistry::class)->all() as $row) $this->assertObjectNotHasProperty('secret', $row);
        foreach (['127.0.0.1', 'localhost', 'a.example.com:8080', 'a.example.com/x', 'https://a.example.com'] as $n => $domain)
            $this->owner()->postJson('/admin/erp-clients', ['code' => 'other-'.$n, 'domain' => $domain] + $fields)->assertStatus(422);
        $this->owner()->postJson('/admin/erp-clients', ['code' => 'fasakhansta', 'domain' => 'b.example.com'] + $fields)->assertStatus(422);
        $this->assertSame(1, DB::table('erp_clients')->count());
    }

    public function test_stopping_closes_the_clients_copy_and_resuming_opens_it(): void
    {
        $this->connect($this->add());
        $this->owner()->post('/admin/erp-clients/1/suspend')->assertSessionHas('success');
        $this->assertTrue($this->asClient(fn () => app(ClientSubscription::class)->blocked()));
        $this->asClient(function () {
            $this->get('/admin/login')->assertStatus(402)->assertSee('الاشتراك متوقف');
            $this->getJson('/api/v1/home')->assertStatus(402)->assertHeader('X-GO-Subscription', 'stopped');
            // A payment notice still reaches its own code (no such route here, so 404 and not 402).
            $this->assertNotSame(402, $this->postJson('/api/erp-test/webhook')->status());
        });
        // Fasakhansta's own site never stops, whatever lies beside it.
        $this->assertFalse(app(ClientSubscription::class)->blocked());
        $this->owner()->post('/admin/erp-clients/1/resume')->assertSessionHas('success');
        $this->assertFalse($this->asClient(fn () => app(ClientSubscription::class)->blocked()));
        $this->assertSame(['created', 'suspended', 'resumed'], DB::table('erp_client_events')->orderBy('id')->pluck('action')->all());
    }

    public function test_an_unpaid_year_stops_the_copy_by_itself_after_the_days_of_grace(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-28 10:00', 'Africa/Cairo'));
        config(['client.code' => 'sharkawy']);
        if (!is_dir($this->directory)) mkdir($this->directory);
        file_put_contents($this->directory.'/state', json_encode(['status' => 'active', 'paid_until' => '2027-01-10', 'grace_days' => 7, 'issued_at' => 1]));
        $copy = app(ClientSubscription::class);
        $this->assertFalse($copy->blocked());
        $this->assertStringContainsString('2027-01-10', $copy->notice());
        Carbon::setTestNow(Carbon::parse('2027-01-17 23:00', 'Africa/Cairo'));
        $this->assertFalse($copy->blocked());
        $this->assertStringContainsString('2027-01-17', $copy->notice());
        Carbon::setTestNow(Carbon::parse('2027-01-18 00:05', 'Africa/Cairo'));
        $this->assertTrue($copy->blocked());
    }

    public function test_renewing_adds_one_year_once_and_resumes(): void
    {
        $this->connect($this->add(['paid_until' => '2027-03-01']));
        Carbon::setTestNow(now()); // The signed time and the page belong to the same moment.
        app(ClientRegistry::class)->suspend(1, 1);
        $this->owner()->post('/admin/erp-clients/1/renew', ['paid_until' => '2027-03-01'])->assertSessionHas('success');
        $this->owner()->postJson('/admin/erp-clients/1/renew', ['paid_until' => '2027-03-01'])->assertStatus(409);
        $this->assertSame('2028-03-01', DB::table('erp_clients')->value('paid_until'));
        $this->assertFalse($this->asClient(fn () => app(ClientSubscription::class)->blocked()));
    }

    public function test_a_change_that_did_not_arrive_waits_and_is_sent_again(): void
    {
        $secret = $this->add();
        Http::fake(['*' => Http::response('', 500)]);
        $this->owner()->post('/admin/erp-clients/1/suspend')->assertSessionHas('error');
        $this->assertFalse(app(ClientRegistry::class)->all()[0]->delivered);
        Http::swap(new \Illuminate\Http\Client\Factory());
        $this->connect($secret);
        $this->artisan('erp-clients:deliver')->assertExitCode(0);
        $this->assertTrue(app(ClientRegistry::class)->all()[0]->delivered);
        $this->assertTrue($this->asClient(fn () => app(ClientSubscription::class)->blocked()));
    }

    public function test_another_server_at_the_clients_address_is_not_believed(): void
    {
        $this->add();
        Http::fake(['*' => Http::response(['success' => true, 'proof' => str_repeat('0', 64)])]);
        $this->assertFalse(app(ClientRegistry::class)->suspend(1, 1));
        $this->assertSame('wrong_server', DB::table('erp_clients')->value('delivery_error'));
    }

    public function test_forged_old_and_repeated_messages_change_nothing(): void
    {
        config(['client.code' => 'sharkawy']);
        $secret = str_repeat('ab', 32);
        app(ClientSubscription::class)->link($secret);
        $send = function (array $changes = [], ?string $key = null) use ($secret) {
            $body = json_encode($changes + ['client' => 'sharkawy', 'status' => 'suspended', 'paid_until' => '2027-01-01', 'grace_days' => 7,
                'issued_at' => (int) round(microtime(true) * 1000)]);
            return $this->call('POST', '/api/erp-client/state', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_GO_SIGNATURE' => ClientSubscription::sign($key ?? $secret, $body)], $body);
        };
        $send([], str_repeat('cd', 32))->assertForbidden();
        $send(['client' => 'another'])->assertStatus(422);
        $send(['issued_at' => (int) round(microtime(true) * 1000) - 600000])->assertStatus(409);
        $this->assertFalse(app(ClientSubscription::class)->blocked());
        $at = (int) round(microtime(true) * 1000);
        $send(['issued_at' => $at])->assertOk();
        $this->assertTrue(app(ClientSubscription::class)->blocked());
        $send(['issued_at' => $at, 'status' => 'active'])->assertStatus(409);
        // The way back in stays open while the copy is stopped.
        $send(['issued_at' => $at + 1, 'status' => 'active', 'paid_until' => '2099-01-01'])->assertOk();
        $this->assertFalse(app(ClientSubscription::class)->blocked());
    }

    public function test_the_main_site_takes_no_subscription(): void
    {
        $this->postJson('/api/erp-client/state', [])->assertNotFound();
    }
}
