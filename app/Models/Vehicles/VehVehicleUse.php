<?php

namespace App\Models\Vehicles;

use Illuminate\Database\Eloquent\Model;

class VehVehicleUse extends Model
{
    protected $table = 'veh_vehicle_uses';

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
