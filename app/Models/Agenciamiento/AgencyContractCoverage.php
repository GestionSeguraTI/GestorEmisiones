<?php

namespace App\Models\Agenciamiento;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\Ramo;

/**
 * Detalle de comisiones por subramo (hijo de ramos).
 * La columna/tabla conserva el nombre "coverages" por nomenclatura funcional,
 * pero la FK es ramo_id -> ramos.id (no agency_coverages).
 */
class AgencyContractCoverage extends Model
{
    protected $table = 'agency_contract_coverages';

    protected $fillable = [
        'agency_contract_id',
        'ramo_id',
        'agreement_pct',
        'new_business_pct',
        'renewal_pct',
    ];

    protected $casts = [
        'agreement_pct'    => 'decimal:4',
        'new_business_pct' => 'decimal:4',
        'renewal_pct'      => 'decimal:4',
    ];

    public function contract(): BelongsTo
    {
        return $this->belongsTo(AgencyContract::class, 'agency_contract_id');
    }

    public function ramo(): BelongsTo
    {
        return $this->belongsTo(Ramo::class, 'ramo_id');
    }
}
