<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class WhatsAppConnectionAlert extends Mailable
{
    public string $kind;
    public array $state;

    public function __construct(string $kind, array $state)
    {
        $this->kind = $kind;
        $this->state = $state;
    }

    public function build()
    {
        return $this->subject($this->kind === 'recovered'
                ? 'رجع الواتساب يوصل للداشبورد'
                : 'تنبيه: الواتساب مش بيوصل للداشبورد')
            ->view('emails.whatsapp_connection');
    }
}
