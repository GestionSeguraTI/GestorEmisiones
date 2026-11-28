<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class RefundRequestSettledNotification extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public object $refund) {}

    public function subjectLine(): string
    {
        return "Gestión Segura - Transferencia realizada - Ticket {$this->refund->id} - Operación {$this->refund->operation_number}";
    }

    public function bodyHtml(): string
    {
        return view()->file(
            resource_path('views/emails/desgravamen/refund_request_transfer.blade.php'),
            ['refund' => $this->refund]
        )->render();
    }

    public function build(): self
    {
        return $this
            ->subject($this->subjectLine())
            ->html($this->bodyHtml());
    }
}
