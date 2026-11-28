<?php

namespace App\Jobs;

use App\Models\PaymentOrder;
use App\Services\TeamsNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class NotifyTeamsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public string $channelKey,
        public int $paymentOrderId,
        public string $message
    ) {}

    public function handle(TeamsNotifier $notifier): void
    {
        // valida existencia
        PaymentOrder::findOrFail($this->paymentOrderId);

        $notifier->notify($this->channelKey, $this->message);
    }
}
