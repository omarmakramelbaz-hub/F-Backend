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
            if (is_string($code) && $code !== '') HostedRestaurant::select($app, $code);
            return;
        }
        $code = $app->bound('request') ? HostedRestaurant::fromRequest($app['request']) : null;
        if ($code === null || HostedRestaurant::profile($code) === null) return;
        HostedRestaurant::select($app, $code);
        HostedRestaurant::visit($app, $app['request']);
    }
}
