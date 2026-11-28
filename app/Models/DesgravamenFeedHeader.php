<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DesgravamenFeedHeader extends Model
{
    protected $table = 'desgravamen_feed_headers';

    protected $fillable = [
        'identificacion',
        'nombre_cliente',
        'sucursal',
        'nombre_sucursal',
        'oficina',
        'nombre_oficina',
        'cuenta',
        'grupo_producto',
        'tipo_cartera',
        'producto',
        'numero_pagos',
        'capital',
        'tasa_seguro',
        'seguro',
        'desembolso',
        'vencimiento',
    ];

    protected $casts = [
        'numero_pagos' => 'integer',

        'capital' => 'decimal:2',
        'seguro' => 'decimal:2',
        'tasa_seguro' => 'decimal:4',

        'desembolso' => 'date',
        'vencimiento' => 'date',
    ];
}