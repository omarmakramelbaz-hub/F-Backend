<?php

namespace App\Console\Commands;

use App\Services\Dashboard\WhatsAppConnectionHealth;
use Illuminate\Console\Command;

class CheckWhatsAppConnection extends Command
{
    protected $signature = 'whatsapp:check-connection';
    protected $description = 'Check that the dashboard WhatsApp number is still connected and alert the Owner if not';

    public function handle(WhatsAppConnectionHealth $health): int
    {
        if (config('desktop_dashboard.local', false)) {
            $this->line('WHATSAPP_CONNECTION_CHECK_NOT_ENABLED');
            return 0;
        }
        $state = $health->check();
        $this->line('WHATSAPP_CONNECTION problem='.($state['problem'] ?? 'none')
            .' graph='.($state['graph_status'] ?? '-').' error='.($state['graph_error'] ?? '-')
            .' mail='.($state['mail'] ?? '-'));
        return 0;
    }
}
