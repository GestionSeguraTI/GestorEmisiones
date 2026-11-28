<?php

namespace App\Mail;

use App\Models\Reclamo;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ReclamoCreadoMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Reclamo $reclamo) {}

    public function build()
    {
        $r = $this->reclamo;

        return $this
            ->subject("RECLAMO: {$r->cedula} - {$r->nombres} {$r->apellidos}")
            ->view('emails.reclamos.creado', [
                'r' => $r,
            ]);
    }
}
