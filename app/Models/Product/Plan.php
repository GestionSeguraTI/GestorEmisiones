<?php

namespace App\Models\Product;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    protected $connection = 'core';

    protected $table = 'pro_plans';

    protected $fillable = [
        'pro_product_id',
        'name',
        'description',
        'net_monthly_premium',
        'total_monthly_premium',
        'other_charges_without_vat',
        'other_charges_with_vat',
        'sort_order',
        'status',
    ];

    protected $casts = [
        'net_monthly_premium' => 'decimal:2',
        'total_monthly_premium' => 'decimal:2',
        'other_charges_without_vat' => 'decimal:2',
        'other_charges_with_vat' => 'decimal:2',
        'sort_order' => 'integer',
        'status' => 'boolean',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'pro_product_id');
    }

    public function coverageValues(): HasMany
    {
        return $this->hasMany(PlanCoverageValue::class, 'pro_plan_id');
    }

    public function assistanceValues(): HasMany
    {
        return $this->hasMany(PlanAssistanceValue::class, 'pro_plan_id');
    }

    public function insuredAmountRanges(): HasMany
    {
        return $this->hasMany(PlanInsuredAmountRange::class, 'pro_plan_id')->orderBy('sort_order');
    }

    public function deductibles(): HasMany
    {
        return $this->hasMany(PlanDeductible::class, 'pro_plan_id')->orderBy('sort_order');
    }
}
