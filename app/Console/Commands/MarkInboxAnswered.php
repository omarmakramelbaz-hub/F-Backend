<?php

namespace App\Console\Commands;

use App\Services\Dashboard\MetaInboxReadState;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A chat we answered is read for every employee, whoever answered and from whatever device: the dashboard, the
 * WhatsApp Business app or Business Suite (their replies arrive as outbound echoes). Each answered chat gets one
 * shared marker (actor 0) up to the last customer message sent before our latest reply, so counting unread stays
 * a plain join. sent_at is each message's real time; ids only say when a row was stored.
 */
class MarkInboxAnswered extends Command
{
    protected $signature = 'inbox:mark-answered {--all : Every chat, not only those answered in the last 30 minutes}';
    protected $description = 'Mark customer messages that we answered afterwards as read for everyone.';

    private const CHANNELS = ['whatsapp' => ['whatsapp_inbox_messages', 'whatsapp_inbox_reads'],
        'meta' => ['meta_inbox_messages', 'meta_inbox_reads']];

    public function handle()
    {
        $metrics = [];
        foreach (self::CHANNELS as $channel => [$messages, $reads]) {
            if (!Schema::hasTable($messages) || !Schema::hasTable($reads)) continue;
            $marked = 0;
            foreach (array_chunk($this->answered($messages), 500) as $chunk) $marked += $this->mark($messages, $reads, $chunk);
            $metrics[$channel] = $marked;
        }
        $this->line(json_encode($metrics));
        return 0;
    }

    /** Chats with a reply from us: all of them, or those answered lately (newest rows only, so a run stays light). */
    private function answered(string $messages): array
    {
        $query = DB::table($messages)->where('direction', 'outbound');
        if (!$this->option('all')) {
            $floor = max(0, (int) DB::table($messages)->max('id') - 3000);
            $query->where('id', '>', $floor)->where('sent_at', '>=', now('UTC')->subMinutes(30)->format('Y-m-d H:i:s'));
        }
        return $query->distinct()->pluck('conversation_id')->map(fn ($id) => (int) $id)->all();
    }

    private function mark(string $messages, string $reads, array $conversations): int
    {
        $in = implode(',', array_map('intval', $conversations));
        $now = now('UTC')->format('Y-m-d H:i:s');
        // The marker only moves forward: a later customer message stays unread until we answer it too.
        return DB::affectingStatement(
            "INSERT INTO {$reads} (actor_id, conversation_id, seen_message_id, created_at, updated_at)
             SELECT ?, i.conversation_id, MAX(i.id), ?, ?
             FROM {$messages} i
             JOIN (SELECT conversation_id, MAX(sent_at) AS last_reply FROM {$messages}
                   WHERE direction = 'outbound' AND conversation_id IN ({$in}) GROUP BY conversation_id) o
               ON o.conversation_id = i.conversation_id
             WHERE i.direction = 'inbound' AND i.conversation_id IN ({$in}) AND i.sent_at <= o.last_reply
             GROUP BY i.conversation_id
             ON DUPLICATE KEY UPDATE updated_at = IF(VALUES(seen_message_id) > seen_message_id, VALUES(updated_at), updated_at),
               seen_message_id = GREATEST(seen_message_id, VALUES(seen_message_id))",
            [MetaInboxReadState::ANSWERED, $now, $now]);
    }
}
