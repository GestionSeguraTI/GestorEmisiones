<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RamoType extends Model
{
    use HasFactory;

    protected $table = 'ramo_types';

    protected $fillable = [
        'ramo_id',
        'name',
        'duration',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /*
     * Relaciones
     */

    // Cada tipo pertenece a un ramo (vehículos, hogar, etc.)
    public function ramo()
    {
        return $this->belongsTo(Ramo::class);
    }

    // Un tipo de ramo puede estar asociado a muchos casos
    public function cases()
    {
        return $this->hasMany(CaseModel::class, 'ramo_type_id');
    }
}
