<?php

namespace Tests\Feature;

use App\Services\Clients\BlankCopy;
use App\Services\Clients\HostedRestaurants;
use App\Support\Client;
use App\Support\HostedRestaurant;
use GuzzleHttp\Client as Browser;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Two restaurants added from the main owner's dashboard, on real MySQL databases and through a real web server that
 * reads its cached configuration, as the live site does (.github/workflows/client-copy-tests.yml starts it). The main
 * site holds marked records and accounts, and nothing of them may ever show in a restaurant, nor the other way round.
 */
class HostedRestaurantsTest extends TestCase
{
    /** Written into the main site's records, and into its environment by the workflow. */
    private const MARK = 'HOMEONLY';
    private const PASSWORD = 'owner-pass-12';
    private static array $code = [];
    private static bool $seeded = false;
    private static array $jars = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('HOSTED_TEST') !== '1') $this->markTestSkipped('Needs the databases and the web server of its own workflow.');
        if (self::$seeded) { foreach (DB::table('erp_clients')->orderBy('id')->get() as $n => $row) self::$code[$n] = $row->code; return; }
        config(['client.code' => 'seed']);
        app(BlankCopy::class)->install('Main '.self::MARK, 'main@home.test', 'main-owner-pass');
        unlink(public_path(Client::MARKER));
        config(['client.code' => Client::HOME]);
        $times = ['created_at' => now(), 'updated_at' => now()];
        DB::table('categories')->insert(['id' => 1, 'added_by' => 1, 'name_ar' => self::MARK, 'name_en' => self::MARK, 'status' => 'show', 'order' => 1] + $times);
        DB::table('products')->insert(['id' => 1, 'added_by' => 1, 'category_id' => 1, 'name_ar' => self::MARK, 'status' => 'show'] + $times);
        DB::table('resturants')->insert(['id' => 1, 'added_by' => 1, 'user_id' => 1, 'name' => 'Branch '.self::MARK, 'status' => 'opened']);
        self::$seeded = true;
        foreach (['مطعم الشرقاوي' => 'sharkawy@owner.test', 'مطعم البحر' => 'bahr@owner.test'] as $name => $email) {
            $answer = $this->submit('main', '/admin/erp-clients/open', $this->form($name, $email), '/admin/erp-clients');
            $this->assertStringContainsString('المطعم جاهز', $answer, mb_substr(strip_tags($answer), 0, 3000));
        }
        foreach (DB::table('erp_clients')->orderBy('id')->get() as $n => $row) self::$code[$n] = $row->code;
    }

    /** A page is long: only its words are shown when something is missing from it. */
    public static function assertStringContainsString(string $needle, string $haystack, string $message = ''): void
    {
        $words = preg_replace(['~<(script|style)\b.*?</\1>~is', '/<[^>]*>/', '/\s+/u'], ' ', $haystack);
        self::assertTrue(strpos($haystack, $needle) !== false, '«'.$needle.'» is not in: '.mb_substr((string) $words, 0, 700).' '.$message);
    }

    private function form(string $name, string $email): array
    {
        return ['name' => $name, 'owner_name' => 'أونر '.$name, 'owner_email' => $email, 'password' => self::PASSWORD, 'yearly_fee' => 12000,
            'paid_until' => today('Africa/Cairo')->addYear()->format('Y-m-d'), 'grace_days' => 7];
    }

    private const ACCOUNTS = ['main' => ['main@home.test', 'main-owner-pass'], 'a' => ['sharkawy@owner.test', self::PASSWORD], 'b' => ['bahr@owner.test', self::PASSWORD]];

    private function browser(CookieJar $jar): Browser
    {
        return new Browser(['base_uri' => getenv('HOSTED_TEST_URL'), 'cookies' => $jar, 'http_errors' => false, 'timeout' => 170,
            'allow_redirects' => ['track_redirects' => true]]);
    }

    private function jar(string $who): CookieJar
    {
        return self::$jars[$who] ??= $this->signIn(new CookieJar(), ...self::ACCOUNTS[$who]);
    }

    private function signIn(CookieJar $jar, string $login, string $password, ?string &$page = null, array $more = []): CookieJar
    {
        $browser = $this->browser($jar);
        $answer = $browser->post('/admin/signin', ['form_params' => ['_token' => $this->token($browser, '/admin/login'), 'email' => $login, 'password' => $password] + $more]);
        $page = (string) $answer->getBody();
        return $jar;
    }

    private function token(Browser $browser, string $page): string
    {
        $html = (string) $browser->get($page)->getBody();
        $this->assertMatchesRegularExpression('/name="_token" value="[^"]+"|csrf-token" content="[^"]+"/', $html, $page.': '.mb_substr(strip_tags($html), 0, 600));
        preg_match('/name="_token" value="([^"]+)"|csrf-token" content="([^"]+)"/', $html, $match);
        return $match[1] ?: $match[2];
    }

    private function page(string $who, string $page)
    {
        return $this->browser($this->jar($who))->get($page);
    }

    private function submit($who, $uri, $data = [], $from = '/admin/setup')
    {
        $browser = $this->browser($this->jar($who));
        $answer = $browser->post($uri, ['form_params' => ['_token' => $this->token($browser, $from)] + $data, 'headers' => ['Referer' => getenv('HOSTED_TEST_URL').$from]]);
        $this->assertLessThan(400, $answer->getStatusCode(), $uri.': '.mb_substr(strip_tags((string) $answer->getBody()), 0, 1500));
        return (string) $answer->getBody();
    }

    private function in(int $n, string $table)
    {
        return DB::table(DB::raw('`'.HostedRestaurants::database(self::$code[$n]).'`.`'.$table.'`'));
    }

    /** How many rows every table of the main site has, but what its own owner's visits write. */
    private function homeRows(): array
    {
        $rows = [];
        foreach (DB::select('SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE()') as $table)
            if (!in_array($table->name, ['dashboard_devices', 'erp_clients', 'erp_client_events'], true)) $rows[$table->name] = DB::table($table->name)->count();
        return $rows;
    }

    public function test_the_owner_opens_an_empty_dashboard_from_the_shared_sign_in_page(): void
    {
        $before = $this->homeRows();
        $setup = (string) $this->page('a', '/admin/dashboard')->getBody();
        $this->assertStringContainsString('جهّز مطعمك', $setup, mb_substr(strip_tags($setup), 0, 1500));
        $this->assertStringContainsString('مطعم الشرقاوي', $setup);
        $this->assertStringNotContainsString(self::MARK, $setup);
        $this->assertSame([1, 1, 0, 0], [$this->in(0, 'users')->count(), $this->in(1, 'users')->count(), $this->in(0, 'resturants')->count(), $this->in(0, 'products')->count()]);

        // What the owner adds is in that restaurant only.
        $this->submit('a', '/admin/setup/branch', ['name' => 'فرع الدقي', 'mobile' => '01000000001', 'password' => 'branch-test-1', 'address' => 'الدقي']);
        $this->submit('a', '/admin/categorys', ['added_by' => 1, 'name_ar' => 'مشويات', 'name_en' => 'Grill', 'status' => 'show']);
        $this->assertSame([1, 0], [$this->in(0, 'resturants')->count(), $this->in(1, 'resturants')->count()]);
        $this->assertSame([1, 0], [$this->in(0, 'categories')->count(), $this->in(1, 'categories')->count()]);
        $this->assertStringContainsString('ابدأ من هنا', (string) $this->page('b', '/admin/setup')->getBody());
        $this->assertSame($before, $this->homeRows());

        // The branch signs in on the same page with its mobile, and waits for its own restaurant's owner.
        $this->signIn(new CookieJar(), '01000000001', 'branch-test-1', $waiting);
        $this->assertStringContainsString('مستني موافقة', $waiting);
        $this->assertSame(1, $this->in(0, 'dashboard_devices')->where('status', 'pending')->count());
        // The main owner still sees the main dashboard, and a wrong password opens nothing.
        $this->assertStringContainsString('ملاك ERP', (string) $this->page('main', '/admin/erp-clients')->getBody());
        $this->signIn($jar = new CookieJar(), 'sharkawy@owner.test', 'wrong-password', $refused);
        $this->assertStringContainsString('data-dashboard-login', $refused);
        $this->assertNull($jar->getCookieByName(HostedRestaurant::COOKIE));
    }

    public function test_no_browser_reaches_another_restaurant_or_the_main_site(): void
    {
        $value = fn (string $who) => $this->jar($who)->getCookieByName(HostedRestaurant::COOKIE)->getValue();
        $with = function (string $who, ?string $restaurant) {
            $jar = new CookieJar();
            foreach ($this->jar($who)->toArray() as $cookie) if ($cookie['Name'] !== HostedRestaurant::COOKIE) $jar->setCookie(new \GuzzleHttp\Cookie\SetCookie($cookie));
            if ($restaurant !== null) $jar->setCookie(new \GuzzleHttp\Cookie\SetCookie(['Name' => HostedRestaurant::COOKIE, 'Value' => $restaurant, 'Domain' => '127.0.0.1', 'Path' => '/']));
            return $this->browser($jar)->get('/admin/erp-clients');
        };
        $signedOut = fn ($answer) => $this->assertStringContainsString('data-dashboard-login', (string) $answer->getBody());
        $signedOut($with('a', null));                      // A's session, on the main site
        $signedOut($with('a', $value('b')));               // A's session, inside B
        // The main owner's session opens nothing inside A: the browser is sent back to the main dashboard.
        $home = (string) $with('main', $value('a'))->getBody();
        $this->assertStringContainsString('ملاك ERP', $home);
        $this->assertStringNotContainsString('مطعم الشرقاوي', $home);
        $signedOut($with('a', self::$code[1].'.'.explode('.', $value('a'))[1])); // B's name with A's signature
        // The register of restaurants does not exist inside one.
        $this->assertSame(404, $this->page('a', '/admin/erp-clients')->getStatusCode());
        foreach (['/admin/env-setting', '/admin/go-stores'] as $closed)
            $this->assertSame(404, $this->page('a', $closed)->getStatusCode(), $closed);
        foreach (['/admin/channels', '/admin/site', '/admin/assistant'] as $own)
            $this->assertSame(200, $this->page('a', $own)->getStatusCode(), $own);
        // The website and the apps' addresses stay the main site's, whoever is signed in.
        $this->assertStringNotContainsString('مطعم الشرقاوي', (string) $this->page('a', '/')->getBody());
        // The pass from the sign-in page works once: opening its address again leads to the dashboard's own check.
        $this->assertSame(200, $this->page('a', '/admin/setup')->getStatusCode());
    }

    public function test_every_page_of_a_restaurant_opens_without_a_trace_of_the_main_site(): void
    {
        $failed = []; $leaked = []; $opened = 0;
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (!in_array('GET', $route->methods(), true) || strpos($uri, '{') !== false || strpos($uri, 'admin/') !== 0
                || preg_match('~logout|login|enter|change-language|callback|start$|resturantControl~i', $uri)) continue;
            $answer = $this->page('a', '/'.$uri);
            $html = (string) $answer->getBody();
            if ($answer->getStatusCode() >= 500) $failed[] = $uri.' '.$answer->getStatusCode();
            if (preg_match('/.{0,60}(?:'.self::MARK.'|01285545554).{0,60}/u', $html, $found)) $leaked[] = $uri.' => '.$found[0];
            if ($answer->getStatusCode() !== 200) continue;
            $opened++;
        }
        // The same addresses do not open on Fasakhansta's own site either (BlankCopyTest::CLOSED_EVERYWHERE).
        $known = ['admin/admins', 'admin/subscribers/create', 'admin/show-all-mails', 'admin/reports/packages/export/excel',
            'admin/reports/tickets/export/excel', 'admin/reports/valet-trackers/export/excel', 'admin/desktop-dashboard/session', 'admin/desktop-dashboard/workspace/challenge', 'admin/desktop-dashboard/workspace/local-session', 'admin/dashboard-inbox/support'];
        fwrite(STDERR, "\nOpened $opened\nFAILED ".implode("\n", $failed)."\nLEAKED ".implode("\n", $leaked)."\n");
        $this->assertSame([], array_values(array_filter($failed, fn ($page) => !in_array(strtok($page, ' '), $known, true))));
        $this->assertSame([], $leaked);
        $this->assertGreaterThan(60, $opened);
    }

    public function test_the_main_sites_accounts_are_empty_inside_a_restaurant(): void
    {
        $before = config()->all();
        $this->assertStringContainsString(self::MARK, json_encode($before));
        $inside = HostedRestaurant::within(self::$code[0], fn () => [config()->all(), DB::connection()->getDatabaseName(), storage_path(), Client::name('ar'), \App\Support\WhatsAppNumber::phone()]);
        $this->assertStringNotContainsString(self::MARK, json_encode($inside[0]));
        $this->assertSame([HostedRestaurants::database(self::$code[0]), 'مطعم الشرقاوي', ''], [$inside[1], $inside[3], $inside[4]]);
        $this->assertStringEndsWith('/restaurants/'.self::$code[0], $inside[2]);
        foreach (['app.key', 'jwt.secret', 'cache.prefix', 'session.files', 'cache.stores.file.path', 'filesystems.disks.local.root', 'filesystems.disks.public.root'] as $own)
            $this->assertNotSame(config($own), data_get($inside[0], $own), $own);
        // And everything is as it was afterwards, also when the work fails.
        try { HostedRestaurant::within(self::$code[0], fn () => throw new \LogicException('x')); } catch (\LogicException $error) { }
        $this->assertEquals($before, config()->all());
        $this->assertSame(['home_site', \App\Support\WhatsAppNumber::HOME_PHONE], [DB::connection()->getDatabaseName(), \App\Support\WhatsAppNumber::phone()]);
        $this->assertFalse(HostedRestaurant::active());
    }

    public function test_a_photo_is_served_from_the_restaurants_own_folder(): void
    {
        $picture = tempnam(sys_get_temp_dir(), 'photo').'.png';
        imagepng(imagecreatetruecolor(400, 300), $picture);
        $this->submit('a', '/admin/products', ['added_by' => 1, 'category_id' => $this->in(0, 'categories')->value('id'), 'name_ar' => 'كفتة مشوية', 'status' => 'show']);
        $browser = $this->browser($this->jar('a'));
        $fields = ['_token' => $this->token($browser, '/admin/setup'), 'added_by' => '1', 'category_id' => (string) $this->in(0, 'categories')->value('id'),
            'resturant_id' => (string) $this->in(0, 'resturants')->value('id'), 'product_id' => (string) $this->in(0, 'products')->value('id'), 'product_name' => 'كفتة', 'product_price' => '100'];
        $parts = array_map(fn ($name, $value) => ['name' => $name, 'contents' => $value], array_keys($fields), $fields);
        $saved = $browser->post('/admin/resturant_products', ['multipart' => [...$parts, ['name' => 'product_image', 'contents' => fopen($picture, 'r'), 'filename' => 'kofta.png']]]);
        $this->assertSame([1, 0], [$this->in(0, 'media')->count(), DB::table('media')->count()], mb_substr(strip_tags((string) $saved->getBody()), 0, 1500));
        $media = $this->in(0, 'media')->first();
        $own = '/storage/restaurants/'.self::$code[0];
        // Without any cookie, as a phone or a printed page asks for it: the photo itself, then its small copy.
        foreach (["$own/products/$media->id/$media->file_name", $own.'/thumbs/600/products/'.$media->id.'/'.pathinfo($media->file_name, PATHINFO_FILENAME).'.webp'] as $address) {
            $answer = $this->browser(new CookieJar())->get($address);
            $this->assertSame(200, $answer->getStatusCode(), $address);
            $this->assertStringStartsWith('image/', $answer->getHeaderLine('Content-Type'));
        }
        $this->assertSame(404, $this->browser(new CookieJar())->get("/storage/restaurants/".self::$code[1]."/products/$media->id/$media->file_name")->getStatusCode());
        $this->assertFileExists(HostedRestaurant::directory(self::$code[0])."/app/public/products/$media->id/$media->file_name");
        $page = (string) $browser->get('/admin/resturants/'.$fields['resturant_id'])->getBody();
        $this->assertDoesNotMatchRegularExpression('~/storage/(?!restaurants/)[^"\')]*kofta~', $page);
    }

    private function address(int $n, string $path = ''): string
    {
        return '/r/'.self::$code[$n].$path;
    }

    /** Reads a page and sends JSON as the website's own script does. */
    private function visitor(CookieJar $jar, string $page): \Closure
    {
        $browser = $this->browser($jar);
        $token = $this->token($browser, $page);
        return function (string $path, array $body) use ($browser, $token) {
            $answer = $browser->post($path, ['json' => $body, 'headers' => ['X-CSRF-TOKEN' => $token, 'Accept' => 'application/json']]);
            return [$answer->getStatusCode(), json_decode((string) $answer->getBody(), true) ?? (string) $answer->getBody()];
        };
    }

    public function test_a_customer_orders_from_the_website_of_one_restaurant(): void
    {
        $guest = $this->browser(new CookieJar());
        foreach ([0, 1] as $n) $this->assertSame(404, $guest->get($this->address($n))->getStatusCode());
        foreach (['/r/nowhere', $this->address(0, '/admin/setup'), $this->address(0, '/products'), $this->address(0, '/api/desktop-sync/v1/sync')] as $none)
            $this->assertSame(404, $guest->get($none)->getStatusCode(), $none);
        $branch = (int) $this->in(0, 'resturants')->value('id');
        $this->submit('a', '/admin/site/branches/'.$branch, ['lat' => '30.0384', 'lng' => '31.2109', 'radius' => 5, 'km_price' => 10], '/admin/site');
        $this->submit('a', '/admin/site', ['headline' => 'على الفحم', 'color' => '#7c2d12', 'open' => 1], '/admin/site');
        $this->assertStringContainsString($this->address(0).'"', (string) $this->page('a', '/admin/site')->getBody());

        // The main owner's own browser looks at it: what it sees is the restaurant, and its sign-in stays.
        $jar = $this->jar('main');
        $home = (string) $this->browser($jar)->get($this->address(0))->getBody();
        $this->assertStringContainsString('على الفحم', $home);
        $this->assertStringContainsString('مطعم الشرقاوي', $home);
        $this->assertStringNotContainsString(self::MARK, $home);
        $this->assertStringContainsString($this->address(0, '/shop/quote').'"', str_replace('\\/', '/', $home));
        $this->assertSame($this->address(0), $jar->getCookieByName('go_restaurant_site')->getPath());
        $this->assertStringContainsString('ملاك ERP', (string) $this->page('main', '/admin/erp-clients')->getBody());
        // A restaurant's owner stays inside too.
        $this->browser($this->jar('a'))->get($this->address(0));
        $this->assertSame(200, $this->page('a', '/admin/setup')->getStatusCode());
        $this->assertSame(404, $guest->get($this->address(1))->getStatusCode());
        $script = $guest->get($this->address(0, '/shop/site.js'));
        $this->assertSame(200, $script->getStatusCode());
        $this->assertStringContainsString("'".self::$code[0].'.web.cart', (string) $script->getBody());
        $this->assertSame(200, $guest->get($this->address(0, '/privacy-policy.html'))->getStatusCode());

        $before = $this->homeRows();
        $send = $this->visitor($customer = new CookieJar(), $this->address(0));
        $place = ['customer_name' => 'سارة علي', 'customer_phone' => '01112345678', 'area' => 'المهندسين', 'address' => 'شارع جامعة الدول، عمارة 5',
            'latitude' => 30.05, 'longitude' => 31.2, 'location_confirmed' => true];
        [$status, $found] = $send($this->address(0, '/shop/branches'), $place);
        $this->assertSame([200, 'فرع الدقي'], [$status, $found['branches'][0]['name'] ?? null], json_encode($found, JSON_UNESCAPED_UNICODE));
        $menu = json_decode((string) $this->browser($customer)->get($this->address(0, '/shop/catalog').'?branch_id='.$branch)->getBody(), true);
        $this->assertCount(1, $menu['products']);
        $this->assertStringContainsString('/storage/restaurants/'.self::$code[0].'/', $menu['products'][0]['image_url']);
        [$status, $quote] = $send($this->address(0, '/shop/quote'), $place + ['branch_id' => $branch,
            'items' => [['product_id' => $menu['products'][0]['id'], 'quantity' => '2', 'quantity_mode' => 'piece']]]);
        $this->assertSame([200, '200.00'], [$status, $quote['summary']['subtotal'] ?? null], json_encode($quote, JSON_UNESCAPED_UNICODE));
        // Looking at the menu again and again does not use up the tries of the last step.
        for ($n = 0; $n < 7; $n++) $this->browser($customer)->get($this->address(0, '/shop/catalog').'?branch_id='.$branch);
        [$status, $order] = $send($this->address(0, '/shop/checkout'), ['token' => $quote['token'], 'idempotency_key' => '00000000-0000-4000-8000-000000000014']);
        $this->assertSame(200, $status, json_encode($order, JSON_UNESCAPED_UNICODE));
        $this->assertSame([1, 0], [$this->in(0, 'web_storefront_orders')->count(), $this->in(1, 'web_storefront_orders')->count()]);
        $this->assertSame($before, $this->homeRows());

        // The menu link of a chat opens at its own restaurant only.
        $link = str_repeat('a', 40);
        $this->in(0, 'chat_menu_links')->insert(['token_hash' => hash('sha256', $link), 'channel' => 'whatsapp', 'conversation_id' => 1, 'actor_id' => 1,
            'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now()]);
        $page = $guest->get($this->address(0, '/m/'.$link));
        $this->assertSame(200, $page->getStatusCode());
        $this->assertStringContainsString('منيو مطعم الشرقاوي', (string) $page->getBody());
        $this->assertStringContainsString($this->address(0, '/m/'.$link.'/menu'), str_replace('\\/', '/', (string) $page->getBody()));
        $this->assertSame(200, $guest->get($this->address(0, '/m/'.$link.'/menu').'?branch='.$branch)->getStatusCode());
        foreach (['/m/'.$link, $this->address(1, '/m/'.$link)] as $elsewhere) $this->assertSame(404, $guest->get($elsewhere)->getStatusCode(), $elsewhere);
        $this->in(0, 'chat_menu_links')->delete();
    }

    /** Meta sends each restaurant's messages to that restaurant's own address, signed with its own secret. */
    public function test_a_message_reaches_only_the_restaurant_it_was_sent_to(): void
    {
        $secret = str_repeat('ab', 16); $asked = [];
        HostedRestaurant::within(self::$code[0], function () use ($secret, &$asked) {
            config(['app.url' => 'https://main.example.com']);
            \Illuminate\Support\Facades\Http::fake(function ($request) use (&$asked) {
                if ($request->method() === 'POST') { $asked[] = $request->data(); return \Illuminate\Support\Facades\Http::response(['success' => true]); }
                if (str_contains($request->url(), 'debug_token')) return \Illuminate\Support\Facades\Http::response(['data' => ['is_valid' => true, 'app_id' => '700700700',
                    'expires_at' => 0, 'scopes' => ['whatsapp_business_management', 'whatsapp_business_messaging']]]);
                return \Illuminate\Support\Facades\Http::response(['data' => [['id' => '222000222', 'display_phone_number' => '+20 100 000 0001', 'verified_name' => 'Sharkawy', 'status' => 'CONNECTED']]]);
            });
            $channels = app(\App\Services\Clients\ClientChannels::class);
            $channels->connect('700700700', $secret, 'test-permanent-token-of-the-restaurant', '111000111');
            $channels->activate('111000111:222000222', []);
        });
        $this->assertSame('https://main.example.com'.$this->address(0, '/api/whatsapp/webhook'), $asked[0]['callback_url']);
        $guest = $this->browser(new CookieJar());
        $challenge = '?hub.mode=subscribe&hub.verify_token='.$asked[0]['verify_token'].'&hub.challenge=12345';
        $this->assertSame('12345', (string) $guest->get($this->address(0, '/api/whatsapp/webhook').$challenge)->getBody());
        foreach (['/api/whatsapp/webhook', $this->address(1, '/api/whatsapp/webhook')] as $elsewhere)
            $this->assertGreaterThanOrEqual(400, $guest->get($elsewhere.$challenge)->getStatusCode());

        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '111000111', 'changes' => [['field' => 'messages', 'value' => [
            'messaging_product' => 'whatsapp', 'metadata' => ['display_phone_number' => '201000000001', 'phone_number_id' => '222000222'],
            'contacts' => [['profile' => ['name' => 'عميل'], 'wa_id' => '201111111111']],
            'messages' => [['from' => '201111111111', 'id' => 'wamid.dGVzdA==', 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => 'عايز أطلب كفتة']]]]]]]]]);
        $post = fn (string $path, string $key) => $guest->post($path, ['body' => $body, 'headers' => ['Content-Type' => 'application/json',
            'X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', $body, $key)]])->getStatusCode();
        $before = $this->homeRows();
        $this->assertSame(403, $post($this->address(0, '/api/whatsapp/webhook'), str_repeat('cd', 16)));
        $this->assertSame(200, $post($this->address(0, '/api/whatsapp/webhook'), $secret));
        foreach (['/api/whatsapp/webhook', $this->address(1, '/api/whatsapp/webhook')] as $elsewhere) $this->assertGreaterThanOrEqual(400, $post($elsewhere, $secret));
        $this->assertSame([1, 0], [$this->in(0, 'whatsapp_webhook_events')->count(), $this->in(1, 'whatsapp_webhook_events')->count()]);
        $this->assertSame($before, $this->homeRows());
        // Its every-minute work puts the message in the restaurant's own inbox.
        $work = new \Symfony\Component\Process\Process([PHP_BINARY, 'artisan', 'whatsapp:consume-inbox'], base_path(), [HostedRestaurant::ENVIRONMENT => self::$code[0]]);
        $this->assertSame(0, $work->run(), $work->getOutput().$work->getErrorOutput());
        $chat = $this->in(0, 'whatsapp_inbox_conversations')->value('id');
        $this->assertNotNull($chat);
        $this->assertStringContainsString('عايز أطلب كفتة', json_encode(json_decode((string) $this->page('a', '/admin/whatsapp/conversations/'.$chat.'/messages')->getBody(), true), JSON_UNESCAPED_UNICODE));
        // Stopped: the message is still kept for the day it is resumed, and the website closes.
        $client = DB::table('erp_clients')->where('code', self::$code[0])->value('id');
        $this->submit('main', "/admin/erp-clients/$client/suspend", [], '/admin/erp-clients');
        $this->assertSame(402, $guest->get($this->address(0))->getStatusCode());
        $this->assertSame(200, $post($this->address(0, '/api/whatsapp/webhook'), $secret));
        $this->submit('main', "/admin/erp-clients/$client/resume", [], '/admin/erp-clients');
        $this->assertSame(200, $guest->get($this->address(0))->getStatusCode());
        // The visitor's address changes nothing for the restaurant's own owner.
        $this->assertSame(200, $this->page('a', '/admin/channels')->getStatusCode());
    }

    /** The workflow publishes a small installer where the server keeps the real one. */
    public function test_the_desktop_program_is_downloaded_from_the_restaurants_dashboard(): void
    {
        $page = (string) $this->page('a', '/admin/desktop-dashboard')->getBody();
        if (!is_dir(storage_path('pages'))) mkdir(storage_path('pages'), 0755, true);
        file_put_contents(storage_path('pages/desktop-page.html'), $page);
        $this->assertStringContainsString('تحميل التطبيق', $page);
        $this->assertStringNotContainsString(self::MARK, $page);
        $this->assertDoesNotMatchRegularExpression('/فسخانستا/u', preg_replace('~<(script|style)\b.*?</\1>~is', '', $page));
        $this->assertStringContainsString('/admin/desktop-dashboard"', (string) $this->page('a', '/admin/dashboard')->getBody());
        $this->assertSame(1, preg_match('~/admin/desktop-dashboard/published/([a-f0-9]{64})"~', $page, $found));
        $file = $this->page('a', '/admin/desktop-dashboard/published/'.$found[1]);
        $this->assertSame([200, $found[1]], [$file->getStatusCode(), hash('sha256', (string) $file->getBody())]);
        $this->assertStringContainsString('GO-ERP-1.2.3-Setup.exe', $file->getHeaderLine('Content-Disposition'));
        // Nobody downloads it without signing in, and the older program's own services stay closed there.
        $this->assertStringNotContainsString('INSTALLER', (string) $this->browser(new CookieJar())->get('/admin/desktop-dashboard/published/'.$found[1])->getBody());
        $this->assertSame(404, $this->page('a', '/admin/desktop-dashboard/release/status')->getStatusCode());
        $inside = HostedRestaurant::within(self::$code[0], fn () => config('desktop_dashboard'));
        $this->assertSame([false, false, true], [$inside['enabled'], $inside['workspace_enabled'], $inside['downloads']]);
        $this->assertFalse(config('desktop_dashboard.downloads'));
    }

    public function test_the_desktop_program_is_set_up_with_the_restaurants_account(): void
    {
        $send = fn (string $path, array $body, array $headers = []) => $this->browser(new CookieJar())->post('/api/desktop-sync/v1/'.$path, ['json' => $body, 'headers' => ['Accept' => 'application/json'] + $headers]);
        $answer = $send('enroll', ['login' => '01000000001', 'password' => 'branch-test-1', 'device_name' => 'كاشير']);
        $this->assertSame(200, $answer->getStatusCode(), (string) $answer->getBody());
        $device = json_decode((string) $answer->getBody(), true);
        $this->assertStringStartsWith(self::$code[0].'.', $device['token']);
        $this->assertSame([1, 0], [$this->in(0, 'desktop_sync_devices')->count(), DB::table('desktop_sync_devices')->count()]);
        $headers = fn (string $token) => ['X-GO-ERP-Device' => $device['device']['id'], 'Authorization' => 'Bearer '.$token];
        $sync = $send('sync', ['want_users' => true, 'want_catalogs' => true], $headers($device['token']));
        $this->assertSame(200, $sync->getStatusCode(), (string) $sync->getBody());
        $body = json_decode((string) $sync->getBody(), true);
        $this->assertNotEmpty($body['users']);
        $this->assertStringContainsString('فرع الدقي', json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString(self::MARK, json_encode($body));
        // What it prints on receipts without the internet: the restaurant's name, and its logo once the main owner adds one.
        $restaurant = fn (string $token, string $id) => json_decode((string) $send('sync', [], ['X-GO-ERP-Device' => $id, 'Authorization' => 'Bearer '.$token])->getBody(), true)['restaurant'];
        $this->assertSame(['name' => 'مطعم الشرقاوي', 'logo' => '/dashboard/branding/go-erp-icon.png'], $body['restaurant']);
        $client = DB::table('erp_clients')->where('code', self::$code[0])->value('id');
        $picture = tempnam(sys_get_temp_dir(), 'logo').'.png';
        $drawn = imagecreatetruecolor(900, 300);
        imagefilledrectangle($drawn, 100, 100, 800, 200, imagecolorallocate($drawn, 220, 40, 30));
        imagepng($drawn, $picture);
        $main = $this->browser($this->jar('main'));
        $upload = function (string $file) use ($main, $client) {
            return (string) $main->post("/admin/erp-clients/$client/logo", ['multipart' => [['name' => '_token', 'contents' => $this->token($main, '/admin/erp-clients')],
                ['name' => 'logo', 'contents' => fopen($file, 'r'), 'filename' => 'logo.png']], 'headers' => ['Referer' => getenv('HOSTED_TEST_URL').'/admin/erp-clients']])->getBody();
        };
        $this->assertStringContainsString('اللوجو اتحفظ', $upload($picture));
        $logo = $restaurant($device['token'], $device['device']['id'])['logo'];
        $this->assertMatchesRegularExpression('~\A/storage/restaurants/'.self::$code[0].'/branding/logo-[a-f0-9]{16}\.png\z~', $logo);
        $served = $this->browser(new CookieJar())->get($logo);
        $this->assertSame([200, 480, 480], [$served->getStatusCode(), ...array_slice(getimagesizefromstring((string) $served->getBody()), 0, 2)]);
        $this->assertLessThan(200 * 1024, strlen((string) $served->getBody()));
        $receipt = HostedRestaurant::within(self::$code[0], function () {
            app()->setLocale('ar');
            $html = view('admin.printing.receipt', ['receipt' => ['number' => 'A1', 'created_at' => '2026-12-29T10:00:00Z', 'branch' => ['value' => 'f:364', 'name' => 'فرع الدقي'],
                'subtotal' => '1.00', 'discount' => '0.00', 'tax' => '0.00', 'service' => '0.00', 'total' => '1.00', 'cash_received' => '1.00', 'change' => '0.00']])->render();
            return [$html, \App\Support\ReceiptBranding::inlineLogos($html)];
        });
        $this->assertStringContainsString($logo, $receipt[0]);
        $this->assertStringContainsString('<p class="ft-branch">مطعم الشرقاوي</p>', $receipt[0]);
        $this->assertStringContainsString('src="data:image/png;base64,', $receipt[1]);
        // Not a picture: refused, and the logo stays.
        file_put_contents($picture, 'not a picture');
        $this->assertStringContainsString('اختار صورة اللوجو', $upload($picture));
        $this->assertSame($logo, $restaurant($device['token'], $device['device']['id'])['logo']);
        // A new name keeps the logo; without it the GO one is back.
        app(HostedRestaurants::class)->refresh(DB::table('erp_clients')->where('id', $client)->first());
        $this->assertSame($logo, $restaurant($device['token'], $device['device']['id'])['logo']);
        $this->submit('main', "/admin/erp-clients/$client/logo", ['remove' => 1], '/admin/erp-clients');
        $this->assertSame('/dashboard/branding/go-erp-icon.png', $restaurant($device['token'], $device['device']['id'])['logo']);
        $this->assertSame(404, $this->browser(new CookieJar())->get($logo)->getStatusCode());
        // A new owner has no branch yet: the program says what to do first.
        $early = $send('enroll', ['login' => 'bahr@owner.test', 'password' => self::PASSWORD]);
        $this->assertSame(403, $early->getStatusCode());
        $this->assertStringContainsString('ضيف أول فرع', json_decode((string) $early->getBody(), true)['message']);
        $bare = explode('.', $device['token'])[1];
        foreach ([$bare, self::$code[1].'.'.$bare, 'nowhere.'.$bare] as $wrong) $this->assertSame(401, $send('sync', [], $headers($wrong))->getStatusCode());
        // The main site's own accounts are set up as before.
        $home = json_decode((string) $send('enroll', ['login' => 'main@home.test', 'password' => 'main-owner-pass', 'device_name' => 'x'])->getBody(), true);
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $home['token']);
        $this->assertNull($restaurant($home['token'], $home['device']['id']));
        $this->assertSame(401, $send('enroll', ['login' => '01000000001', 'password' => 'not-this-one'])->getStatusCode());
        $this->assertSame(200, $send('release', [], $headers($device['token']))->getStatusCode());
    }

    public function test_the_main_owner_stops_resumes_renames_and_gives_a_new_password(): void
    {
        $id = (int) DB::table('erp_clients')->where('code', self::$code[1])->value('id');
        $jar = $this->signIn(new CookieJar(), ...self::ACCOUNTS['b']);
        $browser = $this->browser($jar);
        $this->submit('main', "/admin/erp-clients/$id/suspend", [], '/admin/erp-clients');
        $stopped = $browser->get('/admin/dashboard');
        $this->assertSame(402, $stopped->getStatusCode());
        $this->assertStringContainsString('الاشتراك متوقف', (string) $stopped->getBody());
        // The browser is free again: the shared sign-in page opens, and the other restaurant works.
        $this->assertStringContainsString('data-dashboard-login', (string) $browser->get('/admin/login')->getBody());
        $this->assertSame(200, $this->page('a', '/admin/setup')->getStatusCode());
        $this->submit('main', "/admin/erp-clients/$id/resume", [], '/admin/erp-clients');
        $this->signIn($jar, ...self::ACCOUNTS['b']);
        $this->assertSame(200, $browser->get('/admin/setup')->getStatusCode());

        $details = array_diff_key($this->form('مطعم البحر الجديد', ''), ['owner_email' => 1, 'password' => 1]);
        $this->submit('main', "/admin/erp-clients/$id/update", $details, '/admin/erp-clients');
        $this->assertStringContainsString('مطعم البحر الجديد', (string) $browser->get('/admin/setup')->getBody());

        $this->submit('main', "/admin/erp-clients/$id/password", ['password' => 'another-pass-1'], '/admin/erp-clients');
        $this->signIn(new CookieJar(), 'bahr@owner.test', self::PASSWORD, $old);
        $this->assertStringContainsString('data-dashboard-login', $old);
        $this->signIn(new CookieJar(), 'bahr@owner.test', 'another-pass-1', $new);
        $this->assertStringContainsString('جهّز مطعمك', $new);
        // An email that already signs somebody in is refused, and nothing is made.
        $databases = count(DB::select("SHOW DATABASES LIKE 'goerp\\_%'"));
        foreach (['main@home.test', 'sharkawy@owner.test'] as $taken)
            $this->assertStringContainsString('بيدخل بيه حساب تاني', $this->submit('main', '/admin/erp-clients/open', $this->form('تالت', $taken), '/admin/erp-clients'));
        $this->assertCount($databases, DB::select("SHOW DATABASES LIKE 'goerp\\_%'"));
        $this->assertSame(2, DB::table('erp_clients')->count());
    }

    /** Two domains beside the main address: whatever opens there is that restaurant's, and nothing of the main site. */
    public function test_a_restaurant_works_from_its_own_domain(): void
    {
        $id = DB::table('erp_clients')->where('code', self::$code[0])->value('id');
        $save = fn (string $domain, ?int $to = null) => $this->submit('main', '/admin/erp-clients/'.($to ?? $id).'/domain', ['site_domain' => $domain], '/admin/erp-clients');
        foreach (['sharkawy', 'faskhansta.com', 'x.fasakhaninja.com', '10.0.0.1'] as $wrong) $save($wrong);
        $this->assertNull(DB::table('erp_clients')->where('id', $id)->value('site_domain'));
        $this->assertStringContainsString('الدومين اتسجل', $save('https://www.Sharkawy-test.com/'));
        $this->assertStringContainsString('متسجل لمطعم تاني', $save('sharkawy-test.com', (int) DB::table('erp_clients')->where('code', self::$code[1])->value('id')));
        $folder = storage_path('restaurants/_domains');
        $this->assertStringStartsWith(self::$code[0].' ', file_get_contents($folder.'/sharkawy-test.com'));

        $port = parse_url(getenv('HOSTED_TEST_URL'), PHP_URL_PORT);
        $base = 'http://sharkawy-test.com:'.$port;
        $open = fn (CookieJar $jar) => new Browser(['base_uri' => $base, 'cookies' => $jar, 'http_errors' => false, 'timeout' => 170,
            'curl' => [CURLOPT_RESOLVE => ['sharkawy-test.com:'.$port.':127.0.0.1']]]);
        $page = (string) $open(new CookieJar())->get('/')->getBody();
        $this->assertStringContainsString('مطعم الشرقاوي', $page);
        $this->assertStringNotContainsString(self::MARK, $page);
        $this->assertStringContainsString($base.'/shop/quote', str_replace('\\/', '/', $page));
        $this->assertStringNotContainsString('/r/'.self::$code[0], $page);
        $this->assertStringNotContainsString(getenv('HOSTED_TEST_URL'), $page);
        foreach (['/products', '/r/'.self::$code[1], '/r/'.self::$code[0]] as $none) $this->assertSame(404, $open(new CookieJar())->get($none)->getStatusCode(), $none);

        // The owner signs in there, the other accounts do not, and the main owner's page is not there at all.
        $signIn = function (string $login, string $password) use ($open) {
            $browser = $open(new CookieJar());
            return [$browser, (string) $browser->post('/admin/signin', ['form_params' => ['_token' => $this->token($browser, '/admin/login'), 'email' => $login, 'password' => $password]])->getBody()];
        };
        [$owner, $inside] = $signIn('sharkawy@owner.test', self::PASSWORD);
        $this->assertStringContainsString('مطعم الشرقاوي', $inside);
        $this->assertStringNotContainsString('data-dashboard-login', $inside);
        $this->assertSame(200, $owner->get('/admin/setup')->getStatusCode());
        $this->assertSame(404, $owner->get('/admin/erp-clients')->getStatusCode());
        foreach ([['main@home.test', 'main-owner-pass'], ['bahr@owner.test', self::PASSWORD]] as [$login, $password])
            $this->assertStringContainsString('data-dashboard-login', $signIn($login, $password)[1]);

        // Only what the server's own job reports makes it the address customers are given; Meta keeps the main one.
        $this->assertStringContainsString($this->address(0).'"', (string) $this->page('a', '/admin/site')->getBody());
        $this->artisan('restaurants:domain', ['domain' => 'sharkawy-test.com', 'state' => 'dns'])->assertExitCode(0);
        $this->assertStringContainsString('لسه مش موجّه', (string) $this->page('main', '/admin/erp-clients')->getBody());
        $this->artisan('restaurants:domain', ['domain' => 'sharkawy-test.com', 'state' => 'ready'])->assertExitCode(0);
        $this->artisan('restaurants:domain', ['domain' => 'nobody.com', 'state' => 'ready'])->assertExitCode(1);
        $this->assertStringContainsString($base.'"', (string) $this->page('a', '/admin/site')->getBody());
        HostedRestaurant::within(self::$code[0], function () {
            HostedRestaurant::useDomain(app(), 'sharkawy-test.com');
            $this->assertStringEndsWith('/r/'.self::$code[0].'/api/whatsapp/webhook', HostedRestaurant::channelAddress('/api/whatsapp/webhook'));
            $this->assertStringStartsWith(getenv('HOSTED_TEST_URL'), HostedRestaurant::channelAddress('/'));
        });

        // The main address is as it was, and without the domain the restaurant is still there.
        $this->assertStringContainsString('ملاك ERP', (string) $this->page('main', '/admin/erp-clients')->getBody());
        $this->assertStringContainsString('الدومين اتشال', $save(''));
        $this->assertFileDoesNotExist($folder.'/sharkawy-test.com');
        $this->assertStringNotContainsString('مطعم الشرقاوي', (string) $open(new CookieJar())->get('/')->getBody());
        $this->assertSame(200, $this->browser(new CookieJar())->get($this->address(0))->getStatusCode());
    }

    public function test_signing_out_returns_to_the_page_that_serves_everyone(): void
    {
        $jar = $this->signIn(new CookieJar(), 'sharkawy@owner.test', self::PASSWORD, $page, ['remember' => 1]);
        $browser = $this->browser($jar);
        $this->assertNotNull($jar->getCookieByName(HostedRestaurant::COOKIE)->getExpires());
        // Already signed in: the sign-in page leads straight back inside.
        $this->assertStringContainsString('جهّز مطعمك', (string) $browser->get('/admin/login')->getBody() ?: '');
        $this->assertStringContainsString('data-dashboard-login', (string) $browser->get('/admin/adminLogout')->getBody());
        $this->assertTrue($jar->getCookieByName(HostedRestaurant::COOKIE)->isExpired());
        $this->signIn($jar, 'main@home.test', 'main-owner-pass');
        $this->assertStringContainsString('ملاك ERP', (string) $browser->get('/admin/erp-clients')->getBody());
        // One that was never finished starts again from nothing; a finished one is never touched.
        $code = self::$code[0];
        $row = DB::table('erp_clients')->where('code', $code)->first();
        try { app(HostedRestaurants::class)->prepare($row, 'whatever-1'); $this->fail(); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) { $this->assertSame(409, $error->getStatusCode()); }
        DB::statement('CREATE DATABASE goerp_half'); DB::statement('CREATE TABLE goerp_half.left_over (id INT)');
        $id = DB::table('erp_clients')->insertGetId(['code' => 'half', 'name' => 'نص', 'domain' => 'half.hosted', 'secret' => encrypt('x'), 'paid_until' => '2099-01-01',
            'hosted' => true, 'owner_name' => 'أونر', 'owner_email' => 'half@owner.test']);
        // Someone else's database with that name is never dropped.
        $this->assertFalse(app(\App\Services\Clients\ClientRegistry::class)->prepare($id, self::PASSWORD));
        $this->assertNotEmpty(DB::select("SHOW TABLES FROM goerp_half LIKE 'left_over'"));
        DB::table('erp_clients')->where('id', $id)->update(['hosted_started' => true]);
        $this->assertTrue(app(\App\Services\Clients\ClientRegistry::class)->prepare($id, self::PASSWORD));
        $this->assertSame([], DB::select("SHOW TABLES FROM goerp_half LIKE 'left_over'"));
        $this->signIn(new CookieJar(), 'half@owner.test', self::PASSWORD, $half);
        $this->assertStringContainsString('جهّز مطعمك', $half);
    }

    public function test_an_owner_added_with_a_mobile_alone_signs_in_with_it(): void
    {
        $clients = DB::table('erp_clients')->count();
        $open = fn (array $more) => $this->submit('main', '/admin/erp-clients/open', $more + $this->form('مطعم الموبايل', ''), '/admin/erp-clients');
        // Neither, a number with a digit too many, and a branch's number of the main site: refused, and nothing is made.
        DB::table('users')->insert(['name' => 'Taken', 'mobile' => '1011111111', 'account_type' => 'vendor', 'status' => 'accepted', 'password' => 'x', 'app_scope' => 'fasakhansta']);
        $this->assertStringContainsString('اكتب إيميل الأونر أو موبايله', $open([]));
        $this->assertStringContainsString('رقم الموبايل مش صحيح', $open(['owner_phone' => '010500998899']));
        $this->assertStringContainsString('بيدخل بيه حساب تاني', $open(['owner_phone' => '+20 101 111 1111']));
        $this->assertSame($clients, DB::table('erp_clients')->count());

        $this->assertStringContainsString('المطعم جاهز', $open(['owner_phone' => '٠١٠٥٠٠٩٩٨٨٩']));
        $row = DB::table('erp_clients')->orderByDesc('id')->first();
        $this->assertSame(['01050099889', null], [$row->owner_phone, $row->owner_email]);
        $this->assertStringContainsString('بيدخل بيه حساب تاني', $open(['owner_phone' => '01050099889']));
        foreach (['01050099889', '+201050099889'] as $login) {
            $this->signIn(new CookieJar(), $login, self::PASSWORD, $page);
            $this->assertStringContainsString('جهّز مطعمك', $page);
        }
        // Before the first branch: the same home and menu as a working restaurant, and a working page leads to adding a branch.
        $owner = $this->browser($this->signIn(new CookieJar(), '01050099889', self::PASSWORD, $home));
        $working = (string) $this->browser($this->signIn(new CookieJar(), 'sharkawy@owner.test', self::PASSWORD))->get('/admin/dashboard')->getBody();
        $menu = function (string $page) {
            preg_match('~<aside id="dashboard-sidebar".*?</aside>~s', $page, $found);
            preg_match_all('~href="([^"#]+)"~', $found[0] ?? '', $links);
            return array_values(array_unique($links[1]));
        };
        $this->assertGreaterThan(25, count($menu($home)));
        $this->assertSame($menu($working), $menu($home));
        foreach ([[$home, true], [$working, false]] as [$page, $first]) {
            $this->assertStringContainsString('id="go-hud"', $page);
            $this->assertSame($first, str_contains($page, 'data-setup-first'));
            $this->assertStringNotContainsString('go-store-1-20261127.svg', $page);
        }
        foreach (['takeaway', 'branch-stock', 'branch-shifts', 'branch-orders', 'employees', 'customers', 'print-settings'] as $page) {
            $answer = $owner->get('/admin/'.$page);
            $this->assertSame(200, $answer->getStatusCode(), $page);
            $this->assertStringNotContainsString(self::MARK, (string) $answer->getBody());
        }
        $this->assertStringContainsString('الصفحة دي محتاجة فرع', (string) $owner->get('/admin/takeaway')->getBody());
        // Correcting the number on the page changes what he signs in with; leaving him with nothing is refused.
        $update = fn (string $phone) => $this->submit('main', "/admin/erp-clients/{$row->id}/update",
            ['owner_phone' => $phone] + array_diff_key($this->form('مطعم الموبايل', ''), ['owner_email' => 1, 'password' => 1]), '/admin/erp-clients');
        $this->assertStringContainsString('مينفعش يتساب فاضي', $update(''));
        $update('01050099880');
        $this->signIn(new CookieJar(), '01050099889', self::PASSWORD, $old);
        $this->assertStringContainsString('data-dashboard-login', $old);
        $this->signIn(new CookieJar(), '01050099880', self::PASSWORD, $new);
        $this->assertStringContainsString('جهّز مطعمك', $new);
    }
}
