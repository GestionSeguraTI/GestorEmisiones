<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Produccion extends Model
{
    protected $table = 'produccion';

    protected $fillable = [
        'client_id',
        'cliente_codigo',
        'cliente',
        'numero_poliza_origen',
        'numero_factura',
        'numero_anexo',
        'poliza',
        'mov_unib',
        'tipo_movimiento',
        'fecha_emision',
        'fecha_vigencia_desde',
        'fecha_vigencia_hasta',
        'prima',
        'valor_comision',
        'valor_monto',
        'porcentaje_comision',
        'unidad',
        'area_codigo',
        'area',
        'vendedor_codigo',
        'vendedor_nombre',
    ];

    protected $casts = [
        'fecha_emision' => 'date',
        'fecha_vigencia_desde' => 'date',
        'fecha_vigencia_hasta' => 'date',
        'prima' => 'decimal:2',
        'valor_comision' => 'decimal:2',
        'valor_monto' => 'decimal:2',
        'porcentaje_comision' => 'decimal:4',
        'unidad' => 'integer',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(ProduccionDetalle::class, 'produccion_id');
    }
}
