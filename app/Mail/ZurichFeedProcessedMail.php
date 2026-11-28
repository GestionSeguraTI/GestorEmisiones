<?php

namespace App\Mail;

use App\Models\ZurichFeedBatch;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class ZurichFeedProcessedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public int $batchId) {}

    public function build()
    {
        $batch = ZurichFeedBatch::findOrFail($this->batchId);

        $email = $this->subject("Zurich - Archivo procesado (Batch #{$batch->id})")
            ->view('emails.zurich_processed', ['batch' => $batch]);

        if ($batch->result_path && Storage::exists($batch->result_path)) {
            $email->attach(Storage::path($batch->result_path), [
                'as' => "zurich_enriquecido_{$batch->id}.xlsx",
                'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        }

        return $email;
    }
}
