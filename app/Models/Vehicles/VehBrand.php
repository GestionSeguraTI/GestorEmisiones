<?php

namespace App\Models\Vehicles;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VehBrand extends Model
{
    protected $table = 'veh_brands';

    protected $fillable = [
        'unidos_id',
        'description',
        'status',
    ];

    protected $casts = [
        'unidos_id' => 'integer',
        'status'    => 'boolean',
    ];

    public function models(): HasMany
    {
        return $this->hasMany(VehModel::class, 'brand_id');
    }
}
