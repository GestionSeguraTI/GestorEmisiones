<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class MasivoEndosoVencimientoNotification extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $targetMonth,
        public string $startDate,
        public string $endDate,
        public string $attachmentPath,
        public string $attachmentName,
        public int $total,
    ) {}

    public function build(): self
    {
        return $this
            ->subject("Endosos por caducar - {$this->targetMonth}")
            ->view('emails.masivo_endoso_vencimiento')
            ->with([
                'targetMonth' => $this->targetMonth,
                'startDate' => $this->startDate,
                'endDate' => $this->endDate,
                'total' => $this->total,
            ])
            ->attach($this->attachmentPath, [
                'as' => $this->attachmentName,
                'mime' => 'text/csv; charset=UTF-8',
            ]);
    }
}
