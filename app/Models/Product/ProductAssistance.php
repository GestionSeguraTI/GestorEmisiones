<?php

namespace App\Models\Product;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductAssistance extends Model
{
    protected $table = 'pro_product_assistances';

    protected $fillable = [
        'pro_product_id',
        'parent_id',
        'type',
        'assistance',
        'display_value',
        'sort_order',
        'status',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'status' => 'boolean',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'pro_product_id');
    }

    public function values(): HasMany
    {
        return $this->hasMany(PlanAssistanceValue::class, 'pro_product_assistance_id');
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
