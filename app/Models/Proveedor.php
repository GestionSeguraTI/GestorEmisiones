<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Proveedor extends Model
{
    use HasFactory;
    use HasPublicId;

    protected $connection = 'core';

    protected $table = 'proveedores';

    public $timestamps = false;

    // Ajusta si tu columna se llama distinto (p. ej., 'nombre')
    protected $fillable = [
        'name',
        'ruc',
    ];

    /** Relaciones */
    public function vehicleDetails()
    {
        return $this->hasMany(CaseVehicleDetail::class, 'insurer_id');
    }
}
