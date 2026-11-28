<?php

namespace App\Models\Endosos;

use App\Models\Client;
use App\Models\Product\Product;
use App\Models\Ramo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EndosoContract extends Model
{
    public const SEND_PENDING = 'pendiente';
    public const SEND_SENT = 'enviado';
    public const SEND_ERROR = 'error';
    public const SEND_INCOMPLETE = 'incompleto';

    protected $table = 'endoso_contracts';

    protected $guarded = [];

    protected $casts = [
        'inicio_vigencia' => 'date',
        'fin_vigencia' => 'date',
        'endoso_inicio_vigencia' => 'date',
        'endoso_fin_vigencia' => 'date',
        'endoso_fecha_emision' => 'date',
        'endoso_fecha_factura' => 'date',
        'es_migrado' => 'boolean',
        'es_renovacion' => 'boolean',
        'last_sent_at' => 'datetime',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'cliente_id');
    }

    public function insured(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'asegurado_id');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'pagador_id');
    }

    public function ramo(): BelongsTo
    {
        return $this->belongsTo(Ramo::class, 'ramo_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(EndosoContractCommission::class, 'endoso_contract_id');
    }

    public function objects(): HasMany
    {
        return $this->hasMany(EndosoContractObject::class, 'endoso_contract_id');
    }

    public function installments(): HasMany
    {
        return $this->hasMany(EndosoContractInstallment::class, 'endoso_contract_id');
    }
}
