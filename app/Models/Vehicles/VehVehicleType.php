<?php

namespace App\Models\Vehicles;

use Illuminate\Database\Eloquent\Model;

class VehVehicleType extends Model
{
    protected $table = 'veh_vehicle_types';

    protected $fillable = [
        'unidos_id',
        'description',
        'status',
    ];

    protected $casts = [
        'unidos_id' => 'integer',
        'status'    => 'boolean',
    ];
}
