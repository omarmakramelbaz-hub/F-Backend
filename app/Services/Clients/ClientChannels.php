<?php

namespace App\Services\Clients;

use App\Support\Client;
use App\Support\HostedRestaurant;
use App\Support\WhatsAppNumber;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * The WhatsApp number, Facebook pages and Instagram accounts of another restaurant. Its owner makes a Meta app in the
 * restaurant's own Meta business and enters the app's number, its secret and a permanent token; GO ERP finds what the
 * token reaches, the owner chooses, and the webhooks are set at Meta from here. Everything is kept in one encrypted
 * private file, and nothing of it is ever shown again or logged. Fasakhansta's own site never reads it.
 */
class ClientChannels
{
    use KeepsPrivateFiles;

    private const GRAPH = 'https://graph.facebook.com/v25.0/';
    private const WHATSAPP = ['whatsapp_business_management', 'whatsapp_business_messaging'];
    private const MESSENGER = ['pages_messaging', 'pages_manage_metadata'];
    private const INSTAGRAM = ['instagram_basic', 'instagram_manage_messages'];
    private const PAGE_FIELDS = 'messages,messaging_postbacks,message_deliveries,message_reads,message_reactions';

    /** Puts the restaurant's own accounts in the configuration, at the start of every request and command. */
    public function apply(): void
    {
        $saved = $this->saved();
        if ($saved === null) return;
        $phone = $saved['phone'];
        if ($phone !== null) WhatsAppNumber::use($phone['waba'], $phone['id']);
        config([
            'whatsapp.verify_token' => $saved['verify_token'],
            'whatsapp.app_secret' => $phone !== null ? $saved['app_secret'] : '',
            'whatsapp.allowed_account_ids' => $phone !== null ? [$phone['waba']] : [],
            'whatsapp_replies.enabled' => $phone !== null,
            'whatsapp_replies.access_token' => $phone !== null ? $saved['token'] : null,
            'meta_messaging.verify_token' => $saved['verify_token'],
            'meta_messaging.app_secret' => $saved['pages'] ? $saved['app_secret'] : '',
            'meta_messaging.accounts' => $this->accounts($saved),
        ]);
    }

    /** What the page shows: names only, never a secret, a token or part of one. */
    public function status(): array
    {
        $saved = $this->saved();
        if ($saved === null) return ['saved' => false, 'app_id' => null, 'phones' => [], 'pages' => [], 'phone' => null, 'chosen' => []];
        return ['saved' => true, 'app_id' => $saved['app_id'],
            'phones' => array_map(fn ($phone) => $phone + ['key' => $phone['waba'].':'.$phone['id']], $saved['found']['phones']),
            'pages' => array_map(fn ($page) => ['id' => $page['id'], 'name' => $page['name'], 'instagram' => $page['instagram']['username'] ?? null],
                $saved['found']['pages']),
            'phone' => $saved['phone'] !== null ? $saved['phone']['waba'].':'.$saved['phone']['id'] : null, 'chosen' => $saved['pages']];
    }

    public function connected(): bool
    {
        $saved = $this->saved();
        return $saved !== null && ($saved['phone'] !== null || $saved['pages']);
    }

