<?php

namespace App\Models\Product;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanAssistanceValue extends Model
{
    protected $table = 'pro_plan_assistance_values';

    protected $fillable = [
        'pro_product_assistance_id',
        'pro_plan_id',
        'value_type',
        'display_value',
        'description',
        'amount',
        'min_value',
        'max_value',
        'boolean_value',
        'status',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'min_value' => 'decimal:2',
        'max_value' => 'decimal:2',
        'boolean_value' => 'boolean',
        'status' => 'boolean',
    ];

    public function assistance(): BelongsTo
    {
        return $this->belongsTo(ProductAssistance::class, 'pro_product_assistance_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'pro_plan_id');
    }
}
