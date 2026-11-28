<?php

namespace App\Models\Product;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanCoverageValue extends Model
{
    protected $table = 'pro_plan_coverage_values';

    protected $fillable = [
        'pro_product_coverage_id',
        'pro_plan_id',
        'value_type',
        'display_value',
        'value',
        'amount',
        'min_value',
        'max_value',
        'boolean_value',
        'status',
    ];

    protected $casts = [
        'value' => 'decimal:2',
        'amount' => 'decimal:2',
        'min_value' => 'decimal:2',
        'max_value' => 'decimal:2',
        'boolean_value' => 'boolean',
        'status' => 'boolean',
    ];

    public function coverage(): BelongsTo
    {
        return $this->belongsTo(ProductCoverage::class, 'pro_product_coverage_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'pro_plan_id');
    }
}
