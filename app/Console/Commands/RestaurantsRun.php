<?php

namespace App\Console\Commands;

use App\Services\Clients\HostedRestaurants;
use App\Support\HostedRestaurant;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

/** Runs one artisan command for every restaurant hosted here, each in a process of its own. */
class RestaurantsRun extends Command
{
    protected $signature = 'restaurants:run {task : schedule (their every-minute work) or migrate (after an update of the program)}';
    protected $description = 'Run the scheduled work, or the database updates, of every hosted restaurant';

    private const TASKS = ['schedule' => [['restaurants:work'], 240], 'migrate' => [['migrate', '--force'], 900]];

    public function handle(HostedRestaurants $restaurants): int
    {
        $task = self::TASKS[$this->argument('task')] ?? null;
        if ($task === null) { $this->error('schedule or migrate.'); return 1; }
        if (HostedRestaurant::active()) { $this->error('This runs on the main site only.'); return 1; }
        $failed = 0;
        foreach ($restaurants->open() as $row) {
            if ($this->argument('task') === 'schedule' && $row->status === 'suspended') continue;
            $process = new Process([PHP_BINARY, 'artisan', ...$task[0]], base_path(), [HostedRestaurant::ENVIRONMENT => $row->code], null, $task[1]);
            try { $ok = $process->run() === 0; } catch (\Throwable $error) { report($error); $ok = false; }
            if (!$ok) $failed++;
            $this->line($row->code.': '.($ok ? 'done' : 'failed'));
            if (!$ok) $this->line(mb_substr($process->getErrorOutput().$process->getOutput(), -1500));
        }
        return $failed === 0 ? 0 : 1;
    }
}
