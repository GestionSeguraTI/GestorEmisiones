<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProduccionDetalle extends Model
{
    protected $table = 'produccion_detalle';

    protected $fillable = [
        'produccion_id',
        'poliza_interna',
        'renovacion',
        'anexo_interno',
        'item_vehiculo',
        'marca',
        'modelo',
        'anio_vehiculo',
        'placa',
        'color',
        'chasis',
        'motor',
    ];

    protected $casts = [
        'item_vehiculo' => 'integer',
        'anio_vehiculo' => 'integer',
    ];

    public function produccion(): BelongsTo
    {
        return $this->belongsTo(Produccion::class, 'produccion_id');
    }
}
