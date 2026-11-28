<?php

namespace App\Models\Vehicles;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehAnnualDepreciation extends Model
{
    protected $table = 'veh_annual_depreciations';

    protected $fillable = ['vehicle_state_id', 'year_number', 'factor', 'percentage', 'status'];

    protected $casts = ['factor' => 'decimal:8', 'percentage' => 'decimal:5', 'status' => 'boolean'];

    public function vehicleState(): BelongsTo
    {
        return $this->belongsTo(VehVehicleState::class, 'vehicle_state_id');
    }
}
