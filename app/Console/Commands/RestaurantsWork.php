<?php

namespace App\Console\Commands;

use App\Support\HostedRestaurant;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;

/** What a hosted restaurant's own schedule has due this minute, inside this one process instead of one for each. */
class RestaurantsWork extends Command
{
    protected $signature = 'restaurants:work';
    protected $description = 'Run what is due now for the restaurant this process works for';
    protected $hidden = true;

    public function handle(Schedule $schedule): int
    {
        if (!HostedRestaurant::active()) { $this->error('No restaurant is selected.'); return 1; }
        $failed = 0;
        foreach ($schedule->dueEvents(app()) as $event) {
            if (!$event->filtersPass(app()) || !preg_match('/artisan["\']?\s+(.+)\z/', (string) $event->command, $match)) continue;
            try { if (Artisan::call($match[1]) !== 0) $failed++; }
            catch (\Throwable $error) { report($error); $failed++; }
        }
        return $failed === 0 ? 0 : 1;
    }
}
