<?php

namespace App\Models\CrediVehiculos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationAmortization extends Model
{
    protected $table = 'cot_quotation_amortizations';

    protected $fillable = [
        'quotation_id', 'year_number', 'installment_number', 'payment_date', 'depreciation_id',
        'depreciation_factor', 'depreciation_percentage', 'insured_amount', 'net_rate',
        'base_net_premium', 'net_premium', 'farmer_insurance_amount', 'superintendency_amount',
        'admission_right_id', 'admission_right_amount', 'subtotal_before_vat', 'vat_rate',
        'vat_amount', 'total_premium', 'monthly_installment',
    ];

    protected $casts = [
        'payment_date' => 'date:Y-m-d', 'depreciation_factor' => 'decimal:8', 'depreciation_percentage' => 'decimal:5',
        'insured_amount' => 'decimal:2', 'net_rate' => 'decimal:4', 'base_net_premium' => 'decimal:2',
        'net_premium' => 'decimal:2', 'farmer_insurance_amount' => 'decimal:2', 'superintendency_amount' => 'decimal:2',
        'admission_right_amount' => 'decimal:2', 'subtotal_before_vat' => 'decimal:2', 'vat_rate' => 'decimal:5',
        'vat_amount' => 'decimal:2', 'total_premium' => 'decimal:2', 'monthly_installment' => 'decimal:2',
    ];

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class, 'quotation_id');
    }
}
