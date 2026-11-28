<?php

namespace App\Models\CrediVehiculos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationPaymentFileDetail extends Model
{
    protected $connection = 'mysql';

    protected $table = 'cot_quotation_payment_file_details';

    protected $fillable = [
        'payment_file_id', 'line_number', 'quotation_id', 'external_item_id',
        'identification', 'account_type', 'account_number', 'amount', 'currency',
        'response_status', 'response_message', 'row_result', 'raw_payload', 'processed_at',
    ];

    protected $casts = [
        'line_number' => 'integer',
        'amount' => 'decimal:2',
        'raw_payload' => 'array',
        'processed_at' => 'datetime',
    ];

    public function paymentFile(): BelongsTo
    {
        return $this->belongsTo(QuotationPaymentFile::class, 'payment_file_id');
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class, 'quotation_id');
    }
}
