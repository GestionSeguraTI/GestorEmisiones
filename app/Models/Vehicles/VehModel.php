<?php

namespace App\Models\Vehicles;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehModel extends Model
{
    protected $table = 'veh_models';

    protected $fillable = [
        'brand_id',
        'unidos_id',
        'description',
        'short_description',
        'vehicle_type',
        'vehicle_class',
        'status',
    ];

    protected $casts = [
        'brand_id'  => 'integer',
        'unidos_id' => 'integer',
        'status'    => 'boolean',
    ];

    public function brand(): BelongsTo
    {
        return $this->belongsTo(VehBrand::class, 'brand_id');
    }
}
