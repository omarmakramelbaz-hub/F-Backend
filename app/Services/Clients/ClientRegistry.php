<?php

namespace App\Services\Clients;

use App\Support\Client;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * The restaurants that use GO ERP, kept on the main owner's dashboard. A change is saved here first and then sent to
 * the client's own copy; one that did not arrive is sent again every five minutes (erp-clients:deliver).
 */
class ClientRegistry
{
    public static function enabled(): bool
    {
        return Client::isHome() && config('client.registry') === true && config('desktop_dashboard.local') !== true;
    }

    public function ready(): bool
    {
        return self::enabled() && Schema::hasTable('erp_clients') && Schema::hasTable('erp_client_events');
    }

    /** Every client with what the page shows; the linking code never leaves with them. */
    public function all(): array
    {
        return DB::table('erp_clients')->orderBy('name')->get()->map(function ($row) {
            unset($row->secret);
            $row->days_left = (int) today('Africa/Cairo')->diffInDays(Carbon::parse($row->paid_until, 'Africa/Cairo'), false);
            $row->stopped = $row->status === 'suspended' || $row->days_left < -(int) $row->grace_days;
            $row->delivered = (int) $row->delivered_revision === (int) $row->revision;
            $row->hosted = (bool) ($row->hosted ?? false);
            $row->preparing = $row->hosted && $row->hosted_ready_at === null;
            $row->logo = $row->hosted && !$row->preparing ? (\App\Support\HostedRestaurant::profile($row->code)['logo'] ?? null) : null;
            return $row;
        })->all();
    }

