<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Clients\BlankCopy;
use App\Services\Clients\ClientAssistant;
use App\Services\Clients\ClientChannels;
use App\Services\Clients\ClientSite;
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
        $this->assertFileExists(public_path(Client::MARKER));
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
        // The owner starts at the same home as any restaurant's; a page that needs a branch leads to adding one.
        $home = $this->keep('home-new', $owner()->get('/admin/dashboard'))->assertOk()->assertSee('data-setup-first', false)->getContent();
        $this->assertDoesNotMatchRegularExpression('/فسخانستا/u', base64_decode(explode('|', explode('base64,', $home)[1])[0]));
        $owner()->get('/admin/takeaway')->assertRedirect(route('setup.index'));
        $this->keep('setup-new', $owner()->get('/admin/setup'))->assertOk();
        $branchForm = ['name' => 'فرع الدقي', 'mobile' => '٠١٠٠٠٠٠٠٠٠١', 'password' => 'branch-test-1', 'address' => 'الدقي'];
        $owner()->post('/admin/setup/branch', ['mobile' => '123'] + $branchForm)->assertSessionHasErrors('mobile');
        $owner()->post('/admin/setup/branch', $branchForm)->assertSessionHasNoErrors()->assertSessionHas('success');
        $owner()->post('/admin/setup/branch', ['name' => 'فرع تاني'] + $branchForm)->assertSessionHas('error');
        $this->assertSame(1, DB::table('resturants')->count());
        $account = User::withoutGlobalScopes()->where('account_type', 'vendor')->firstOrFail();
        $this->assertSame('1000000001', $account->mobile);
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
        $owner()->postJson(route('employees.save'), ['branch' => 'f:'.$branch, 'idempotency_key' => '00000000-0000-4000-8000-000000000002', 'name' => 'أحمد',
            'job_title' => 'كاشير', 'hired_on' => now()->format('Y-m-d'), 'active' => true, 'salary' => '6000.00', 'effective_month' => now()->format('Y-m')])->assertOk();
        $this->assertSame(1, DB::table('branch_employees')->count());
        $this->keep('setup-started', $owner()->get('/admin/setup'))->assertOk()->assertSee('1 موظف');
        // The branch signs in with the mobile and the password the owner chose.
        Auth::guard('admin')->logout();
        $this->post('/admin/signin', ['email' => '01000000001', 'password' => 'branch-test-1'])->assertRedirect(url('admin/dashboard'));
        $this->assertSame((int) $account->id, Auth::guard('admin')->id());
        $this->assertFalse(\App\Services\Clients\RestaurantSetup::for($account));
        // A new device waits for the owner, who sees it on the setup page and approves it.
        $this->get('/admin/dashboard')->assertForbidden();
        $this->keep('setup-device', $owner()->get('/admin/setup'))->assertOk()->assertSee('1 مستني موافقتك');
        $owner()->post(route('dashboard-devices.decide', DB::table('dashboard_devices')->where('status', 'pending')->value('id')), ['decision' => 'approve'])->assertSessionHas('success');
        $this->actingAs(User::withoutGlobalScopes()->findOrFail($account->id), 'admin');
        $this->get('/admin/login')->assertRedirect(url('admin/dashboard'));
        $this->keep('branch-home', $this->get('/admin/dashboard'))->assertOk();
        foreach (['/admin/setup', '/admin/channels'] as $closed) $this->get($closed)->assertNotFound();
        // The branch's own account sees its branch, and only that.
        $this->actingAs(User::withoutGlobalScopes()->findOrFail($account->id), 'admin');
        $this->assertSame(['f:'.$branch], array_column(app(\App\Services\Dashboard\TakeawayAccess::class)->branches($account), 'value'));
    }

    /** The owner says where the branch delivers and opens the site; a customer then orders from it. */
    public function test_a_customer_orders_from_the_restaurants_own_website(): void
    {
        $directory = sys_get_temp_dir().'/blank-site-'.bin2hex(random_bytes(6));
        $this->app->bind(ClientSite::class, fn () => new ClientSite($directory));
        \Illuminate\Support\Facades\Cache::flush();
        $owner = fn () => $this->actingAs($this->owner(), 'admin');
        $branch = (int) DB::table('resturants')->value('id');
        $this->keep('site-new', $owner()->get('/admin/site'))->assertOk()->assertSee('ناقص');
        $look = ['headline' => 'مشويات على الفحم', 'color' => '#7c2d12', 'open' => '1'];
        $owner()->post('/admin/site', $look)->assertSessionHas('error');
        $this->get('/')->assertRedirect(url('admin/login'));
        $this->postJson('/shop/branches', [])->assertNotFound();
        $owner()->post('/admin/site/branches/'.$branch, ['radius' => 5, 'km_price' => 10])->assertSessionHasErrors('lat');
        $spot = ['lat' => '30.0384', 'lng' => '31.2109', 'radius' => 5, 'km_price' => 10];
        $owner()->post('/admin/site/branches/'.$branch, $spot + ['min_delivery' => 31])->assertSessionHasErrors('min_delivery');
        $owner()->post('/admin/site/branches/'.$branch, $spot + ['min_delivery' => 15])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $owner()->post('/admin/site', ['color' => '#ffe066'] + $look)->assertSessionHasErrors('color');
        $owner()->post('/admin/site', $look)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->keep('site-ready', $owner()->get('/admin/site'))->assertOk()->assertSee('مفتوح للعملاء');

        Auth::forgetGuards();
        $home = $this->keep('website', $this->get('/'))->assertOk()->assertSee(Client::name('ar'))->assertSee('مشويات على الفحم')->assertSee('#7c2d12')->assertSee('فرع الدقي');
        $this->assertDoesNotMatchRegularExpression(self::BRAND, $home->getContent());
        $script = $this->get('/shop/site.js')->assertOk()->getContent();
        foreach ([$home->getContent(), $script] as $text) $this->assertDoesNotMatchRegularExpression('/متجر|متاجر|اللمة/u', $text);
        $privacy = $this->keep('privacy', $this->get('/privacy-policy.html'))->assertOk()->assertSee('owner@restaurant.test');
        $this->assertDoesNotMatchRegularExpression(self::BRAND, $privacy->getContent());
        $this->assertStringContainsString('Disallow: /admin', $this->get('/robots.txt')->assertOk()->getContent());

        // One browser all along, as a customer's is.
        $this->withCredentials()->withCookie(config('session.cookie'), str_repeat('s', 40));
        $place = ['customer_name' => 'سارة علي', 'customer_phone' => '01112345678', 'area' => 'المهندسين', 'address' => 'شارع جامعة الدول، عمارة 5',
            'latitude' => 30.0500, 'longitude' => 31.2000, 'location_confirmed' => true];
        $this->postJson('/shop/branches', ['latitude' => 31.2, 'longitude' => 29.9] + $place)->assertOk()->assertJsonPath('branches', []);
        $this->postJson('/shop/branches', $place)->assertOk()->assertJsonPath('branches.0.name', 'فرع الدقي')->assertJsonPath('branches.0.open', true);
        $menu = $this->getJson('/shop/catalog?branch_id='.$branch)->assertOk()->assertJsonPath('products.0.price', '100.00')->json();
        $quote = $this->postJson('/shop/quote', $place + ['branch_id' => $branch, 'items' => [['product_id' => $menu['products'][0]['id'],
            'quantity' => '2', 'quantity_mode' => 'piece']]])->assertOk()->assertJsonPath('summary.subtotal', '200.00')->json();
        // 1.7 km: the price of two to three kilometres, three times the kilometre.
        $this->assertSame('30.00', $quote['summary']['delivery']);
        $this->postJson('/shop/checkout', ['token' => $quote['token'], 'idempotency_key' => '00000000-0000-4000-8000-000000000004'])
            ->assertOk()->assertJsonPath('order.total', $quote['summary']['total']);
        $this->assertSame(1, DB::table('web_storefront_orders')->where('branch_id', $branch)->count());

        // The menu link of a chat shows the same menu under the restaurant's own name.
        $token = str_repeat('a', 40);
        DB::table('chat_menu_links')->insert(['token_hash' => hash('sha256', $token), 'channel' => 'whatsapp', 'conversation_id' => 1, 'actor_id' => 1,
            'expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now()]);
        $page = $this->keep('chat-menu', $this->get('/m/'.$token))->assertOk()->assertSee('منيو '.Client::name('ar'))->assertSee('--brand:#7c2d12', false);
        $this->assertDoesNotMatchRegularExpression(self::BRAND, $page->getContent());
        $this->getJson('/m/'.$token.'/menu?branch='.$branch)->assertOk()->assertJsonPath('products.0.name', $menu['products'][0]['name']);
        $this->postJson('/m/'.$token.'/quote', ['branch' => $branch, 'latitude' => 30.05, 'longitude' => 31.2])->assertOk()->assertJsonPath('known', true);
        DB::table('chat_menu_links')->where('token_hash', hash('sha256', $token))->delete();
    }

    /** The restaurant pays for its own AI: its key is checked, kept hidden, and used only when an employee asks. */
    public function test_the_restaurant_uses_its_own_ai_key(): void
    {
        $directory = sys_get_temp_dir().'/blank-assistant-'.bin2hex(random_bytes(6));
        $this->app->bind(ClientAssistant::class, fn () => new ClientAssistant($directory));
        $key = 'sk-ant-'.str_repeat('t', 40); $answer = 401; $asked = [];
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(function ($request) use (&$answer, &$asked) { $asked[] = [$request->method(), $request->url(), $request->header('x-api-key')[0] ?? null]; return Http::response([], $answer); });
        $owner = fn () => $this->actingAs($this->owner(), 'admin');
        $this->keep('assistant-new', $owner()->get('/admin/assistant'))->assertOk();
        $owner()->post('/admin/assistant', ['key' => 'not a key'])->assertSessionHas('error')->assertSessionMissing('_old_input');
        $this->assertSame([], $asked);
        $owner()->post('/admin/assistant', ['key' => $key])->assertSessionHas('error');
        $this->assertFalse(app(ClientAssistant::class)->connected());
        $answer = 200;
        $owner()->post('/admin/assistant', ['key' => $key])->assertSessionHas('success');
        $this->assertSame(['GET', 'https://api.anthropic.com/v1/models/'.ClientAssistant::MODEL, $key], end($asked));
        $this->assertStringNotContainsString($key, file_get_contents($directory.'/assistant'));
        $this->assertStringNotContainsString($key, $this->keep('assistant-ready', $owner()->get('/admin/assistant'))->assertOk()->getContent());
        app(ClientAssistant::class)->apply();
        $this->assertSame([$key, $key, true], [config('whatsapp_orders.api_key'), config('meta_orders.api_key'), config('whatsapp_orders.enabled')]);
        $this->assertNull(config('services.anthropic.key'));

        // The employee's button reads the chat with this key, and the question holds nothing of Fasakhansta's name.
        $sent = [];
        (new \App\Services\Dashboard\WhatsAppOrderAiProvider(function ($body, $used) use (&$sent) { $sent[] = [$body, $used]; return ['status' => 503, 'body' => '']; }))
            ->extract([['id' => 'm1', 'speaker' => 'customer', 'sent_at' => '2026-12-28 10:00:00', 'text' => 'عايز 2 كفتة', 'location' => null]]);
        $this->assertCount(1, $sent);
        $this->assertSame($key, $sent[0][1]);
        $this->assertDoesNotMatchRegularExpression('/fasakhansta/i', $sent[0][0]);
        $this->assertStringContainsString(Client::name('en'), $sent[0][0]);
        // Even with a key, nothing answers customers by itself.
        DB::table('meta_ai_controls')->update(['policy' => json_encode(['enabled' => true] + \App\Services\Dashboard\MetaAiControl::defaults())]);
        foreach (['whatsapp', 'messenger', 'instagram'] as $channel) $this->assertFalse(app(\App\Services\Dashboard\MetaAiControl::class)->gate($channel)['effective']);
        DB::table('meta_ai_controls')->update(['policy' => json_encode(\App\Services\Dashboard\MetaAiControl::defaults())]);
        $owner()->post('/admin/assistant/disconnect')->assertSessionHas('success');
        $this->assertFalse(app(ClientAssistant::class)->connected());
    }

    /** The cashier's direct-print file opens the restaurant's own address. */
    public function test_the_printing_file_belongs_to_the_restaurant(): void
    {
        config(['app.url' => 'https://sharkawy.example.com']);
        $file = $this->actingAs($this->owner(), 'admin')->get('/admin/print-settings/launcher')->assertOk()->getContent();
        $this->assertStringContainsString("'https://sharkawy.example.com/admin/dashboard'", $file);
        $this->assertDoesNotMatchRegularExpression(self::BRAND, $file);
    }

    /** A customer's message reaches the restaurant's own inbox through the number its owner connected. */
    public function test_a_message_to_the_restaurants_own_number_arrives(): void
    {
        $directory = sys_get_temp_dir().'/blank-channels-'.bin2hex(random_bytes(6));
        $this->app->bind(ClientChannels::class, fn () => new ClientChannels($directory));
        config(['app.url' => 'https://sharkawy.example.com']);
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(function ($request) {
            if ($request->method() === 'POST') return Http::response(['success' => true]);
            if (str_contains($request->url(), 'debug_token')) return Http::response(['data' => ['is_valid' => true, 'app_id' => '700700700', 'expires_at' => 0,
                'scopes' => ['whatsapp_business_management', 'whatsapp_business_messaging', 'pages_messaging', 'pages_manage_metadata']]]);
            if (str_contains($request->url(), 'me/accounts')) return Http::response(['data' => [['id' => '333000333', 'name' => 'مطعم الشرقاوي', 'access_token' => 'page-token-for-the-test']]]);
            return Http::response(['data' => [['id' => '222000222', 'display_phone_number' => '+20 100 000 0001', 'verified_name' => 'Sharkawy', 'status' => 'CONNECTED']]]);
        });
        $secret = str_repeat('ab', 16);
        $owner = fn () => $this->actingAs($this->owner(), 'admin');
        $this->keep('channels-new', $owner()->get('/admin/channels'))->assertOk();
        $owner()->post('/admin/channels/connect', ['app_id' => '700700700', 'app_secret' => $secret, 'access_token' => 'short', 'waba_id' => '111000111'])
            ->assertSessionHas('error')->assertSessionMissing('_old_input');
        $owner()->post('/admin/channels/connect', ['app_id' => '700700700', 'app_secret' => $secret, 'access_token' => 'test-permanent-token-of-the-restaurant',
            'waba_id' => '111000111'])->assertSessionHas('success');
        $page = $this->keep('channels-choose', $owner()->get('/admin/channels'))->assertOk()->assertSee('+20 100 000 0001');
        $this->assertStringNotContainsString($secret, $page->getContent());
        $this->assertStringNotContainsString('test-permanent-token', $page->getContent());
        $owner()->post('/admin/channels/activate', ['phone' => '111000111:222000222', 'pages' => ['333000333']])->assertSessionHas('success');
        app(ClientChannels::class)->apply();

        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '111000111', 'changes' => [['field' => 'messages', 'value' => [
            'messaging_product' => 'whatsapp', 'metadata' => ['display_phone_number' => '201000000001', 'phone_number_id' => '222000222'],
            'contacts' => [['profile' => ['name' => 'عميل'], 'wa_id' => '201111111111']],
            'messages' => [['from' => '201111111111', 'id' => 'wamid.dGVzdA==', 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => 'عايز أطلب كفتة']]]]]]]]]);
        $send = fn (string $key) => $this->call('POST', '/api/whatsapp/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, $key)], $body);
        $send(str_repeat('cd', 16))->assertForbidden();
        $send($secret)->assertOk();
        $this->artisan('whatsapp:consume-inbox')->assertExitCode(0);
        $chat = DB::table('whatsapp_inbox_conversations')->first();
        $this->assertSame(['111000111', '222000222'], [$chat->waba_id, $chat->phone_number_id]);
        $owner()->getJson('/admin/whatsapp/conversations/'.$chat->id.'/messages')->assertOk()->assertJsonPath('messages.0.text', 'عايز أطلب كفتة');
        // The answer leaves from the restaurant's own number, with its own token.
        $sent = []; $texts = [];
        $replies = new \App\Services\Dashboard\WhatsAppReplyService(function ($endpoint, $payload, $token) use (&$sent, &$texts) {
            $sent[] = [$endpoint, $token];
            $texts[] = json_encode($payload, JSON_UNESCAPED_UNICODE);
            return ['status' => 200, 'body' => json_encode(['messaging_product' => 'whatsapp', 'contacts' => [['input' => '201111111111', 'wa_id' => '201111111111']],
                'messages' => [['id' => 'wamid.cmVwbHk=']]])];
        });
        $replies->send($this->owner(), (int) $chat->id, ['client_request_id' => '00000000-0000-4000-8000-000000000003', 'text' => 'تمام يا فندم',
            'expected_inbound_id' => (int) DB::table('whatsapp_inbox_messages')->max('id')]);
        $this->assertSame([['https://graph.facebook.com/v25.0/222000222/messages', 'test-permanent-token-of-the-restaurant']], $sent);
        // The chat's menu button sends the restaurant's own menu, and promises nothing in Fasakhansta's words.
        $this->app->bind(\App\Services\Dashboard\WhatsAppReplyService::class, fn () => $replies);
        \Illuminate\Support\Facades\URL::forceRootUrl('https://sharkawy.example.com');
        \Illuminate\Support\Facades\URL::forceScheme('https');
        $owner()->postJson(route('chat-menu.link'), ['channel' => 'whatsapp', 'conversation' => (int) $chat->id])->assertOk();
        $this->assertStringContainsString('منيو '.Client::name('ar'), end($texts));
        $this->assertDoesNotMatchRegularExpression(self::BRAND, end($texts));
        $owner()->postJson(route('chat-menu.links'), ['channel' => 'whatsapp', 'conversation' => (int) $chat->id])->assertStatus(409);
        $owner()->get('/admin/meta/connection')->assertRedirect(route('channels.index'));
        $owner()->post('/admin/channels/disconnect')->assertSessionHas('success');
        $this->assertFalse(app(ClientChannels::class)->connected());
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
        $failed = []; $branded = []; $dead = []; $opened = 0;
        $platform = '~href="[^"]*/admin/((?:'.implode('|', array_map(fn ($page) => preg_quote($page, '~'), \App\Http\Middleware\ClientGate::PLATFORM_PAGES)).')(?:[/?"][^"]*)?)"?~';
        foreach (['ar', 'en'] as $language) foreach (array_diff($this->pages(), self::CLOSED_EVERYWHERE) as $page) {
            Auth::forgetGuards();
            $response = $this->actingAs($this->owner(), 'admin')->withSession(['lang_code' => $language])->get($page);
            if ($response->getStatusCode() >= 500) { $failed[] = $page.' '.$response->getStatusCode().' '.mb_substr((string) optional($response->exception ?? null)->getMessage(), 0, 160); continue; }
            if ($response->getStatusCode() !== 200) continue;
            $opened++;
            $content = $response->baseResponse instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse
                || $response->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? '' : (string) $response->getContent();
            if (preg_match_all($platform, $content, $links)) foreach (array_unique($links[1]) as $link) $dead[$link][] = $page;
            if (preg_match_all('/.{0,40}(?:فسخ|توسكانيني|fas(?:a)?kh(?!anstaDesktop)|toscanini|1285545554).{0,40}/iu', preg_replace('/"fasakhansta_(?:users|stores)"/', '', $this->visible($content)), $found))
                $branded[] = $language.' '.$page.' => '.implode(' | ', array_slice(array_unique($found[0]), 0, 3));
        }
        fwrite(STDERR, "\nOpened $opened pages\nFAILED\n".implode("\n", array_unique($failed))."\nBRANDED\n".implode("\n", $branded)."\nCLOSED LINKS\n".implode("\n", array_map(fn ($link) => $link.' <= '.count($dead[$link]).' '.$dead[$link][0], array_keys($dead)))."\n");
        $this->assertSame([], array_values(array_unique($failed)));
        $this->assertSame([], $branded);
        $this->assertSame([], array_keys($dead));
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
        $this->actingAs($this->owner(), 'admin')->get('/admin/erp-clients')->assertNotFound();
        $this->keep('client-dashboard', $this->actingAs($this->owner(), 'admin')->get('/admin/dashboard'))->assertOk();
        config(['client.code' => Client::HOME, 'client.registry' => true]);
        $registry = app(\App\Services\Clients\ClientRegistry::class);
        foreach ([['sharkawy', 'مطعم الشرقاوي', today('Africa/Cairo')->addMonths(8)], ['bahr', 'مطعم البحر', today('Africa/Cairo')->addDays(12)],
            ['nile', 'كافيه النيل', today('Africa/Cairo')->subDays(20)]] as [$code, $name, $until])
            $registry->create(['code' => $code, 'name' => $name, 'domain' => $code.'.example.com', 'yearly_fee' => 12000,
                'paid_until' => $until->format('Y-m-d'), 'grace_days' => 7], 1);
        $registry->suspend(2, 1);
        $page = $this->keep('clients', $this->actingAs($this->owner(), 'admin')->get('/admin/erp-clients'))->assertOk();
        foreach (['مطعم الشرقاوي', 'مطعم البحر', 'كافيه النيل', 'sharkawy.example.com'] as $text) $page->assertSee($text);
        $this->keep('new-code', $this->actingAs($this->owner(), 'admin')->withSession(['erp_link_code' => str_repeat('ab', 32)])->get('/admin/erp-clients'))->assertOk();
    }

    /** The page, kept for a look by eye. */
    private function keep(string $name, $response)
    {
        if (!is_dir(storage_path('pages'))) mkdir(storage_path('pages'));
        file_put_contents(storage_path('pages/'.$name.'.html'), $response->getContent());
        return $response;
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
