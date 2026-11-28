<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\User;

class PaymentOrderLog extends Model
{
    protected $fillable = [
        'payment_order_id','user_id','event','from_status','to_status','comment','meta','ip','user_agent',
    ];

    protected $casts = [
        'meta' => 'array',
    ];

    public function paymentOrder(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
