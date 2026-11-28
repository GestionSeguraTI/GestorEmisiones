<?php

namespace App\Models\CrediVehiculos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationInsurabilityDetail extends Model
{
    protected $table = 'cot_quotation_insurability_details';

    protected $fillable = [
        'cot_quotation_id',
        'condition_description',
        'doctor_name',
        'diagnosis_date',
    ];

    protected function casts(): array
    {
        return ['diagnosis_date' => 'date:Y-m-d'];
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class, 'cot_quotation_id');
    }
}
