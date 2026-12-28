<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Dashboard\MetaAiControl;
use App\Services\Dashboard\TakeawayAccess;
use App\Services\Dashboard\WhatsAppAcceptedReplyEvidence;
use App\Services\Dashboard\WhatsAppInboxAccess;
use App\Services\Dashboard\WhatsAppInboxConsumer;
use App\Services\Dashboard\WhatsAppOrderWorkflow;
use App\Services\Dashboard\WhatsAppReplyService;
use App\Support\WhatsAppNumber;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Chats an employee answered from the dashboard stay readable for the order analysis. */
class WhatsAppAnsweredChatsTest extends TestCase
{
    private const USER = 'EG.1234567890123456';
    private const PHONE = '201111111111';
    private int $start;
    private int $sent = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32)), 'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array']);
        $this->app->forgetInstance('encrypter'); Crypt::clearResolvedInstance('encrypter');
        DB::purge('sqlite');
        foreach (['2026_10_09_200000_create_whatsapp_webhook_events_table', '2026_10_10_000001_create_whatsapp_inbox_tables',
            '2026_10_10_000002_create_whatsapp_order_drafts', '2026_10_10_000003_create_whatsapp_reply_requests',
            '2026_10_12_000005_create_whatsapp_inbox_hidden_messages'] as $name) {
            $migration = require_once database_path('migrations/'.$name.'.php');
            if (!is_object($migration)) {
                $class = \Illuminate\Support\Str::studly(implode('_', array_slice(explode('_', $name), 4)));
                $class = str_replace('Whatsapp', 'WhatsApp', $class);
                $migration = new $class();
            }
            $migration->up();
        }
        $this->start = Carbon::parse('2026-12-27 10:00:00', 'UTC')->getTimestamp();
        $this->clock(0);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow(); CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function clock(int $seconds): void
    {
        Carbon::setTestNow(Carbon::createFromTimestampUTC($this->start + $seconds));
        CarbonImmutable::setTestNow(CarbonImmutable::createFromTimestampUTC($this->start + $seconds));
    }

    /** One message from the customer, as WhatsApp delivers it. */
    private function receive(string $id, int $seconds, array $body, bool $phone = false): array
    {
        $message = ['id' => 'wamid.'.$id, 'timestamp' => (string) ($this->start + $seconds), 'from_user_id' => self::USER] + $body;
        if ($phone) $message['from'] = self::PHONE;
        $json = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => WhatsAppNumber::waba(), 'changes' => [['field' => 'messages',
            'value' => ['messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => WhatsAppNumber::phone(), 'display_phone_number' => '201285545554'],
                'messages' => [$message]]]]]]], JSON_THROW_ON_ERROR);
        DB::table('whatsapp_webhook_events')->insert(['payload_hash' => hash('sha256', $json), 'payload' => Crypt::encryptString($json), 'received_at' => now('UTC')]);
        return (new WhatsAppInboxConsumer())->consume(100);
    }

    private function text(string $text): array { return ['type' => 'text', 'text' => ['body' => $text]]; }

    private function unavailable(): array
    {
        return ['type' => 'unsupported', 'errors' => [['code' => 131060, 'title' => 'This message is currently unavailable.']],
            'unsupported' => ['type' => 'unknown', 'raw_type' => 'unknown']];
    }

    private function thread(): object { return DB::table('whatsapp_inbox_conversations')->first(); }

    /** The employee's reply from the dashboard, with Meta's acceptance played by the test. */
    private function reply(string $text): void
    {
        $n = ++$this->sent;
        $transport = function ($endpoint, $payload) use ($n) {
            $hidden = isset($payload['recipient']); $to = $payload['recipient'] ?? $payload['to'];
            return ['status' => 200, 'body' => json_encode(['messaging_product' => 'whatsapp',
                'contacts' => [$hidden ? ['input' => $to, 'user_id' => $to] : ['input' => $to, 'wa_id' => $to]], 'messages' => [['id' => 'wamid.reply'.$n]]])];
        };
        $service = new WhatsAppReplyService($transport, fn ($actor) => $actor, fn () => CarbonImmutable::now('UTC'), ['enabled' => true, 'access_token' => 'fixture-only-token-no-external-use']);
        $result = $service->send((object) ['id' => 1], (int) $this->thread()->id, ['client_request_id' => sprintf('ab001122-3344-4556-8778-%012d', $n),
            'expected_inbound_id' => (int) DB::table('whatsapp_inbox_messages')->where('direction', 'inbound')->orderByDesc('sent_at')->value('id'), 'text' => $text]);
        $this->assertSame('ACCEPTED', $result['state'], json_encode($result));
        (new WhatsAppAcceptedReplyEvidence())->projectPending();
        $this->assertSame(1, DB::table('whatsapp_inbox_messages')->where('source', 'dashboard_api')->where('message_key', hash('sha256', 'whatsapp-message-v1:'.WhatsAppNumber::waba().':'.WhatsAppNumber::phone().':wamid.reply'.$n))->count());
    }

    private function transcript(): array
    {
        $workflow = app(WhatsAppOrderWorkflow::class);
        $method = new \ReflectionMethod(WhatsAppOrderWorkflow::class, 'snapshot'); $method->setAccessible(true);
        return array_column($method->invoke($workflow, (int) $this->thread()->id, 0, (int) DB::table('whatsapp_inbox_messages')->max('id'))['transcript'], 'text');
    }

    public function test_a_hidden_number_that_becomes_known_does_not_break_older_replies(): void
    {
        $this->receive('one', 0, $this->text('عاوز اطلب'));
        $this->clock(60); $this->reply('اهلا بحضرتك');
        $this->assertSame(['عاوز اطلب', 'اهلا بحضرتك'], $this->transcript());

        $this->clock(120); $this->receive('two', 120, $this->text('كيلو فسيخ'), true);
        $this->assertSame(self::PHONE, json_decode(Crypt::decryptString($this->thread()->customer), true)['phone']);
        $this->assertSame(['عاوز اطلب', 'اهلا بحضرتك', 'كيلو فسيخ'], $this->transcript());
    }

    public function test_a_reply_to_another_customer_is_still_refused(): void
    {
        $this->receive('one', 0, $this->text('عاوز اطلب'));
        $this->clock(60); $this->reply('اهلا بحضرتك');
        $this->someoneElse();
        $this->expectExceptionMessage('INVALID_ACCEPTED_REPLY');
        $this->transcript();
    }

    public function test_an_answer_sent_before_the_real_text_arrived_stays_valid(): void
    {
        $this->receive('one', 0, $this->unavailable());
        $this->clock(30); $this->reply('ممكن تبعت الرسالة تاني');
        $this->clock(700); $metrics = $this->receive('one', 690, $this->text('كيلو فسيخ'));
        $this->assertSame(1, $metrics['messages_hydrated']);
        $this->assertEqualsCanonicalizing(['كيلو فسيخ', 'ممكن تبعت الرسالة تاني'], $this->transcript());
    }

    public function test_the_real_text_is_shown_when_it_arrives_hours_later(): void
    {
        $this->receive('one', 0, $this->unavailable());
        $this->clock(43400); $this->assertSame(1, $this->receive('one', 43368, $this->text('كيلو فسيخ'))['messages_hydrated']);
        $this->assertSame(['كيلو فسيخ'], $this->transcript());
    }

    public function test_a_chat_that_cannot_be_read_waits_until_a_new_message(): void
    {
        $this->receive('one', 0, $this->text('عاوز اطلب'));
        $this->clock(60); $this->reply('اهلا بحضرتك');
        $right = $this->thread()->customer; $this->someoneElse();
        $workflow = $this->automatic();

        $this->clock(120); $this->assertSame([1, 1], $this->scan($workflow));
        $this->clock(130); $this->assertSame([0, 0], $this->scan($workflow));
        $this->clock(1800); $this->assertSame([0, 0], $this->scan($workflow));

        DB::table('whatsapp_inbox_conversations')->update(['customer' => $right]);
        $this->assertSame(1, $this->receive('two', 1800, $this->text('كيلو فسيخ'))['messages_inserted']);
        $this->someoneElse();
        $this->clock(1830); $this->assertSame([1, 1], $this->scan($workflow));
        $this->clock(1840); $this->assertSame([0, 0], $this->scan($workflow));

        // The employee's button does not wait for the automatic back-off.
        DB::table('whatsapp_inbox_conversations')->update(['customer' => $right]);
        $method = new \ReflectionMethod(WhatsAppOrderWorkflow::class, 'analyzeInternal'); $method->setAccessible(true);
        try { $method->invoke($workflow, (int) $this->thread()->id, (object) ['id' => 1], false, false); $said = ''; } catch (\Throwable $error) { $said = $error->getMessage(); }
        $this->assertNotContains($said, ['ANALYSIS_BACKOFF', 'INVALID_ACCEPTED_REPLY']);
        $this->assertGreaterThan(0, (int) DB::table('whatsapp_order_scans')->value('claimed_ceiling'), $said);
    }

    private function scan(WhatsAppOrderWorkflow $workflow): array
    {
        $metrics = $workflow->process();
        $this->assertSame([0, 0], [$metrics['disabled'], $metrics['capture_pending']], json_encode($metrics));
        return [$metrics['threads_seen'], $metrics['errors']];
    }

    private function someoneElse(): void
    {
        $customer = json_decode(Crypt::decryptString($this->thread()->customer), true); $customer['user_id'] = 'EG.999';
        DB::table('whatsapp_inbox_conversations')->update(['customer' => Crypt::encryptString(json_encode($customer))]);
    }

    private function automatic(): WhatsAppOrderWorkflow
    {
        $floor = ['message_floor' => 0, 'event_floor' => 0, 'started_at_utc' => '2026-12-01 00:00:00'];
        $gate = ['effective' => true, 'revision' => 1, 'actor_id' => 1, 'floor' => $floor, 'actor' => (object) ['id' => 1, 'account_type' => 'admin']];
        $this->mock(MetaAiControl::class, function ($mock) use ($gate) {
            foreach (['gate', 'processingGate', 'analysisGate'] as $name) $mock->shouldReceive($name)->andReturn($gate);
            $mock->shouldReceive('analysisOnly')->andReturn(true);
        });
        $this->mock(WhatsAppInboxAccess::class, function ($mock) {
            $mock->shouldReceive('available')->andReturn(true);
            $mock->shouldReceive('actor')->andReturn((new User())->forceFill(['id' => 1, 'account_type' => 'admin']));
        });
        $this->mock(TakeawayAccess::class, fn ($mock) => $mock->shouldReceive('permissions')->andReturn(['can_checkout' => true]));
        Schema::create('meta_ai_controls', fn ($table) => $table->id());
        return app(WhatsAppOrderWorkflow::class);
    }
}
