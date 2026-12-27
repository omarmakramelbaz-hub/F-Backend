<?php

namespace App\Services\Clients;

use App\Support\Client;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;

/**
 * The yearly subscription on a client's own copy. The main owner's dashboard sends it (signed with the code that links
 * the two), and it is kept beside the copy's files, so the copy knows it even while the main dashboard is unreachable.
 * Fasakhansta's own site, and a copy that was never linked, is never stopped.
 */
class ClientSubscription
{
    public const PATH = 'api/erp-client/state';
    public const SIGNATURE = 'X-GO-Signature';
    private const MAX_AGE_MS = 300000;

    private string $directory;

    public function __construct(?string $directory = null)
    {
        $this->directory = $directory ?? storage_path('app/private/client');
    }

    public static function sign(string $secret, string $body): string
    {
        return hash_hmac('sha256', $body, $secret);
    }

    /** Keeps the linking code the main dashboard showed for this client. */
    public function link(string $secret): void
    {
        abort_unless(preg_match('/\A[a-f0-9]{64}\z/', $secret) === 1, 422, 'كود الربط غير صحيح.');
        $this->write('link', Crypt::encryptString($secret));
        @unlink($this->file('state'));
    }

    /** One signed message from the main dashboard. An old or repeated message changes nothing. */
    public function receive(string $body, string $signature): array
    {
        $secret = $this->secret();
        abort_unless($secret !== null && hash_equals(self::sign($secret, $body), $signature), 403);
        $message = json_decode($body, true);
        abort_unless(is_array($message) && ($message['client'] ?? null) === Client::code()
            && in_array($message['status'] ?? null, ['active', 'suspended'], true)
            && is_string($message['paid_until'] ?? null) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $message['paid_until'])
            && is_int($message['grace_days'] ?? null) && $message['grace_days'] >= 0 && $message['grace_days'] <= 90
            && is_int($message['issued_at'] ?? null), 422);
        abort_if(abs((int) round(microtime(true) * 1000) - $message['issued_at']) > self::MAX_AGE_MS, 409, 'الرسالة قديمة.');

        $this->prepare();
        $lock = fopen($this->file('lock'), 'c');
        abort_unless($lock && flock($lock, LOCK_EX), 503);
        try {
            $before = $this->state();
            abort_if($before !== null && $before['issued_at'] >= $message['issued_at'], 409, 'الرسالة قديمة.');
            $this->write('state', json_encode(array_intersect_key($message,
                array_flip(['status', 'paid_until', 'grace_days', 'issued_at'])), JSON_THROW_ON_ERROR));
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        // Proves to the main dashboard that this client, and not another server at its address, took the message.
        return ['success' => true, 'proof' => self::sign($secret, 'applied:'.$message['issued_at'])];
    }

    public function blocked(): bool
    {
        $state = $this->current();
        return $state !== null && ($state['status'] === 'suspended' || today('Africa/Cairo')->gt($this->lastDay($state)));
    }

    /** What the client's owner is told on the dashboard while the subscription is about to end, or has ended. */
    public function notice(): ?string
    {
        $state = $this->current();
        if ($state === null) return null;
        $paid = Carbon::parse($state['paid_until'], 'Africa/Cairo');
        $left = (int) today('Africa/Cairo')->diffInDays($paid, false);
        if ($left > 30) return null;
        return $left >= 0 ? 'اشتراك GO ERP ينتهي يوم '.$paid->format('Y-m-d').'.'
            : 'اشتراك GO ERP انتهى. البرنامج هيتوقف بعد يوم '.$this->lastDay($state)->format('Y-m-d').' لو ما اتجددش.';
    }

    private function lastDay(array $state): Carbon
    {
        return Carbon::parse($state['paid_until'], 'Africa/Cairo')->addDays($state['grace_days']);
    }

    private function current(): ?array
    {
        return Client::isHome() ? null : $this->state();
    }

    private function state(): ?array
    {
        $raw = is_file($this->file('state')) ? @file_get_contents($this->file('state')) : false;
        $state = $raw === false ? null : json_decode($raw, true);
        return is_array($state) && isset($state['status'], $state['paid_until'], $state['grace_days'], $state['issued_at']) ? $state : null;
    }

    private function secret(): ?string
    {
        if (Client::isHome() || !is_file($this->file('link'))) return null;
        try { return Crypt::decryptString((string) file_get_contents($this->file('link'))); }
        catch (\Throwable $error) { return null; }
    }

    private function file(string $name): string
    {
        return $this->directory.'/'.$name;
    }

    private function prepare(): void
    {
        if (!is_dir($this->directory) && @mkdir($this->directory, 0750, true)) $this->own($this->directory);
        abort_unless(is_dir($this->directory) && is_writable($this->directory), 503);
    }

    /** Written beside the file and moved over it, so a reader never sees half of it. */
    private function write(string $name, string $content): void
    {
        $this->prepare();
        $temporary = $this->file($name).'.'.bin2hex(random_bytes(6));
        abort_unless(file_put_contents($temporary, $content) === strlen($content) && chmod($temporary, 0640) && $this->own($temporary)
            && rename($temporary, $this->file($name)), 503);
    }

    /** A command run by the server's root must leave files the site itself can read and replace. */
    private function own(string $path): bool
    {
        if (!function_exists('posix_geteuid') || posix_geteuid() !== 0) return true;
        return chown($path, fileowner(storage_path())) && chgrp($path, filegroup(storage_path()));
    }
}
