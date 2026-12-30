<?php

namespace App\Console\Commands;

use App\Services\Clients\ClientRegistry;
use App\Services\Clients\HostedRestaurants;
use Illuminate\Console\Command;

/** The server's own job (deploy/restaurant-domains.sh) says here what became of a restaurant's domain. */
class RestaurantDomain extends Command
{
    protected $signature = 'restaurants:domain {domain} {state : ready, dns, ipv6, certificate or server}';
    protected $description = 'Record whether a hosted restaurant\'s own domain works';

    public function handle(ClientRegistry $clients): int
    {
        if (!HostedRestaurants::ready() || !in_array($this->argument('state'), ['ready', 'dns', 'ipv6', 'certificate', 'server'], true)) return 1;
        return $clients->domainState((string) $this->argument('domain'), $this->argument('state')) ? 0 : 1;
    }
}
