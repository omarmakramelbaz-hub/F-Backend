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
    /**
     * Addresses that do not open on Fasakhansta's own site either: old ones whose code was removed, a branch account's
     * own report, and services that are switched on per site (support chat, the desktop program's own link).
     */
    private const CLOSED_EVERYWHERE = ['/admin/fcm_notifications', '/admin/admins', '/admin/pending_vendors/create', '/admin/orders/create',
        '/admin/subscribers', '/admin/subscribers/create', '/admin/show-all-mails', '/admin/reports/packages/export/excel',
        '/admin/reports/tickets/export/excel', '/admin/reports/valet-trackers/export/excel', '/admin/resturant-reports',
        '/admin/dashboard-inbox/support', '/admin/desktop-dashboard/workspace/challenge', '/admin/desktop-dashboard/workspace/local-session',
        '/admin/desktop-dashboard/session'];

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

    /** The first day of a restaurant: a branch account, its branch, an item, and a sale with its printed receipt. */
    public function test_a_first_branch_sells_its_first_order(): void
    {
        $owner = fn () => $this->actingAs($this->owner(), 'admin');
        $owner()->post('/admin/users', ['account_type' => 'vendor', 'name' => 'فرع الدقي', 'mobile' => '1000000001', 'email' => '',
            'password' => 'branch-test-1', 'roles_name' => ['فرع'], 'added_by' => 1])->assertSessionHasNoErrors()->assertSessionHas('success');
        $account = User::withoutGlobalScopes()->where('account_type', 'vendor')->firstOrFail();
        $owner()->post('/admin/resturants', ['added_by' => 1, 'user_id' => $account->id, 'name' => 'فرع الدقي', 'status' => 'opened'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $branch = (int) DB::table('resturants')->value('id');
        $this->assertSame(1, $branch);
        $owner()->post('/admin/categorys', ['added_by' => 1, 'name_ar' => 'مشويات', 'name_en' => 'Grill', 'status' => 'show'])->assertSessionHasNoErrors();
        $category = (int) DB::table('categories')->value('id');
        $owner()->post('/admin/products', ['added_by' => 1, 'category_id' => $category, 'name_ar' => 'كفتة مشوية', 'status' => 'show'])->assertSessionHasNoErrors();
        $product = (int) DB::table('products')->value('id');
        $owner()->post(route('resturant_products.store'), ['added_by' => 1, 'category_id' => $category, 'resturant_id' => $branch,
            'product_id' => $product, 'product_name' => 'كفتة', 'product_price' => 100])->assertSessionHasNoErrors()->assertSessionHas('success');
        $cart = ['branch' => 'f:'.$branch, 'discount' => '0.00', 'items' => [['product_id' => (int) DB::table('resturant_products')->value('id'),
            'quantity' => '2.000', 'quantity_mode' => 'piece']]];
        $quote = $owner()->postJson(route('takeaway.quote'), $cart)->assertOk()->assertJsonPath('total', '200.00')->json();
        $sale = $owner()->postJson(route('takeaway.checkout'), $cart + ['idempotency_key' => '00000000-0000-4000-8000-000000000001',
            'quote_hash' => $quote['quote_hash'], 'payment_method' => 'cash', 'cash_received' => '200.00', 'payment_confirmed' => true,
            'customer_phone' => '01012345678', 'service_consent' => true])->assertOk()->json();
        $receipt = $owner()->get(route('takeaway.print', $sale['receipt']['id']))->assertOk()->getContent();
        $this->assertStringContainsString(Client::name('ar'), $receipt);
        $this->assertStringContainsString(basename(Client::logo()), $receipt);
        $this->assertDoesNotMatchRegularExpression(self::BRAND, $this->visible($receipt));
        // The branch's own account sees its branch, and only that.
        $this->actingAs(User::withoutGlobalScopes()->findOrFail($account->id), 'admin');
        $this->assertSame(['f:'.$branch], array_column(app(\App\Services\Dashboard\TakeawayAccess::class)->branches($account), 'value'));
    }

    public function test_every_migration_is_known_to_the_copy(): void
    {
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        foreach (glob(database_path('migrations/*.php')) as $file)
            $this->assertTrue(DB::table('migrations')->where('migration', basename($file, '.php'))->exists(), basename($file));
    }

    public function test_it_refuses_a_database_that_holds_anything(): void
    {
        $before = DB::table('users')->count();
        $this->artisan('erp:install')->assertExitCode(1);
        $this->assertSame($before, DB::table('users')->count());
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
        foreach (['ar', 'en'] as $language) foreach (array_diff($this->pages(), self::CLOSED_EVERYWHERE) as $page) {
            Auth::forgetGuards();
            $response = $this->actingAs($this->owner(), 'admin')->withSession(['lang_code' => $language])->get($page);
            if ($response->getStatusCode() >= 500) { $failed[] = $page.' '.$response->getStatusCode().' '.mb_substr((string) optional($response->exception ?? null)->getMessage(), 0, 160); continue; }
            if ($response->getStatusCode() !== 200) continue;
            $opened++;
            $content = $response->baseResponse instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse
                || $response->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? '' : (string) $response->getContent();
            if (preg_match_all('/.{0,40}(?:فسخ|توسكانيني|fas(?:a)?kh(?!anstaDesktop)|toscanini|1285545554).{0,40}/iu', preg_replace('/"fasakhansta_(?:users|stores)"/', '', $this->visible($content)), $found))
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
        $closed = $this->actingAs($this->owner(), 'admin')->get('/admin/dashboard')->assertStatus(402);
        if (!is_dir(storage_path('pages'))) mkdir(storage_path('pages'));
        file_put_contents(storage_path('pages/stopped.html'), $closed->getContent());
        $this->assertTrue(DB::table('takeaway_orders')->exists());
        $copy->receive($start = $body('active', 1000), ClientSubscription::sign($secret, $start));
        $this->actingAs($this->owner(), 'admin')->get('/admin/dashboard')->assertOk();
    }

    /** The same code as the main site: its owner sees the register, and the pages are kept for a look by eye. */
    public function test_the_register_opens_for_the_main_owner(): void
    {
        $keep = function (string $name, $response) {
            if (!is_dir(storage_path('pages'))) mkdir(storage_path('pages'));
            file_put_contents(storage_path('pages/'.$name.'.html'), $response->getContent());
            return $response;
        };
        $this->actingAs($this->owner(), 'admin')->get('/admin/erp-clients')->assertNotFound();
        $keep('client-dashboard', $this->actingAs($this->owner(), 'admin')->get('/admin/dashboard'))->assertOk();
        config(['client.code' => Client::HOME, 'client.registry' => true]);
        $registry = app(\App\Services\Clients\ClientRegistry::class);
        foreach ([['sharkawy', 'مطعم الشرقاوي', today('Africa/Cairo')->addMonths(8)], ['bahr', 'مطعم البحر', today('Africa/Cairo')->addDays(12)],
            ['nile', 'كافيه النيل', today('Africa/Cairo')->subDays(20)]] as [$code, $name, $until])
            $registry->create(['code' => $code, 'name' => $name, 'domain' => $code.'.example.com', 'yearly_fee' => 12000,
                'paid_until' => $until->format('Y-m-d'), 'grace_days' => 7], 1);
        $registry->suspend(2, 1);
        $page = $keep('clients', $this->actingAs($this->owner(), 'admin')->get('/admin/erp-clients'))->assertOk();
        foreach (['مطعم الشرقاوي', 'مطعم البحر', 'كافيه النيل', 'sharkawy.example.com'] as $text) $page->assertSee($text);
        $keep('new-code', $this->actingAs($this->owner(), 'admin')->withSession(['erp_link_code' => str_repeat('ab', 32)])->get('/admin/erp-clients'))->assertOk();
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
