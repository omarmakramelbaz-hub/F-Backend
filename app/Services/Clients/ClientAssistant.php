<?php

namespace App\Services\Clients;

use App\Support\Client;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Another restaurant's own account at Anthropic, so it pays for its own use: an employee presses one button and the
 * order is read out of the chat for review. It answers no customer by itself (App\Services\Dashboard\MetaAiControl).
 * The key is kept in one encrypted private file and is never shown again or logged.
 */
class ClientAssistant
{
    use KeepsPrivateFiles;

    public const MODEL = 'claude-haiku-5-5';

    /** Puts the restaurant's own key in the configuration, at the start of every request and command. */
    public function apply(): void
    {
        $key = $this->key();
        foreach (['whatsapp_orders', 'meta_orders'] as $channel)
            config([$channel.'.enabled' => $key !== null, $channel.'.mode' => 'review', $channel.'.model' => self::MODEL, $channel.'.api_key' => $key]);
    }

    public function connected(): bool
    {
        return $this->key() !== null;
    }

    /** Asks Anthropic about the model with this key, which costs nothing, before keeping it. */
    public function connect(string $key): void
    {
        $this->allowed();
        if (!preg_match('/\Ask-ant-[a-zA-Z0-9_-]{17,500}\z/', $key)) throw new ChannelsFailure('المفتاح مش مكتوب صح. لازم يبدأ بـ sk-ant-');
        try {
            $status = Http::withHeaders(['x-api-key' => $key, 'anthropic-version' => '2023-06-01'])->acceptJson()
                ->withOptions(['allow_redirects' => false, 'connect_timeout' => 5])->timeout(20)
                ->get('https://api.anthropic.com/v1/models/'.self::MODEL)->status();
        } catch (\Throwable $error) {
            throw new ChannelsFailure('الخدمة مش بترد دلوقتي. جرّب بعد شوية.');
        }
        if ($status === 401 || $status === 403) throw new ChannelsFailure('المفتاح مرفوض. راجعه أو اعمل مفتاح جديد.');
        if ($status === 404) throw new ChannelsFailure('الحساب ده مش مسموح له يستخدم النموذج المطلوب.');
        if ($status !== 200) throw new ChannelsFailure('الخدمة مش بترد دلوقتي. جرّب بعد شوية.');
        $this->write('assistant', Crypt::encryptString($key));
        // The queue worker lives for hours with the values it started with.
        Artisan::call('queue:restart');
    }

    public function disconnect(): void
    {
        $this->allowed();
        @unlink($this->file('assistant'));
        Artisan::call('queue:restart');
    }

    private function allowed(): void
    {
        abort_if(Client::isHome() || config('desktop_dashboard.local'), 404);
    }

    private function key(): ?string
    {
        if (Client::isHome() || !is_file($this->file('assistant'))) return null;
        try { $key = Crypt::decryptString((string) file_get_contents($this->file('assistant'))); }
        catch (\Throwable $error) { return null; }
        return $key !== '' ? $key : null;
    }
}