    /** Adds a client and returns its linking code, which is shown once. */
    public function create(array $data, int $actor): string
    {
        $secret = bin2hex(random_bytes(32));
        DB::transaction(function () use ($data, $actor, $secret) {
            if ($data['code'] === Client::HOME) throw ValidationException::withMessages(['code' => 'الكود ده محجوز.']);
            $id = DB::table('erp_clients')->insertGetId($data + ['secret' => Crypt::encryptString($secret),
                'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            $this->record($id, $actor, 'created');
        });
        return $secret;
    }

    /**
     * A restaurant whose dashboard opens from this site: an empty one of its own, ready as soon as this returns. One
     * that could not be prepared stays on the page, to be started again.
     */
    public function open(array $data, ?string $ownerEmail, string $password, int $actor): bool
    {
        $code = app(HostedRestaurants::class)->newCode();
        $this->create($data + ['code' => $code, 'domain' => $code.HostedRestaurants::NO_DOMAIN, 'hosted' => true, 'owner_email' => $ownerEmail], $actor);
        return $this->prepare((int) DB::table('erp_clients')->where('code', $code)->value('id'), $password);
    }

    public function prepare(int $id, string $password): bool
    {
        $row = $this->hosted($id);
        try {
            app(HostedRestaurants::class)->prepare($row, $password);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) {
            throw $error;
        } catch (\Throwable $error) {
            report($error);
            return false;
        }
        return $this->deliver($id);
    }

    public function resetOwner(int $id, string $password, int $actor): void
    {
        app(HostedRestaurants::class)->resetOwner($this->hosted($id), $password);
        $this->record($id, $actor, 'owner_password');
    }

    /** The mobile the owner signs in with, in the restaurant's own account; the page's row is saved after it. */
    public function ownerPhone(int $id, ?string $phone): void
    {
        app(HostedRestaurants::class)->ownerPhone($this->hosted($id), $phone);
    }

    public function logo(int $id, ?string $picture, int $actor): void
    {
        app(HostedRestaurants::class)->logo($this->hosted($id), $picture);
        $this->record($id, $actor, 'logo');
    }

    /** The restaurant's own domain, or none again. The server's job connects it within a minute or so of its DNS being right. */
    public function domain(int $id, ?string $domain, int $actor): void
    {
        $row = $this->hosted($id);
        abort_unless($row->hosted_ready_at !== null, 409, 'المطعم ده لسه ما اتجهزش.');
        if ($row->site_domain === $domain) return;
        $this->change($id, $actor, 'domain', $domain ?? 'removed', fn ($row) => ['site_domain' => $domain, 'site_domain_ready_at' => null, 'site_domain_error' => null]);
        abort_unless($this->deliver($id), 500, 'الدومين اتسجل بس ما اتطبقش. احفظه تاني.');
    }

    /** What the server's job found: ready, or why not yet. */
    public function domainState(string $domain, string $state): bool
    {
        $row = DB::table('erp_clients')->where('site_domain', $domain)->where('hosted', true)->first();
        if (!$row) return false;
        DB::table('erp_clients')->where('id', $row->id)->update($state === 'ready'
            ? ['site_domain_ready_at' => $row->site_domain_ready_at ?? now('UTC'), 'site_domain_error' => null]
            : ['site_domain_ready_at' => null, 'site_domain_error' => $state]);
        app(HostedRestaurants::class)->refresh(DB::table('erp_clients')->where('id', $row->id)->first());
        return true;
    }

    private function hosted(int $id): object
    {
        $row = DB::table('erp_clients')->where('id', $id)->first();
        abort_unless($row && ($row->hosted ?? false), 404);
        return $row;
    }

    public function update(int $id, array $data, int $actor): void
    {
        $this->change($id, $actor, 'updated', null, fn ($row) => $data);
    }

    public function suspend(int $id, int $actor): bool
    {
        $this->change($id, $actor, 'suspended', null, fn ($row) => ['status' => 'suspended']);
        return $this->deliver($id);
    }

    public function resume(int $id, int $actor): bool
    {
        $this->change($id, $actor, 'resumed', null, fn ($row) => ['status' => 'active']);
        return $this->deliver($id);
    }

    /** One more paid year: from the end of the current one, or from today when it ended long ago. */
    public function renew(int $id, string $expected, int $actor): bool
    {
        $this->change($id, $actor, 'renewed', null, function ($row) use ($expected) {
            // A second press on the same page must not add a second year.
            abort_unless($row->paid_until === $expected, 409, 'الاشتراك اتغير من ساعة ما فتحت الصفحة. راجع التاريخ الجديد.');
            $end = Carbon::parse($row->paid_until, 'Africa/Cairo');
            $from = $end->copy()->addDays((int) $row->grace_days)->lt(today('Africa/Cairo')) ? today('Africa/Cairo') : $end;
            return ['paid_until' => $from->addYearNoOverflow()->format('Y-m-d'), 'status' => 'active'];
        });
        return $this->deliver($id);
    }

    /** A new linking code: the old one stops working once the new one is entered on the client's copy. */
    public function relink(int $id, int $actor): string
    {
        $secret = bin2hex(random_bytes(32));
        $this->change($id, $actor, 'relinked', null, fn ($row) => ['secret' => Crypt::encryptString($secret)]);
        return $secret;
    }

    /** Sends one client its current subscription. True once the client itself proved it took it. */
    public function deliver(int $id): bool
    {
        $row = DB::transaction(function () use ($id) {
            $row = DB::table('erp_clients')->where('id', $id)->lockForUpdate()->first();
            abort_unless($row, 404);
            // Each message carries a later time than the one before it, whichever of them arrives first.
            $row->last_issued_at = max((int) round(microtime(true) * 1000), (int) $row->last_issued_at + 1);
            DB::table('erp_clients')->where('id', $id)->update(['last_issued_at' => $row->last_issued_at]);
            return $row;
        });
        if ($row->hosted ?? false) return $this->keepHere($row);
        $error = null;
        try {
            $secret = Crypt::decryptString($row->secret);
            $body = json_encode(['client' => $row->code, 'status' => $row->status, 'paid_until' => $row->paid_until,
                'grace_days' => (int) $row->grace_days, 'issued_at' => $row->last_issued_at], JSON_THROW_ON_ERROR);
            $response = Http::acceptJson()->withOptions(['allow_redirects' => false, 'connect_timeout' => 4])->timeout(8)
                ->withHeaders([ClientSubscription::SIGNATURE => ClientSubscription::sign($secret, $body)])
                ->withBody($body, 'application/json')->post('https://'.$row->domain.'/'.ClientSubscription::PATH);
            if ($response->status() === 403) $error = 'not_linked';
            elseif (!$response->successful()) $error = 'refused_'.$response->status();
            elseif (!is_string($response->json('proof'))
                || !hash_equals(ClientSubscription::sign($secret, 'applied:'.$row->last_issued_at), $response->json('proof'))) $error = 'wrong_server';
        } catch (\Illuminate\Http\Client\ConnectionException $failure) {
            $error = 'unreachable';
        } catch (\Throwable $failure) {
            report($failure);
            $error = 'failed';
        }
        if ($error !== null) {
            DB::table('erp_clients')->where('id', $id)->update(['delivery_error' => $error]);
            return false;
        }
        // A change saved while this message was on its way still waits for its own message.
        DB::table('erp_clients')->where('id', $id)->where('delivered_revision', '<=', $row->revision)
            ->update(['delivered_revision' => $row->revision, 'delivered_at' => now('UTC'), 'delivery_error' => null]);
        return true;
    }

    /** A restaurant hosted here needs no message: its name and subscription are written beside its files. */
    private function keepHere(object $row): bool
    {
        if ($row->hosted_ready_at === null) return false;
        try {
            app(HostedRestaurants::class)->refresh($row);
            (new ClientSubscription(\App\Support\HostedRestaurant::directory($row->code).'/app/private/client'))
                ->keep($row->status, $row->paid_until, (int) $row->grace_days, (int) $row->last_issued_at);
        } catch (\Throwable $failure) {
            report($failure);
            DB::table('erp_clients')->where('id', $row->id)->update(['delivery_error' => 'failed']);
            return false;
        }
        DB::table('erp_clients')->where('id', $row->id)->where('delivered_revision', '<=', $row->revision)
            ->update(['delivered_revision' => $row->revision, 'delivered_at' => now('UTC'), 'delivery_error' => null]);
        return true;
    }

    /** Sends every change that has not arrived yet. */
    public function deliverPending(): array
    {
        $result = ['delivered' => 0, 'waiting' => 0];
        foreach (DB::table('erp_clients')->whereColumn('delivered_revision', '<>', 'revision')->orderBy('id')->pluck('id') as $id)
            $result[$this->deliver((int) $id) ? 'delivered' : 'waiting']++;
        return $result;
    }

    private function change(int $id, int $actor, string $action, ?string $detail, \Closure $values): void
    {
        DB::transaction(function () use ($id, $actor, $action, $detail, $values) {
            $row = DB::table('erp_clients')->where('id', $id)->lockForUpdate()->first();
            abort_unless($row, 404);
            $new = $values($row);
            DB::table('erp_clients')->where('id', $id)->update($new + ['revision' => $row->revision + 1, 'updated_at' => now('UTC')]);
            $this->record($id, $actor, $action, $detail ?? ($new['paid_until'] ?? null));
        });
    }

    private function record(int $id, int $actor, string $action, ?string $detail = null): void
    {
        DB::table('erp_client_events')->insert(['client_id' => $id, 'actor_id' => $actor, 'action' => $action,
            'detail' => $detail, 'created_at' => now('UTC')]);
    }
}
