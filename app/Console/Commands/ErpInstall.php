<?php

namespace App\Console\Commands;

use App\Services\Clients\BlankCopy;
use App\Support\Client;
use Illuminate\Console\Command;

class ErpInstall extends Command
{
    protected $signature = 'erp:install';
    protected $description = 'Prepare an empty database for a new restaurant and create its owner account';

    public function handle(BlankCopy $copy): int
    {
        $refusal = $copy->refusal();
        if ($refusal !== null) { $this->error($refusal); return 1; }
        $this->line('Restaurant: '.Client::name('en').' ('.Client::code().')');
        $name = trim((string) $this->ask('Owner name'));
        $email = trim((string) $this->ask('Owner email'));
        // Asked without showing it, and never taken as an option: options stay in the server's command history.
        $password = (string) $this->secret('Owner password (10 characters or more)');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) { $this->error('Name or email is not valid.'); return 1; }
        if (mb_strlen($password) < 10) { $this->error('The password is too short.'); return 1; }
        if (!hash_equals($password, (string) $this->secret('Repeat the password'))) { $this->error('The passwords do not match.'); return 1; }
        $copy->install($name, $email, $password);
        $this->info('Ready. The owner can sign in at '.url('admin/login'));
        return 0;
    }
}
