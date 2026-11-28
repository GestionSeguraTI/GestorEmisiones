<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentOrderStageFile extends Model
{
    protected $fillable = [
        'payment_order_id',
        'file_id',
        'stage',
        'type',
        'original_name',
        'disk',
        'path',
        'mime',
        'size',
        'version',
        'sha256',
        'uploaded_by',
    ];

    public function paymentOrder(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class);
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
