<?php

namespace App\Models\CrediVehiculos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationPayment extends Model
{
    protected $connection = 'mysql';

    protected $table = 'cot_quotation_payments';

    protected $fillable = [
        'quotation_id', 'payment_file_id', 'payment_file_detail_id', 'due_date',
        'amount', 'account_type', 'account_number', 'external_item_id',
    ];

    protected $casts = [
        'due_date' => 'date:Y-m-d',
        'amount' => 'decimal:2',
    ];

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class, 'quotation_id');
    }

    public function paymentFile(): BelongsTo
    {
        return $this->belongsTo(QuotationPaymentFile::class, 'payment_file_id');
    }

    public function detail(): BelongsTo
    {
        return $this->belongsTo(QuotationPaymentFileDetail::class, 'payment_file_detail_id');
    }
}
