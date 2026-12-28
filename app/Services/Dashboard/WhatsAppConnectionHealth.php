<?php

namespace App\Services\Dashboard;

use App\Mail\WhatsAppConnectionAlert;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/**
 * Watches the dashboard WhatsApp number so a Cloud API disconnect is noticed in minutes,
 * not hours. Two signals: Meta's own phone-number status, and webhook silence during
 * busy hours. The result is cached for the inbox banner and mailed to the Owner on
 * change (with a reminder while it lasts). Counts and states only; no message content.
 */
class WhatsAppConnectionHealth
{
    public const CACHE_KEY = 'whatsapp_connection_health';
    private const GRAPH = 'https://graph.facebook.com/v25.0/';
    /** Minutes without any webhook event before it counts as a problem. */
    private const SILENCE_MINUTES = 120;
    /** Cairo hours in which silence is unusual (12:00 up to midnight). */
    private const BUSY_FROM_HOUR = 12;
    private const REMIND_HOURS = 6;
    public const PROBLEMS = ['disconnected', 'token_invalid', 'silent'];

    private $transport;
    private $clock;

    /** Seams are for tests; production calls Meta over HTTPS and uses the real clock. */
    public function __construct(?callable $transport = null, ?callable $clock = null)
    {
        $this->transport = $transport;
        $this->clock = $clock;
    }

    public function check(): array
    {
        $now = $this->now();
        $graph = $this->graphStatus();
        $lastEvent = $this->lastEventAt();
        $problem = null;
        if ($graph['error'] === 'token_invalid') $problem = 'token_invalid';
        elseif ($graph['status'] !== null && $graph['status'] !== 'CONNECTED') $problem = 'disconnected';
        elseif ($this->silent($lastEvent, $now)) $problem = 'silent';

        $previous = $this->state();
        $wasBad = $previous !== null && in_array($previous['problem'] ?? null, self::PROBLEMS, true);
        $state = [
            'problem' => $problem,
            'graph_status' => $graph['status'],
            'graph_error' => $graph['error'],
            'last_event_at' => $lastEvent ? $lastEvent->toIso8601String() : null,
            'checked_at' => $now->toIso8601String(),
            'since' => $problem !== null
                ? (($wasBad && ($previous['problem'] ?? null) === $problem) ? ($previous['since'] ?? $now->toIso8601String()) : $now->toIso8601String())
                : null,
            'alerted_at' => $problem !== null && $wasBad && ($previous['problem'] ?? null) === $problem ? ($previous['alerted_at'] ?? null) : null,
        ];

        $mail = null;
        if ($problem !== null) {
            $last = $state['alerted_at'] ? CarbonImmutable::parse($state['alerted_at']) : null;
            if ($last === null || $last->lte($now->subHours(self::REMIND_HOURS))) $mail = 'problem';
        } elseif ($wasBad && !empty($previous['alerted_at'])) {
            $mail = 'recovered';
        }
        if ($mail !== null) {
            $sent = $this->sendMail($mail, $mail === 'problem' ? $state : array_merge($state, ['problem_was' => $previous['problem'], 'since' => $previous['since'] ?? null]));
            if ($sent && $mail === 'problem') $state['alerted_at'] = $now->toIso8601String();
            if (!$sent && $mail === 'recovered') {
                // Keep the old problem so the recovery mail is retried on the next run.
                $state = array_merge($previous, ['checked_at' => $now->toIso8601String(), 'recovering' => true]);
            }
            $state['mail'] = $sent ? $mail.'_sent' : $mail.'_failed';
        }
        Cache::forever(self::CACHE_KEY, $state);
        return $state;
    }

    /** Cached state for the inbox banner; never calls Meta. */
    public function state(): ?array
    {
        $state = Cache::get(self::CACHE_KEY);
        return is_array($state) ? $state : null;
    }

    /** Banner data when the dashboard should warn staff, otherwise null. */
    public function banner(): ?array
    {
        try {
            return $this->bannerFromState($this->state());
        } catch (\Throwable $error) {
            // The inbox must still open if the cache is unavailable.
            return null;
        }
    }

