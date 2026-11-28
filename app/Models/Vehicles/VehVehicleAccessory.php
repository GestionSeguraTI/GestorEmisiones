<?php

namespace App\Models\Vehicles;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehVehicleAccessory extends Model
{
    protected $table = 'veh_vehicle_accessories';

    protected $fillable = [
        'description',
        'value',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(VehVehicle::class, 'vehicle_id');
    }
}
