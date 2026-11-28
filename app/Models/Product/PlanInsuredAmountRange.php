<?php

namespace App\Models\Product;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlanInsuredAmountRange extends Model
{
    protected $table = 'pro_plan_insured_amount_ranges';

    protected $fillable = [
        'pro_plan_id', 'pro_insurance_type_id', 'node_type', 'parent_id', 'display_value', 'min_amount',
        'max_amount', 'net_rate', 'sort_order', 'status',
    ];

    protected $casts = [
        'min_amount' => 'decimal:2', 'max_amount' => 'decimal:2',
        'net_rate' => 'decimal:4', 'sort_order' => 'integer', 'status' => 'boolean',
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
