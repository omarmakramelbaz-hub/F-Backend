<?php

namespace App\Services\Dashboard;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp customers known only by their business-scoped user ID (a username hides the number). Same consent rules
 * as crm_customers: the owner's WhatsApp-contact policy for undecided contacts, and a refusal always wins.
 */
class WhatsAppUserContacts
{
    public const TABLE = 'crm_whatsapp_user_contacts';

    public static function ready(): bool
    {
        return Schema::hasTable(self::TABLE) && Schema::hasTable('crm_whatsapp_deliveries')
            && Schema::hasColumn('crm_whatsapp_deliveries', 'user_contact_id');
    }

    /** Input identity must come from a verified inbox message without a phone. */
    public function capture(string $userId, $name, bool $optOut = false, $when = null): ?object
    {
        if (WhatsAppReplyService::bsuid($userId) === null || !self::ready()) return null;
        $name = is_string($name) && preg_match('//u', $name) === 1 ? mb_substr(trim($name), 0, 100) : '';
        $when = $when ?? now('UTC');
        return DB::transaction(function () use ($userId, $name, $optOut, $when) {
            DB::table(self::TABLE)->insertOrIgnore(['user_id' => $userId, 'first_seen_at' => $when, 'last_seen_at' => $when,
                'created_at' => $when, 'updated_at' => $when]);
            $contact = DB::table(self::TABLE)->where('user_id', $userId)->lockForUpdate()->first();
            if (!$contact) throw new \RuntimeException('WHATSAPP_USER_CONTACT_NOT_PERSISTED');
            $changes = ['updated_at' => now('UTC')];
            if ($contact->last_seen_at === null || (string) $contact->last_seen_at < (string) $when) $changes['last_seen_at'] = $when;
            if (trim((string) ($contact->name ?? '')) === '' && $name !== '') $changes['name'] = $name;
            if ($optOut) {
                foreach (['service', 'marketing'] as $purpose) {
                    $changes[$purpose . '_consent'] = false; $changes[$purpose . '_consented_at'] = null;
                    $changes[$purpose . '_consent_evidence'] = 'whatsapp-inbound:opt-out'; $changes[$purpose . '_consented_by'] = null;
                }
                $changes['opted_out_at'] = now('UTC');
            } elseif (!app()->bound('owner.dashboard.runtime') && !config('desktop_dashboard.local', false)) {
                $changes += WhatsAppCustomerDirectory::consentDefaults((array) $contact, now('UTC')->format('Y-m-d H:i:s'));
            }
            DB::table(self::TABLE)->where('id', $contact->id)->update($changes);
            return DB::table(self::TABLE)->where('id', $contact->id)->first();
        }, 3);
    }

    /** The same person now writes from a visible number: campaigns go to that phone customer only. */
    public function link(string $userId, int $customerId): void
    {
        if (WhatsAppReplyService::bsuid($userId) === null || $customerId < 1 || !self::ready()) return;
        DB::table(self::TABLE)->where('user_id', $userId)->whereNull('customer_id')
            ->update(['customer_id' => $customerId, 'updated_at' => now('UTC')]);
    }

    public static function eligible(string $type)
    {
        return DB::table(self::TABLE)->whereNull('customer_id')->where($type . '_consent', true)
            ->whereNotNull($type . '_consented_at')->whereNull('opted_out_at');
    }
}
