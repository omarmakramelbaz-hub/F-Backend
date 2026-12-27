<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Clients\BlankCopy;
use App\Services\Clients\ClientSubscription;
use App\Support\Client;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * A new restaurant's copy from nothing, on a real empty MySQL database (.github/workflows/client-copy-tests.yml starts
 * it with the restaurant's own CLIENT_* values). Skipped anywhere else, so it never touches another database.
 */
class BlankCopyTest extends TestCase
{
    private const BRAND = '/فسخ|توسكانيني|fas(?:a)?kh(?!anstaDesktop)|toscanini|01285545554|1285545554/iu';
    private static bool $installed = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('BLANK_COPY_TEST') !== '1') $this->markTestSkipped('Needs the empty database of its own workflow.');
        Http::fake();
        if (self::$installed) return;
        $this->artisan('erp:install')
            ->expectsQuestion('Owner name', 'أونر المطعم')->expectsQuestion('Owner email', 'owner@restaurant.test')
            ->expectsQuestion('Owner password (10 characters or more)', 'blank-copy-test')
            ->expectsQuestion('Repeat the password', 'blank-copy-test')->assertExitCode(0);
        self::$installed = true;
    }

    private function owner(): User
    {
        return User::withoutGlobalScopes()->findOrFail(1);
    }

    public function test_the_copy_holds_its_owner_and_nothing_of_anyone_else(): void
    {
        $this->assertFalse(Client::isHome());
        $expected = ['users', 'roles', 'permissions', 'role_has_permissions', 'model_has_roles', 'settings', 'migrations', 'meta_ai_controls',
            'meta_comment_ai_settings', 'crm_whatsapp_settings', 'crm_whatsapp_dispatch_gate', 'crm_customer_sync_states'];
        $filled = [];
        foreach (DB::select("SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE()") as $table)
            if (!in_array($table->name, $expected, true) && DB::table($table->name)->exists()) $filled[] = $table->name;
        // Pages opened by the other test may record the owner's own device and visits; nothing else.
        $this->assertSame([], array_values(array_diff($filled, ['dashboard_devices'])));
        $this->assertSame(1, DB::table('users')->count());
        $this->assertDoesNotMatchRegularExpression(self::BRAND, DB::table('settings')->get()->toJson(JSON_UNESCAPED_UNICODE));
        $this->assertTrue($this->owner()->hasRole('Super Admin'));
        $this->assertTrue($this->owner()->can('setting-list'));
    }

    public function test_every_migration_is_known_to_the_copy(): void
    {
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        foreach (glob(database_path('migrations/*.php')) as $file)
            $this->assertTrue(DB::table('migrations')->where('migration', basename($file, '.php'))->exists(), basename($file));
    }

    public function test_it_refuses_a_database_that_holds_anything(): void
    {
        $this->artisan('erp:install')->assertExitCode(1);
        $this->assertSame(1, DB::table('users')->count());
        config(['client.code' => Client::HOME]);
        $this->assertNotNull(app(BlankCopy::class)->refusal());
    }

    public function test_the_configuration_holds_no_fasakhansta_account(): void
    {
        foreach (['services.fcm.project_id', 'services.support_chat.project_id', 'services.google.client_id', 'services.google.android_client_id',
            'services.meta_conversions.android_package', 'services.meta_conversions.ios_bundle_id', 'meta_comment_ai.api_key',
            'whatsapp_orders.api_key', 'fasakhansta_ai_training.messages_api_key'] as $key) $this->assertNull(config($key), $key);
        $this->assertDoesNotMatchRegularExpression(self::BRAND, json_encode(config('crm_whatsapp'), JSON_UNESCAPED_UNICODE));
        $this->assertSame([], config('takeaway.pinned_branches'));
    }

    public function test_the_owner_signs_in_and_the_public_pages_are_closed(): void
    {
        $this->get('/')->assertRedirect(url('admin/login'));
        foreach (['/products', '/about-us', '/downloadApp', '/shop/catalog'] as $page) $this->get($page)->assertNotFound();
        $login = $this->get('/admin/login')->assertOk();
        $this->assertDoesNotMatchRegularExpression(self::BRAND, $this->visible($login->getContent()));
        $this->post('/admin/signin', ['email' => 'owner@restaurant.test', 'password' => 'wrong-password'])->assertSessionHas('error');
        $this->post('/admin/signin', ['email' => 'owner@restaurant.test', 'password' => 'blank-copy-test'])->assertRedirect(url('admin/dashboard'));
        $this->assertSame(1, Auth::guard('admin')->id());
    }

    public function test_every_dashboard_page_opens_without_a_trace_of_fasakhansta(): void
    {
        $failed = []; $branded = []; $opened = 0;
        foreach (['ar', 'en'] as $language) foreach ($this->pages() as $page) {
            Auth::forgetGuards();
            $response = $this->actingAs($this->owner(), 'admin')->withSession(['lang_code' => $language])->get($page);
            if ($response->status() >= 500) { $failed[] = $page.' '.$response->status().' '.mb_substr((string) optional($response->exception)->getMessage(), 0, 160); continue; }
            if ($response->status() !== 200) continue;
            $opened++;
            $content = $response->baseResponse instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse
                || $response->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? '' : (string) $response->getContent();
            if (preg_match_all('/.{0,40}(?:فسخ|توسكانيني|fas(?:a)?kh(?!anstaDesktop)|toscanini|1285545554).{0,40}/iu', $this->visible($content), $found))
                $branded[] = $language.' '.$page.' => '.implode(' | ', array_slice(array_unique($found[0]), 0, 3));
        }
        fwrite(STDERR, "\nOpened $opened pages\nFAILED\n".implode("\n", array_unique($failed))."\nBRANDED\n".implode("\n", $branded)."\n");
        $this->assertSame([], array_values(array_unique($failed)));
        $this->assertSame([], $branded);
        $this->assertGreaterThan(80, $opened);
    }

    public function test_a_stopped_copy_closes_and_loses_nothing(): void
    {
        $directory = sys_get_temp_dir().'/blank-copy-'.bin2hex(random_bytes(6));
        $this->app->bind(ClientSubscription::class, fn () => new ClientSubscription($directory));
        $copy = app(ClientSubscription::class);
        $copy->link($secret = str_repeat('ab', 32));
        $body = fn (string $status, int $later) => json_encode(['client' => Client::code(), 'status' => $status, 'paid_until' => '2099-01-01',
            'grace_days' => 7, 'issued_at' => (int) round(microtime(true) * 1000) + $later]);
        $copy->receive($stop = $body('suspended', 0), ClientSubscription::sign($secret, $stop));
        $this->actingAs($this->owner(), 'admin')->get('/admin/dashboard')->assertStatus(402);
        $this->assertSame(1, DB::table('users')->count());
        $copy->receive($start = $body('active', 1000), ClientSubscription::sign($secret, $start));
        $this->actingAs($this->owner(), 'admin')->get('/admin/dashboard')->assertOk();
    }

    /** Every dashboard page that opens without a number in its address. */
    private function pages(): array
    {
        $pages = [];
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (!in_array('GET', $route->methods(), true) || strpos($uri, '{') !== false || strpos($uri, 'admin/') !== 0) continue;
            if (preg_match('~logout|login|change-language|callback|start$~i', $uri)) continue;
            $pages[] = '/'.$uri;
        }
        return array_values(array_unique($pages));
    }

    /** What a person reads: no comments, scripts, styles, or names inside tags (addresses of files, keys of the program). */
    private function visible(string $html): string
    {
        $html = preg_replace(['/<!--.*?-->/s', '/<style\b.*?<\/style>/is', '/<script\b.*?<\/script>/is'], ' ', $html);
        preg_match_all('/\b(?:alt|title|placeholder|aria-label|content)="([^"]*)"/iu', $html, $named);
        return strip_tags($html).' '.implode(' ', $named[1]);
    }
}
