<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class DesembolsoGeneral extends Model
{
    protected $table = 'desembolsos_general';

    public $timestamps = false;

    protected $fillable = [
        'nombre_archivo', 'anio', 'mes', 'sucursal', 'nombre_sucursal', 'oficina', 'nombre_oficina',
        'identificacion', 'nombre_cliente', 'cuenta', 'grupo_producto', 'producto', 'no_pago', 'dias_vista',
        'capital', 'interes', 'total_cuota', 'saldo_capital', 'tasa_seguro', 'valor_seguro', 'desembolso',
        'fecha_vencimiento',
    ];

    protected $casts = [
        'anio' => 'integer',
        'mes' => 'string',
        'no_pago' => 'integer',
        'dias_vista' => 'integer',
        'capital' => 'decimal:2',
        'interes' => 'decimal:2',
        'total_cuota' => 'decimal:2',
        'saldo_capital' => 'decimal:2',
        'tasa_seguro' => 'decimal:6',
        'valor_seguro' => 'decimal:2',
        'desembolso' => 'decimal:2',
        'fecha_vencimiento' => 'date',
    ];

    /** Scope por período (anio y mes "01".."12") */
    public function scopeForPeriod(Builder $q, int $anio, string $mes): Builder
    {
        return $q->where('anio', $anio)
            ->where('mes', str_pad($mes, 2, '0', STR_PAD_LEFT));
    }
}
