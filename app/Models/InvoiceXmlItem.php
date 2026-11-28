<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvoiceXmlItem extends Model
{
    protected $fillable = [
        'invoice_xml_document_id',
        'code','description','quantity','unit_price','discount','subtotal','tax','total','meta',
    ];

    protected $casts = [
        'meta' => 'array',
        'quantity' => 'decimal:4',
        'unit_price' => 'decimal:6',
        'discount' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'tax' => 'decimal:2',
        'total' => 'decimal:2',
    ];
}
