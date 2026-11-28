<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\PaymentOrder;

class InvoiceXmlDocument extends Model
{

    protected $fillable = [
        'payment_order_id','stage_file_id',
        'doc_type','access_key','estab','pto_emi','sequential','emission_date',
        'issuer_ruc','issuer_name','receiver_ruc','receiver_name',
        'subtotal','tax_total','withholding_total','total',
        'parse_status','parse_error','raw',
        'approved_payment_order_id','approved_at','approved_by',
        'ret_stage_file_id','ret_access_key','ret_emission_date','ret_withholding_total','ret_raw',
    ];

    protected $casts = [
        'raw' => 'array',
        'ret_raw' => 'array',
        'approved_at' => 'datetime',
        'sent_to_assistant_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'tax_total' => 'decimal:2',
        'withholding_total' => 'decimal:2',
        'total' => 'decimal:2',
        'approved_at' => 'datetime',
        'ret_withholding_total' => 'decimal:2',
        'ret_raw' => 'array',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceXmlItem::class);
    }
    
    public function paymentOrder(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class);
    }
    
    public function approvedPaymentOrder()
    {
        return $this->belongsTo(PaymentOrder::class, 'approved_payment_order_id');
    }
}