    private function bannerFromState(?array $state): ?array
    {
        if (!$state || !in_array($state['problem'] ?? null, self::PROBLEMS, true) || !empty($state['recovering'])) return null;
        $checked = isset($state['checked_at']) ? CarbonImmutable::parse($state['checked_at']) : null;
        // A stale result (scheduler stopped) should not keep warning forever.
        if (!$checked || $checked->lt($this->now()->subHours(2))) return null;
        $since = !empty($state['since']) ? CarbonImmutable::parse($state['since'])->setTimezone('Africa/Cairo') : null;
        return ['problem' => $state['problem'], 'since' => $since ? $since->format('Y-m-d H:i') : null];
    }

    private function graphStatus(): array
    {
        $token = trim((string) config('whatsapp_replies.access_token', ''));
        if ($token === '') return ['status' => null, 'error' => 'no_token'];
        try {
            $response = $this->transport
                ? ($this->transport)(\App\Support\WhatsAppNumber::phone(), $token)
                : $this->httpGet(self::GRAPH.\App\Support\WhatsAppNumber::phone().'?fields=status', $token);
        } catch (\Throwable $error) {
            Log::warning('WhatsApp connection check could not reach Meta', ['reason' => class_basename($error)]);
            return ['status' => null, 'error' => 'unreachable'];
        }
        $code = (int) ($response['code'] ?? 0);
        $body = is_array($response['body'] ?? null) ? $response['body'] : [];
        if ($code >= 200 && $code < 300) {
            $status = isset($body['status']) && is_string($body['status']) ? strtoupper($body['status']) : null;
            return ['status' => $status, 'error' => $status === null ? 'no_status' : null];
        }
        $metaCode = (int) ($body['error']['code'] ?? 0);
        if ($code === 401 || $metaCode === 190) return ['status' => null, 'error' => 'token_invalid'];
        return ['status' => null, 'error' => 'http_'.$code];
    }

    private function httpGet(string $url, string $token): array
    {
        $response = Http::withToken($token)->acceptJson()->timeout(15)->get($url);
        return ['code' => $response->status(), 'body' => $response->json()];
    }

    private function lastEventAt(): ?CarbonImmutable
    {
        if (!Schema::hasTable('whatsapp_webhook_events')) return null;
        $value = DB::table('whatsapp_webhook_events')->max('received_at');
        return $value ? CarbonImmutable::parse($value, 'UTC') : null;
    }

    private function silent(?CarbonImmutable $lastEvent, CarbonImmutable $now): bool
    {
        if ($lastEvent === null) return false;
        $cairoHour = (int) $now->setTimezone('Africa/Cairo')->format('G');
        if ($cairoHour < self::BUSY_FROM_HOUR) return false;
        return $lastEvent->lt($now->subMinutes(self::SILENCE_MINUTES));
    }

    private function sendMail(string $kind, array $state): bool
    {
        try {
            $email = $this->ownerEmail();
            if (!$email) throw new \RuntimeException('owner_email_missing');
            Mail::to($email)->send(new WhatsAppConnectionAlert($kind, $state));
            if (Mail::failures()) throw new \RuntimeException('mail_recipients_rejected');
            return true;
        } catch (\Throwable $error) {
            Log::warning('WhatsApp connection alert mail not sent', ['kind' => $kind,
                'reason' => $error instanceof \RuntimeException ? $error->getMessage() : class_basename($error)]);
            return false;
        }
    }

    private function ownerEmail(): ?string
    {
        if (!Schema::hasTable('users') || !Schema::hasColumn('users', 'email')) return null;
        $owner = DB::table('users')->where('id', 1)->where('account_type', 'admin')->first();
        if (!$owner || !empty($owner->owner_resturant_id) || (isset($owner->status) && $owner->status !== 'accepted')) return null;
        $email = trim((string) ($owner->email ?? ''));
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    private function now(): CarbonImmutable
    {
        $now = $this->clock ? ($this->clock)() : CarbonImmutable::now('UTC');
        return CarbonImmutable::instance($now)->setTimezone('UTC');
    }
}
