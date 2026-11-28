<?php

// app/Models/CaseGenericDetail.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CaseGenericDetail extends Model
{
    protected $table = 'case_generic_details';

    protected $fillable = [
        'case_id',
        'policy_number', 'insurer_id', 'coverage', 'claim_number',
        'insured_asset',
        'incident_at', 'incident_place', 'damage_description',
    ];

    protected $casts = ['incident_at' => 'datetime'];

    public function case()
    {
        return $this->belongsTo(CaseModel::class, 'case_id');
    }

    public function insurer()
    {
        return $this->belongsTo(Proveedor::class, 'insurer_id');
    }
}
