<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CaseVehicleDetail extends Model
{
    protected $fillable = [
        'case_id', 'policy_number', 'insurer_id', 'coverage', 'claim_number',
        'plate', 'vin', 'brand', 'model', 'year', 'color',
        'incident_at', 'incident_place', 'damage_description',
    ];

    public function case()
    {
        return $this->belongsTo(CaseModel::class, 'case_id');
    }

    public function insurer()
    {
        return $this->belongsTo(Proveedor::class, 'insurer_id');
    }
}
