<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Site\ChatMenu;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «منيو فسخانستا» goes to a customer by itself as soon as they write (even «السلام عليكم»):
 * once a day per chat, only for a fresh customer message (last 10 minutes) that is the chat's latest,
 * and never while an employee is talking to that customer (a reply from us in the last 3 hours).
 */
class ChatMenuAutoSend extends Command
{
    protected $signature = 'chat-menu:auto-send {--limit=20 : Chats to handle per run (1-50)}';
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

    /** Chats whose latest message is a customer's, written in the last 10 minutes, with no menu today and no reply from us lately. */
    private function candidates(string $channel, string $messages, int $limit): array
    {
        // Message rows are stamped in UTC; only the newest rows are looked at (primary key range, no full scan).
        $since = now('UTC')->subMinutes(10)->format('Y-m-d H:i:s');
        $floor = max(0, (int) DB::table($messages)->max('id') - 2000);
        $latest = DB::table($messages)->where('id', '>', $floor)->where('created_at', '>=', $since)
            ->selectRaw('conversation_id, MAX(id) AS last_id')->groupBy('conversation_id')->limit(200)->get();
        $ids = [];
        foreach ($latest as $row) {
            $last = DB::table($messages)->where('id', $row->last_id)->first(['direction']);
            if (!$last || $last->direction !== 'inbound') continue;
            $menuToday = DB::table('chat_menu_links')->where('channel', $channel)->where('conversation_id', $row->conversation_id)
                ->where('created_at', '>=', now()->subHours(24))->exists();
            if ($menuToday) continue;
            $talking = DB::table($messages)->where('conversation_id', $row->conversation_id)->where('direction', 'outbound')
                ->where('created_at', '>=', now('UTC')->subHours(3)->format('Y-m-d H:i:s'))->exists();
            if ($talking) continue;
            $ids[] = (int) $row->conversation_id;
            if (count($ids) >= $limit) break;
        }
        return $ids;
    }
}
