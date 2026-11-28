<?php

namespace App\Models\Vehicles;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VehVehicleState extends Model
{
    protected $table = 'veh_vehicle_states';

    protected $fillable = ['unidos_id', 'description', 'status'];

    protected $casts = ['unidos_id' => 'integer', 'status' => 'boolean'];

    public function depreciations(): HasMany
    {
        return $this->hasMany(VehAnnualDepreciation::class, 'vehicle_state_id');
    }
}