    /** Checks the three values with Meta and keeps them with the numbers and pages they reach. Nothing is switched on yet. */
    public function connect(string $appId, string $secret, string $token, string $waba = ''): void
    {
        $this->allowed();
        if (!preg_match('/\A[1-9][0-9]{4,31}\z/', $appId)) throw new ChannelsFailure('رقم التطبيق (App ID) أرقام بس.');
        if (!preg_match('/\A[a-f0-9]{32}\z/i', $secret)) throw new ChannelsFailure('مفتاح التطبيق (App Secret) لازم يكون 32 حرف ورقم.');
        if (!preg_match('/\A[\x21-\x7e]{20,4096}\z/', $token)) throw new ChannelsFailure('رمز الدخول (Access Token) مش مكتوب صح.');
        if ($waba !== '' && !preg_match('/\A[1-9][0-9]{4,31}\z/', $waba)) throw new ChannelsFailure('رقم حساب واتساب للأعمال أرقام بس.');

        $about = $this->graph('GET', 'debug_token', ['input_token' => $token], $appId.'|'.$secret, $secret,
            'ميتا رفضت رقم التطبيق أو مفتاحه. راجعهم وجرّب تاني.')['data'] ?? null;
        if (!is_array($about) || ($about['is_valid'] ?? null) !== true || (string) ($about['app_id'] ?? '') !== $appId)
            throw new ChannelsFailure('رمز الدخول مش صالح، أو معمول لتطبيق تاني.');
        if ((int) ($about['expires_at'] ?? 0) !== 0)
            throw new ChannelsFailure('رمز الدخول ده مؤقت وهيقف لوحده. اعمل رمز دائم من «مستخدم النظام» واختار «بدون انتهاء».');
        $scopes = array_filter((array) ($about['scopes'] ?? []), 'is_string');

        $found = ['phones' => [], 'pages' => []];
        if (!array_diff(self::WHATSAPP, $scopes)) {
            $accounts = $waba !== '' ? [$waba] : [];
            foreach ((array) ($about['granular_scopes'] ?? []) as $scope)
                if (in_array($scope['scope'] ?? null, self::WHATSAPP, true)) $accounts = array_merge($accounts, array_map('strval', (array) ($scope['target_ids'] ?? [])));
            foreach (array_slice(array_values(array_unique(array_filter($accounts, [$this, 'id']))), 0, 10) as $account) {
                $rows = $this->graph('GET', $account.'/phone_numbers', ['fields' => 'id,display_phone_number,verified_name,status', 'limit' => 50],
                    $token, $secret, 'ميتا ما فتحتش حساب واتساب رقم '.$account.'. راجع إن مستخدم النظام واخد صلاحية عليه.')['data'] ?? [];
                foreach ((array) $rows as $row) if ($this->id($row['id'] ?? null)) $found['phones'][] = ['waba' => $account, 'id' => $row['id'],
                    'number' => $this->text($row['display_phone_number'] ?? ''), 'name' => $this->text($row['verified_name'] ?? ''),
                    'status' => strtoupper($this->text($row['status'] ?? ''))];
            }
        } elseif ($waba !== '') throw new ChannelsFailure('رمز الدخول ناقصه صلاحيات واتساب: whatsapp_business_management و whatsapp_business_messaging.');
        if (!array_diff(self::MESSENGER, $scopes)) {
            $rows = $this->graph('GET', 'me/accounts', ['fields' => 'id,name,access_token,instagram_business_account{id,username}', 'limit' => 100],
                $token, $secret, 'ميتا ما رجّعتش صفحات فيسبوك. راجع إن مستخدم النظام واخد صلاحية على الصفحة.')['data'] ?? [];
            foreach ((array) $rows as $row) {
                if (!$this->id($row['id'] ?? null) || !is_string($row['access_token'] ?? null) || !preg_match('/\A[\x21-\x7e]{16,4096}\z/', $row['access_token'])) continue;
                $instagram = !array_diff(self::INSTAGRAM, $scopes) && $this->id($row['instagram_business_account']['id'] ?? null)
                    ? ['id' => $row['instagram_business_account']['id'], 'username' => $this->text($row['instagram_business_account']['username'] ?? '') ?: 'Instagram'] : null;
                $found['pages'][] = ['id' => $row['id'], 'name' => $this->text($row['name'] ?? '') ?: 'Facebook', 'token' => $row['access_token'], 'instagram' => $instagram];
            }
        }
        if (!$found['phones'] && !$found['pages']) throw new ChannelsFailure(array_diff(self::WHATSAPP, $scopes) && array_diff(self::MESSENGER, $scopes)
            ? 'رمز الدخول مش واخد صلاحيات واتساب ولا ماسنجر.' : 'ما ظهرش أي رقم أو صفحة. اكتب رقم حساب واتساب للأعمال، أو ادّي مستخدم النظام صلاحية على الصفحة.');

        // A new token for the same app keeps what was chosen, as far as it still reaches it.
        $before = $this->saved();
        if (($before['app_id'] ?? null) !== $appId) $before = null;
        $phone = null;
        foreach ($found['phones'] as $row) if ($before && $before['phone'] && $row['id'] === $before['phone']['id']) $phone = $row;
        $this->save(['app_id' => $appId, 'app_secret' => $secret, 'token' => $token, 'verify_token' => $before['verify_token'] ?? bin2hex(random_bytes(24)),
            'found' => $found, 'phone' => $phone, 'pages' => array_values(array_intersect($before['pages'] ?? [], array_column($found['pages'], 'id')))]);
    }

