<?php

namespace App\Models\Crm;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CrmBusinessCategory extends Model
{
    protected $fillable = ['name', 'slug', 'sort_order', 'is_active', 'parent_id', 'is_group'];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
        'is_group' => 'boolean',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    public function scopeGroups(Builder $query): Builder
    {
        return $query->where('is_group', true);
    }

    public function scopeLeafCategories(Builder $query): Builder
    {
        return $query->where('is_group', false);
    }
}
