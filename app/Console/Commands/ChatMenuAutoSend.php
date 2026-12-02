<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Site\ChatMenu;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «منيو فسخانستا» goes to a customer by itself as soon as they write any text (even «السلام عليكم»):
 * only for a fresh customer text (last 10 minutes) that is the chat's latest, and only when the chat has been
 * quiet on our side for the gap (default 2 hours): no menu link and no reply from us in that time. So a customer
 * who ordered gets the menu again when they write 2 hours after the order's confirmation.
 */
class ChatMenuAutoSend extends Command
{
    protected $signature = 'chat-menu:auto-send {--limit=5 : Chats to handle per run (1-50)} {--dry-run : List the chats without sending}';
    protected $description = 'Send the menu message to customers who just wrote and had no menu today.';

    private const TABLES = ['whatsapp' => ['whatsapp_inbox_conversations', 'whatsapp_inbox_messages'],
        'meta' => ['meta_inbox_conversations', 'meta_inbox_messages']];

    public function handle(ChatMenu $menu)
    {
        $limit = max(1, min(50, (int) $this->option('limit')));
        if (!Schema::hasTable('chat_menu_links')) { $this->line('{"disabled":"NO_TABLE"}'); return 0; }
        $actor = User::withoutGlobalScopes()->find((int) config('chat_menu.auto_actor_id', 1));
        if (!$actor) { $this->line('{"disabled":"NO_ACTOR"}'); return 0; }
        $metrics = ['sent' => 0, 'skipped' => 0, 'errors' => 0];
        foreach (self::TABLES as $channel => [$conversations, $messages]) {
            if (!Schema::hasTable($conversations) || !Schema::hasTable($messages)) continue;
            foreach ($this->candidates($channel, $messages, $limit) as $conversation) {
                if ($this->option('dry-run')) { $this->line($channel.' '.$conversation); continue; }
                try {
                    $menu->create($actor, $channel, (int) $conversation);
                    $metrics['sent']++;
                } catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) {
                    $metrics['skipped']++; // reply window closed, account not connected …
                } catch (\Throwable $error) {
                    report($error); $metrics['errors']++;
                }
            }
        }
        $this->line(json_encode($metrics));
        return $metrics['errors'] > 0 ? 1 : 0;
    }

    /** Chats whose latest message is a customer's text, written in the last 10 minutes, with no menu and no reply from us within the gap. */
    private function candidates(string $channel, string $messages, int $limit): array
    {
        $gap = max(10, (int) config('chat_menu.auto_send_gap_minutes', 120));
        // sent_at is when the customer really wrote (UTC). created_at is only when the row was stored, and old
        // history re-imported today has a fresh created_at: it must never count as a new message.
        $since = now('UTC')->subMinutes(10)->format('Y-m-d H:i:s');
        $floor = max(0, (int) DB::table($messages)->max('id') - 2000);
        $latest = DB::table($messages)->where('id', '>', $floor)->where('sent_at', '>=', $since)
            ->where('direction', 'inbound')->distinct()->limit(200)->pluck('conversation_id');
        $ids = [];
        foreach ($latest as $conversation) {
            $row = (object) ['conversation_id' => $conversation];
            $last = DB::table($messages)->where('conversation_id', $conversation)->orderByDesc('sent_at')->orderByDesc('id')
                ->first(['direction', 'sent_at', 'type']);
            if (!$last || $last->direction !== 'inbound' || $last->sent_at < $since || $last->type !== 'text') continue;
            // Menu links keep the app's (Cairo) time; messages keep UTC.
            $menuRecently = DB::table('chat_menu_links')->where('channel', $channel)->where('conversation_id', $row->conversation_id)
                ->where('created_at', '>=', now()->subMinutes($gap))->exists();
            if ($menuRecently) continue;
            $talking = DB::table($messages)->where('conversation_id', $row->conversation_id)->where('direction', 'outbound')
                ->where('sent_at', '>=', now('UTC')->subMinutes($gap)->format('Y-m-d H:i:s'))->exists();
            if ($talking) continue;
            $ids[] = (int) $row->conversation_id;
            if (count($ids) >= $limit) break;
        }
        return $ids;
    }
}
