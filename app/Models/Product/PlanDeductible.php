<?php

namespace App\Models\Product;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlanDeductible extends Model
{
    protected $table = 'pro_plan_deductibles';

    protected $fillable = [
        'pro_plan_id', 'pro_insurance_type_id', 'node_type', 'parent_id', 'event', 'display_value',
        'claim_percentage', 'insured_value_percentage', 'minimum_amount',
        'calculation_rule', 'sort_order', 'status',
    ];

    protected $casts = [
        'claim_percentage' => 'decimal:4', 'insured_value_percentage' => 'decimal:4',
        'minimum_amount' => 'decimal:2', 'sort_order' => 'integer', 'status' => 'boolean',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'pro_plan_id');
    }

    public function insuranceType(): BelongsTo
    {
        return $this->belongsTo(InsuranceType::class, 'pro_insurance_type_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order');
    }
}
