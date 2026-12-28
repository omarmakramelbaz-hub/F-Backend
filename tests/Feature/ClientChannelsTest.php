<?php

namespace Tests\Feature;

use App\Services\Clients\ChannelsFailure;
use App\Services\Clients\ClientChannels;
use App\Services\Dashboard\MetaInboxAccess;
use App\Support\WhatsAppNumber;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Another restaurant's own WhatsApp number and pages, with Meta's answers played by the test. */
class ClientChannelsTest extends TestCase
{
    private const TOKEN = 'test-permanent-token-of-the-restaurant';
    private string $directory;
    private array $about = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('d', 32)), 'app.url' => 'https://sharkawy.example.com', 'cache.default' => 'array', 'client.code' => 'sharkawy']);
        WhatsAppNumber::use('', '');
        $this->directory = sys_get_temp_dir().'/channels-'.bin2hex(random_bytes(6));
        $this->app->bind(ClientChannels::class, fn () => new ClientChannels($this->directory));
        $this->about = ['is_valid' => true, 'app_id' => '700700700', 'type' => 'SYSTEM_USER', 'expires_at' => 0,
            'scopes' => ['whatsapp_business_management', 'whatsapp_business_messaging', 'pages_messaging', 'pages_manage_metadata', 'instagram_basic', 'instagram_manage_messages'],
            'granular_scopes' => [['scope' => 'whatsapp_business_management', 'target_ids' => ['111000111']], ['scope' => 'whatsapp_business_messaging', 'target_ids' => ['111000111']]]];
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.'/*') ?: [] as $file) unlink($file);
        if (is_dir($this->directory)) rmdir($this->directory);
        WhatsAppNumber::use(WhatsAppNumber::HOME_WABA, WhatsAppNumber::HOME_PHONE);
        parent::tearDown();
    }

    private function meta(int $write = 200): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(function ($request) use ($write) {
            $path = substr(parse_url($request->url(), PHP_URL_PATH), strlen('/v25.0/'));
            if ($request->method() !== 'GET') return Http::response($write === 200 ? ['success' => true] : ['error' => ['message' => 'secret detail']], $write);
            if ($path === 'debug_token') return Http::response(['data' => $this->about]);
            if ($path === '111000111/phone_numbers') return Http::response(['data' => [
                ['id' => '222000222', 'display_phone_number' => '+20 100 000 0001', 'verified_name' => 'Sharkawy', 'status' => 'CONNECTED']]]);
            if ($path === 'me/accounts') return Http::response(['data' => [
                ['id' => '333000333', 'name' => 'مطعم الشرقاوي', 'access_token' => 'page-token-of-the-restaurant', 'instagram_business_account' => ['id' => '444000444', 'username' => 'sharkawy']],
                ['id' => '555000555', 'name' => 'Another page', 'access_token' => 'page-token-of-another-page']]]);
            return Http::response(['error' => []], 404);
        });
    }

    private function channels(): ClientChannels
    {
        return app(ClientChannels::class);
    }

    private function connect(): void
    {
        $this->meta();
        $this->channels()->connect('700700700', str_repeat('ab', 16), self::TOKEN);
    }

    private function refused(\Closure $work): string
    {
        try { $work(); } catch (ChannelsFailure $error) { return $error->getMessage(); }
        $this->fail('It should have been refused.');
    }

    public function test_the_owner_connects_the_restaurants_own_number_and_page(): void
    {
        $this->connect();
        $status = $this->channels()->status();
        $this->assertSame(['111000111:222000222'], array_column($status['phones'], 'key'));
        $this->assertSame(['333000333', '555000555'], array_column($status['pages'], 'id'));
        $this->assertFalse($this->channels()->connected());

        $this->channels()->activate('111000111:222000222', ['333000333']);
        $this->channels()->apply();
        $this->assertSame(['111000111', '222000222'], [WhatsAppNumber::waba(), WhatsAppNumber::phone()]);
        $this->assertSame(['111000111'], config('whatsapp.allowed_account_ids'));
        $this->assertTrue(config('whatsapp_replies.enabled'));
        $this->assertSame([['messenger', '333000333'], ['instagram', '444000444']],
            array_map(fn ($account) => [$account['channel'], $account['account_id']], MetaInboxAccess::accounts()));

        $asked = collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn ($request) => $request->method() === 'POST');
        $this->assertSame(['700700700/subscriptions', '111000111/subscribed_apps', '700700700/subscriptions', '700700700/subscriptions', '333000333/subscribed_apps'],
            $asked->map(fn ($request) => substr(parse_url($request->url(), PHP_URL_PATH), strlen('/v25.0/')))->values()->all());
        $first = $asked->first();
        $this->assertSame('https://sharkawy.example.com/api/whatsapp/webhook', $first['callback_url']);
        // Meta checks our address with the same word before it answers.
        $this->get('/api/whatsapp/webhook?hub.mode=subscribe&hub.verify_token='.$first['verify_token'].'&hub.challenge=12345')->assertOk()->assertSee('12345');
        $this->get('/api/whatsapp/webhook?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=12345')->assertForbidden();
    }

    public function test_nothing_secret_is_kept_in_the_open_or_shown(): void
    {
        $this->connect();
        $kept = file_get_contents($this->directory.'/channels');
        $shown = json_encode($this->channels()->status());
        foreach ([self::TOKEN, str_repeat('ab', 16), 'page-token-of-the-restaurant'] as $secret) {
            $this->assertStringNotContainsString($secret, $kept);
            $this->assertStringNotContainsString($secret, $shown);
        }
    }

    public function test_wrong_values_change_nothing(): void
    {
        $this->meta();
        $connect = fn () => $this->channels()->connect('700700700', str_repeat('ab', 16), self::TOKEN);
        $this->refused(fn () => $this->channels()->connect('700700700', 'short', self::TOKEN));
        $this->about['expires_at'] = time() + 3600;
        $this->assertStringContainsString('مؤقت', $this->refused($connect));
        $this->about = ['expires_at' => 0, 'app_id' => '999999999'] + $this->about;
        $this->refused($connect);
        $this->about = ['app_id' => '700700700', 'scopes' => ['email']] + $this->about;
        $this->refused($connect);
        $this->assertFalse($this->channels()->status()['saved']);
    }

    public function test_a_refusal_at_meta_switches_nothing_on_and_says_nothing_private(): void
    {
        $this->connect();
        $this->refused(fn () => $this->channels()->activate('999:999', []));
        $this->refused(fn () => $this->channels()->activate(null, []));
        $this->meta(400);
        $this->assertStringNotContainsString('secret detail', $this->refused(fn () => $this->channels()->activate('111000111:222000222', [])));
        $this->assertFalse($this->channels()->connected());
        config(['app.url' => 'http://sharkawy.example.com']);
        $this->assertStringContainsString('https', $this->refused(fn () => $this->channels()->activate('111000111:222000222', [])));
    }

    public function test_a_new_token_keeps_the_choice_and_disconnecting_forgets_it(): void
    {
        $this->connect();
        $this->channels()->activate('111000111:222000222', ['333000333']);
        $this->connect();
        $this->assertSame('111000111:222000222', $this->channels()->status()['phone']);
        $this->assertSame(['333000333'], $this->channels()->status()['chosen']);
        $this->channels()->disconnect();
        $this->assertFalse($this->channels()->status()['saved']);
        $this->assertCount(2, collect(Http::recorded())->filter(fn ($pair) => $pair[0]->method() === 'DELETE'));
    }

    public function test_fasakhansta_keeps_its_own_number_whatever_is_beside_it(): void
    {
        $this->connect();
        $this->channels()->activate('111000111:222000222', []);
        config(['client.code' => 'fasakhansta']);
        \App\Support\Client::configure();
        $this->channels()->apply();
        $this->assertSame(['468336579702269', '515388018324075'], [WhatsAppNumber::waba(), WhatsAppNumber::phone()]);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        $this->channels()->disconnect();
    }
}
