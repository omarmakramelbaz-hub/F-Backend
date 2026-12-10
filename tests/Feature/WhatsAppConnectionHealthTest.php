<?php

namespace Tests\Feature;

use App\Mail\WhatsAppConnectionAlert;
use App\Services\Dashboard\WhatsAppConnectionHealth;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WhatsAppConnectionHealthTest extends TestCase
{
    private CarbonImmutable $now;
    private array $graph = ['code' => 200, 'body' => ['status' => 'CONNECTED']];
    private int $graphCalls = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array', 'mail.default' => 'array', 'whatsapp_replies.access_token' => 'test-token',
            'desktop_dashboard.local' => false]);
        DB::purge('sqlite'); Schema::clearResolvedInstance('db.schema');
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('account_type'); $t->string('status'); $t->string('email')->nullable();
            $t->unsignedBigInteger('owner_resturant_id')->nullable();
        });
        Schema::create('whatsapp_webhook_events', function (Blueprint $t) {
            $t->id(); $t->string('payload_hash', 64); $t->longText('payload'); $t->timestamp('received_at'); $t->timestamp('processed_at')->nullable();
        });
        DB::table('users')->insert(['id' => 1, 'account_type' => 'admin', 'status' => 'accepted', 'email' => 'owner@example.test']);
        // 15:00 Cairo, inside busy hours.
        $this->now = CarbonImmutable::parse('2026-12-10 13:00:00', 'UTC');
        $this->event($this->now->subMinutes(5));
        Mail::fake();
    }

    private function health(): WhatsAppConnectionHealth
    {
        return new WhatsAppConnectionHealth(function () { $this->graphCalls++; return $this->graph; }, fn () => $this->now);
    }

    private function event(CarbonImmutable $at): void
    {
        DB::table('whatsapp_webhook_events')->insert(['payload_hash' => md5((string) $at), 'payload' => '{}', 'received_at' => $at->format('Y-m-d H:i:s')]);
    }

    public function test_connected_number_is_healthy_and_sends_nothing(): void
    {
        $state = $this->health()->check();
        $this->assertNull($state['problem']);
        $this->assertSame('CONNECTED', $state['graph_status']);
        $this->assertNull($this->health()->banner());
        Mail::assertNothingSent();
    }

    public function test_disconnect_alerts_once_then_reminds_then_reports_recovery(): void
    {
        $this->graph = ['code' => 200, 'body' => ['status' => 'DISCONNECTED']];
        $state = $this->health()->check();
        $this->assertSame('disconnected', $state['problem']);
        $this->assertSame('problem_sent', $state['mail']);
        Mail::assertSent(WhatsAppConnectionAlert::class, fn ($m) => $m->kind === 'problem' && $m->hasTo('owner@example.test'));
        $this->assertSame('disconnected', $this->health()->banner()['problem']);

        // Ten minutes later: still down, no second mail.
        $this->now = $this->now->addMinutes(10);
        $this->health()->check();
        Mail::assertSent(WhatsAppConnectionAlert::class, 1);

        // Six hours later: a reminder, same start time.
        $this->now = $this->now->addHours(6);
        $state = $this->health()->check();
        Mail::assertSent(WhatsAppConnectionAlert::class, 2);
        $this->assertSame('2026-12-10T13:00:00+00:00', $state['since']);

        // Reconnected: one recovery mail and the banner goes away.
        $this->graph = ['code' => 200, 'body' => ['status' => 'CONNECTED']];
        $this->event($this->now->subMinute());
        $state = $this->health()->check();
        $this->assertNull($state['problem']);
        Mail::assertSent(WhatsAppConnectionAlert::class, fn ($m) => $m->kind === 'recovered');
        Mail::assertSent(WhatsAppConnectionAlert::class, 3);
        $this->assertNull($this->health()->banner());
    }

    public function test_expired_token_is_a_problem(): void
    {
        $this->graph = ['code' => 400, 'body' => ['error' => ['code' => 190]]];
        $this->assertSame('token_invalid', $this->health()->check()['problem']);
    }

    public function test_meta_unreachable_is_not_treated_as_disconnect(): void
    {
        $health = new WhatsAppConnectionHealth(function () { throw new \RuntimeException('timeout'); }, fn () => $this->now);
        $state = $health->check();
        $this->assertNull($state['problem']);
        $this->assertSame('unreachable', $state['graph_error']);
        Mail::assertNothingSent();
    }

    public function test_webhook_silence_counts_only_in_busy_hours(): void
    {
        DB::table('whatsapp_webhook_events')->delete();
        $this->event($this->now->subHours(3));
        $this->assertSame('silent', $this->health()->check()['problem']);

        Cache::flush();
        // 08:00 Cairo: quiet mornings are normal.
        $this->now = CarbonImmutable::parse('2026-12-10 06:00:00', 'UTC');
        DB::table('whatsapp_webhook_events')->delete();
        $this->event($this->now->subHours(5));
        $this->assertNull($this->health()->check()['problem']);
    }

    public function test_failed_mail_is_retried_next_run(): void
    {
        DB::table('users')->update(['email' => null]);
        $this->graph = ['code' => 200, 'body' => ['status' => 'DISCONNECTED']];
        $this->assertSame('problem_failed', $this->health()->check()['mail']);
        DB::table('users')->update(['email' => 'owner@example.test']);
        $this->now = $this->now->addMinutes(10);
        $this->assertSame('problem_sent', $this->health()->check()['mail']);
        Mail::assertSent(WhatsAppConnectionAlert::class, 1);
    }

    public function test_stale_result_hides_banner(): void
    {
        $this->graph = ['code' => 200, 'body' => ['status' => 'DISCONNECTED']];
        $this->health()->check();
        $this->now = $this->now->addHours(3);
        $this->assertNull($this->health()->banner());
    }

    public function test_no_token_skips_meta(): void
    {
        config(['whatsapp_replies.access_token' => '']);
        $state = $this->health()->check();
        $this->assertSame(0, $this->graphCalls);
        $this->assertSame('no_token', $state['graph_error']);
        $this->assertNull($state['problem']);
    }

    public function test_inbox_banner_partial_renders_only_when_down(): void
    {
        $this->app->instance(WhatsAppConnectionHealth::class, $this->health());
        $this->assertStringNotContainsString('alert-danger', view('admin.whatsapp.connection-alert')->render());
        $this->graph = ['code' => 200, 'body' => ['status' => 'DISCONNECTED']];
        $this->health()->check();
        $html = view('admin.whatsapp.connection-alert')->render();
        $this->assertStringContainsString('الواتساب مفصول عن الداشبورد', $html);
        $this->assertStringContainsString('2026-12-10 15:00', $html);
    }

    public function test_alert_email_renders(): void
    {
        $html = view('emails.whatsapp_connection', ['kind' => 'problem', 'state' => ['problem' => 'disconnected', 'graph_status' => 'DISCONNECTED',
            'since' => '2026-12-10T13:00:00+00:00', 'last_event_at' => '2026-12-10T12:20:00+00:00']])->render();
        $this->assertStringContainsString('ميتا فصلت رقم الواتساب', $html);
        $this->assertStringContainsString('2026-12-10 15:00', $html);
    }
}
