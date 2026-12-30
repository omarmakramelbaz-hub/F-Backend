<?php

namespace App\Http\Bootstrap;

use App\Support\HostedRestaurant;
use Illuminate\Contracts\Foundation\Application;

/** Right after the configuration is read and before any service starts: whose database and files this process uses. */
class SelectRestaurant
{
    public function bootstrap(Application $app): void
    {
        if ($app->runningInConsole()) {
            $code = getenv(HostedRestaurant::ENVIRONMENT);
            // A wrong name stops the command: it must never fall back to Fasakhansta's own database.
            if (is_string($code) && $code !== '') {
                HostedRestaurant::select($app, $code);
                // The links it sends to customers carry the restaurant's own domain, once that works.
                $profile = HostedRestaurant::profile($code);
                if (($profile['domain_live'] ?? false) && isset($profile['domain'])) HostedRestaurant::useDomain($app, $profile['domain']);
            }
            return;
        }
        if ($app->bound('request') && ($domain = HostedRestaurant::fromDomain($app['request'])) !== null) {
            HostedRestaurant::select($app, $domain[0]);
            HostedRestaurant::useDomain($app, $domain[1]);
            return;
        }
        $code = $app->bound('request') ? HostedRestaurant::fromRequest($app['request']) : null;
        if ($code === null || HostedRestaurant::profile($code) === null) return;
        HostedRestaurant::select($app, $code);
        HostedRestaurant::visit($app, $app['request']);
    }
}
