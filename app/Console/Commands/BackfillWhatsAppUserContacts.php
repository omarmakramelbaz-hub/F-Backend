<?php

namespace App\Console\Commands;

use App\Services\Dashboard\WhatsAppInboxAccess;
use App\Services\Dashboard\WhatsAppReplyService;
use App\Services\Dashboard\WhatsAppUserContacts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * One-time: chats that came in before user-ID contacts existed. A chat whose customer has no phone, only a WhatsApp
 * user ID (number hidden by a username), becomes a contact under the same rules as a new message (see
 * CustomerMessageEvents::inbound). It prints counts only, never names or IDs.
 */
class BackfillWhatsAppUserContacts extends Command
{
    protected $signature = 'crm:whatsapp-user-contacts-backfill';
    protected $description = 'Add WhatsApp chats known only by user ID (no phone) to the campaign contacts.';

    public function handle()
    {
        if (!WhatsAppUserContacts::ready()) { $this->error('crm_whatsapp_user_contacts is not migrated.'); return 1; }
        $contacts = new WhatsAppUserContacts(); $seen = 0; $added = 0;
        DB::table('whatsapp_inbox_conversations')->where('waba_id', \App\Support\WhatsAppNumber::waba())
            ->where('phone_number_id', \App\Support\WhatsAppNumber::phone())->orderBy('id')
            ->chunkById(500, function ($threads) use ($contacts, &$seen, &$added) {
                foreach ($threads as $thread) {
                    $seen++;
                    try { $customer = json_decode(Crypt::decryptString($thread->customer), true, 16, JSON_THROW_ON_ERROR); }
                    catch (\Throwable $error) { continue; }
                    if (!is_array($customer) || is_string($customer['phone'] ?? null)) continue;
                    $user = WhatsAppReplyService::bsuid($customer['user_id'] ?? null);
                    if ($user === null) continue;
                    if ($contacts->capture($user, $customer['name'] ?? null, false, $thread->last_message_at ?? null)) $added++;
                }
            });
        $this->line(json_encode(['chats' => $seen, 'user_id_contacts' => $added,
            'eligible' => WhatsAppUserContacts::eligible('marketing')->count()]));
        return 0;
    }
}
