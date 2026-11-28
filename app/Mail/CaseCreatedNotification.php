<?php

namespace App\Mail;

use App\Models\CaseModel;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class CaseCreatedNotification extends Mailable
{
    use Queueable, SerializesModels;

    public CaseModel $case;

    public string $bodyHtml;

    public function __construct(CaseModel $case, string $bodyHtml)
    {
        $this->case = $case;
        $this->bodyHtml = $bodyHtml;
    }

    public function build()
    {
        $subject = 'Registro de siniestro N.º '.$this->case->id;

        return $this
            ->subject($subject)
            ->html($this->bodyHtml); // 👈 se envía EXACTAMENTE lo que vino de email_body
    }
}
