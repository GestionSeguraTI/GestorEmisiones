<?php

namespace App\Events;

use App\Models\PaymentOrder;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PaymentOrderStatusChanged
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public PaymentOrder $paymentOrder,
        public string $from,
        public string $to,
        public ?int $userId
    ) {}
}
