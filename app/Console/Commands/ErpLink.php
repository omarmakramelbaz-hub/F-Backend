<?php

namespace App\Console\Commands;

use App\Services\Clients\ClientSubscription;
use App\Support\Client;
use Illuminate\Console\Command;

class ErpLink extends Command
{
    protected $signature = 'erp:link';
    protected $description = 'Link this restaurant\'s copy to the main GO ERP dashboard with the code shown there';

    public function handle(ClientSubscription $subscription): int
    {
        if (Client::isHome()) { $this->error('This is the main site, not a client\'s copy.'); return 1; }
        try { $subscription->link(trim((string) $this->secret('Linking code'))); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) { $this->error('The code is not valid.'); return 1; }
        $this->info('Linked. The subscription arrives from the main dashboard within five minutes.');
        return 0;
    }
}
