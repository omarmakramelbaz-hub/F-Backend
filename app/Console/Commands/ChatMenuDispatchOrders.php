<?php

namespace App\Console\Commands;

use App\Services\Site\ChatMenuDispatch;
use Illuminate\Console\Command;

/** «إرسال المنيو»: send menu orders to their branch with no employee as soon as the customer confirms (see ChatMenuDispatch). */
class ChatMenuDispatchOrders extends Command
{
    protected $signature = 'chat-menu:dispatch-orders {--limit=30 : Menu orders to check per run (1-100)}';
    protected $description = 'Send menu-page orders to the branch automatically once the customer confirms on the page.';

    public function handle(ChatMenuDispatch $dispatch)
    {
        $limit = max(1, min(100, (int) $this->option('limit')));
        $metrics = $dispatch->run($limit);
        $this->line(json_encode($metrics));
        return ($metrics['errors'] ?? 0) > 0 ? 1 : 0;
    }
}