    /** Sets the webhooks at Meta for the chosen number and pages, then switches them on here. */
    public function activate(?string $phoneKey, array $pageIds): void
    {
        $this->allowed();
        $saved = $this->saved();
        if ($saved === null) throw new ChannelsFailure('اكتب بيانات التطبيق الأول.');
        $phone = null;
        foreach ($saved['found']['phones'] as $row) if ($phoneKey === $row['waba'].':'.$row['id']) $phone = $row;
        $pages = array_values(array_filter($saved['found']['pages'], fn ($page) => in_array($page['id'], $pageIds, true)));
        if (($phoneKey !== null && $phone === null) || count($pages) !== count(array_unique($pageIds))) throw new ChannelsFailure('الاختيار مش من القايمة. حدّث الصفحة وجرّب تاني.');
        if ($phone === null && !$pages) throw new ChannelsFailure('اختار رقم واتساب أو صفحة واحدة على الأقل.');
        $site = rtrim((string) config('app.url'), '/');
        if (!str_starts_with($site, 'https://')) throw new ChannelsFailure('عنوان البرنامج لازم يبدأ بـ https علشان ميتا تبعت الرسايل.');

        $address = fn (string $path) => $site.HostedRestaurant::outsidePath($path);
        if ($phone !== null) {
            $this->listen($saved, 'whatsapp_business_account', $address('/api/whatsapp/webhook'), 'messages,smb_message_echoes');
            $this->graph('POST', $phone['waba'].'/subscribed_apps', [], $saved['token'], $saved['app_secret'], 'ميتا رفضت ربط حساب الواتساب بالتطبيق.');
        }
        if ($pages) {
            $this->listen($saved, 'page', $address('/api/meta/messaging/webhook'), self::PAGE_FIELDS);
            if (array_filter(array_column($pages, 'instagram'))) $this->listen($saved, 'instagram', $address('/api/meta/messaging/webhook'), 'messages');
            foreach ($pages as $page) $this->graph('POST', $page['id'].'/subscribed_apps', ['subscribed_fields' => self::PAGE_FIELDS],
                $page['token'], $saved['app_secret'], 'ميتا رفضت ربط صفحة '.$page['name'].'.');
        }
        $before = $saved;
        $saved['phone'] = $phone;
        $saved['pages'] = array_column($pages, 'id');
        $this->save($saved);
        $this->leave($before, $saved);
    }

    /** Forgets the restaurant's accounts here; the messages already received stay. */
    public function disconnect(): void
    {
        $this->allowed();
        $saved = $this->saved();
        if ($saved !== null) $this->leave($saved, ['phone' => null, 'pages' => []]);
        @unlink($this->file('channels'));
        $this->refreshWorkers();
    }

    private function allowed(): void
    {
        abort_if(Client::isHome() || config('desktop_dashboard.local'), 404);
    }

