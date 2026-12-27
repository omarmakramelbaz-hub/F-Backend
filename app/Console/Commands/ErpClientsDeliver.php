<?php

namespace App\Console\Commands;

use App\Services\Clients\ClientRegistry;
use Illuminate\Console\Command;

class ErpClientsDeliver extends Command
{
    protected $signature = 'erp-clients:deliver';
    protected $description = 'Send every client the subscription changes that have not reached its copy yet';

    public function handle(ClientRegistry $clients): int
    {
        if (!$clients->ready()) return 0;
        $result = $clients->deliverPending();
        $this->line('delivered '.$result['delivered'].', waiting '.$result['waiting']);
        return 0;
    }
}
