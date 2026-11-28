<?php

namespace App\Models\Vehicles;

use App\Models\General\GenCity;
use App\Models\General\GenProvince;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VehVehicle extends Model
{
    protected $table = 'veh_vehicles';

    protected $fillable = [
        'brand_id',
        'model_id',
        'province_id',
        'city_id',
        'chassis',
        'cpn_ramv',
        'engine',
        'plate',
        'year',
        'commercial_value',
        'color_id',
        'vehicle_type_id',
        'vehicle_use_id',
        'is_new',
        'vehicle_state_id',
        'requires_device',
        'reference',
    ];

    protected $casts = [
        'brand_id'         => 'integer',
        'model_id'         => 'integer',
        'province_id'      => 'integer',
        'city_id'          => 'integer',
        'color_id'         => 'integer',
        'vehicle_type_id'  => 'integer',
        'vehicle_use_id'   => 'integer',
        'year'             => 'integer',
        'commercial_value' => 'decimal:2',
        'is_new'           => 'boolean',
        'requires_device'  => 'boolean',
    ];

    public function brand(): BelongsTo
    {
        return $this->belongsTo(VehBrand::class, 'brand_id');
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(VehModel::class, 'model_id');
    }

    public function province(): BelongsTo
    {
        return $this->belongsTo(
            GenProvince::class,
            'province_id'
        );
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(
            GenCity::class,
            'city_id'
        );
    }

    public function color(): BelongsTo
    {
        return $this->belongsTo(VehColor::class, 'color_id');
    }

    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(
            VehVehicleType::class,
            'vehicle_type_id'
        );
    }

    public function vehicleUse(): BelongsTo
    {
        return $this->belongsTo(
            VehVehicleUse::class,
            'vehicle_use_id'
        );
    }

    public function accessories(): HasMany
    {
        return $this->hasMany(VehVehicleAccessory::class, 'vehicle_id');
    }

    public function vehicleState(): BelongsTo
    {
        return $this->belongsTo(VehVehicleState::class, 'vehicle_state_id');
    }
}