    /** The app's own webhook. Meta asks our address for the verify token before it answers, so the file holds it already. */
    private function listen(array $saved, string $object, string $address, string $fields): void
    {
        $this->graph('POST', $saved['app_id'].'/subscriptions', ['object' => $object, 'callback_url' => $address, 'verify_token' => $saved['verify_token'],
            'fields' => $fields], $saved['app_id'].'|'.$saved['app_secret'], $saved['app_secret'], 'ميتا ما قدرتش توصل لعنوان البرنامج: '.$address);
    }

    /** What is no longer chosen stops sending. If Meta does not answer, its messages are refused here anyway. */
    private function leave(array $before, array $now): void
    {
        $calls = [];
        if ($before['phone'] !== null && $before['phone']['waba'] !== ($now['phone']['waba'] ?? null)) $calls[] = [$before['phone']['waba'], $before['token']];
        foreach ($before['found']['pages'] as $page)
            if (in_array($page['id'], $before['pages'], true) && !in_array($page['id'], $now['pages'], true)) $calls[] = [$page['id'], $page['token']];
        foreach ($calls as [$id, $token]) try { $this->graph('DELETE', $id.'/subscribed_apps', [], $token, $before['app_secret'], ''); } catch (ChannelsFailure $error) {}
    }

    /** Meta's own text and our request may hold the token, so neither leaves this method. */
    private function graph(string $method, string $path, array $values, string $token, string $secret, string $refused): array
    {
        $values['appsecret_proof'] = hash_hmac('sha256', $token, $secret);
        try {
            $response = Http::withToken($token)->acceptJson()->asForm()->withOptions(['allow_redirects' => false, 'connect_timeout' => 5])->timeout(20)
                ->send($method, self::GRAPH.$path, $method === 'POST' ? ['form_params' => $values] : ['query' => $values]);
        } catch (\Throwable $error) {
            throw new ChannelsFailure('ميتا مش بترد دلوقتي. جرّب بعد شوية.');
        }
        $body = $response->json();
        if ($response->status() !== 200 || !is_array($body) || isset($body['error']) || ($method === 'POST' && ($body['success'] ?? null) !== true))
            throw new ChannelsFailure($response->status() >= 500 ? 'ميتا مش بترد دلوقتي. جرّب بعد شوية.' : $refused);
        return $body;
    }

    private function accounts(array $saved): array
    {
        $accounts = [];
        foreach ($saved['found']['pages'] as $page) {
            if (!in_array($page['id'], $saved['pages'], true)) continue;
            $shared = ['page_id' => $page['id'], 'access_token' => $page['token'], 'login' => 'facebook'];
            $accounts[] = ['channel' => 'messenger', 'account_id' => $page['id'], 'label' => $page['name']] + $shared;
            if ($page['instagram']) $accounts[] = ['channel' => 'instagram', 'account_id' => $page['instagram']['id'], 'label' => '@'.$page['instagram']['username']] + $shared;
        }
        return $accounts;
    }

    private function saved(): ?array
    {
        if (Client::isHome() || !is_file($this->file('channels'))) return null;
        try { $saved = json_decode(Crypt::decryptString((string) file_get_contents($this->file('channels'))), true, 16, JSON_THROW_ON_ERROR); }
        catch (\Throwable $error) { return null; }
        return is_array($saved) && isset($saved['app_id'], $saved['app_secret'], $saved['token'], $saved['verify_token'], $saved['found'], $saved['pages'])
            && array_key_exists('phone', $saved) ? $saved : null;
    }

    private function save(array $values): void
    {
        $this->write('channels', Crypt::encryptString(json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)));
        $this->refreshWorkers();
    }

    /** The queue worker lives for hours with the values it started with. */
    private function refreshWorkers(): void
    {
        Artisan::call('queue:restart');
    }

    private function id($value): bool
    {
        return is_string($value) && preg_match('/\A[1-9][0-9]{0,31}\z/', $value) === 1;
    }

    private function text($value): string
    {
        return is_string($value) && mb_check_encoding($value, 'UTF-8') ? mb_substr(trim(preg_replace('/[\x00-\x1f\x7f]/u', '', $value)), 0, 100) : '';
    }
}
