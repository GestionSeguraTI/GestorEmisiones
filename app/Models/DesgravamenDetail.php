<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DesgravamenDetail extends Model
{
    protected $fillable = [
        'head_id', 'identificacion', 'cuenta', 'nombre_archivo', 'anio', 'mes', 'no_pago', 'dias_vista',
        'capital', 'interes', 'total_cuota', 'saldo_capital', 'tasa_seguro', 'valor_seguro', 'desembolso',
        'fecha_vencimiento', 'sucursal', 'nombre_sucursal', 'oficina', 'nombre_oficina', 'grupo_producto', 'producto',
    ];

    protected $casts = [
        'anio' => 'integer',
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

    public function head()
    {
        return $this->belongsTo(DesgravamenHead::class, 'head_id');
    }
}
