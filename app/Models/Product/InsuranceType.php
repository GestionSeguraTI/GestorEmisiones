<?php

namespace App\Models\Product;

use App\Models\Ramo;
use App\Services\Products\ProductService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InsuranceType extends Model
{
    protected $table = 'pro_insurance_types';

    protected $fillable = ['ramo_id', 'name', 'slug', 'status'];

    protected $casts = ['status' => 'boolean'];

    public function ramo(): BelongsTo
    {
        $usesPublicReferences = app(ProductService::class)->usesPublicReferences($this->getConnectionName());

        return $this->belongsTo(
            Ramo::class,
            $usesPublicReferences ? 'ramo_public_id' : 'ramo_id',
            $usesPublicReferences ? 'public_id' : 'id',
        );
    }

    protected function newRelatedInstance($class)
    {
        $instance = parent::newRelatedInstance($class);
        if ($class === Ramo::class && app(ProductService::class)->usesPublicReferences($this->getConnectionName())) {
            $instance->setConnection('core');
        }

        return $instance;
    }

    public function insuredAmountRanges(): HasMany
    {
        return $this->hasMany(PlanInsuredAmountRange::class, 'pro_insurance_type_id');
    }

    public function deductibles(): HasMany
    {
        return $this->hasMany(PlanDeductible::class, 'pro_insurance_type_id');
    }
}
