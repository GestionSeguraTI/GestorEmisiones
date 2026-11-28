<?php

namespace App\Models\Product;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdmissionRight extends Model
{
    protected $table = 'pro_admission_rights';

    protected $fillable = ['pro_product_id', 'minimum_net_premium', 'maximum_net_premium', 'amount', 'status'];

    protected $casts = ['minimum_net_premium' => 'decimal:2', 'maximum_net_premium' => 'decimal:2', 'amount' => 'decimal:2', 'status' => 'boolean'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'pro_product_id');
    }
}
