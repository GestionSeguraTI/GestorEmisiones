<?php

namespace App\Models\CrediVehiculos;

use App\Models\Client;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationBeneficiary extends Model
{
    protected $table = 'cot_quotation_beneficiaries';

    protected $fillable = [
        'cot_quotation_id',
        'client_id',
        'participation_percentage',
        'kinship',
    ];

    protected function casts(): array
    {
        return ['participation_percentage' => 'decimal:2'];
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class, 'cot_quotation_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
