<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DesgravamenHead extends Model
{
    protected $fillable = [
        'identificacion', 'cuenta', 'nombre_cliente', 'sucursal', 'nombre_sucursal', 'oficina', 'nombre_oficina',
        'grupo_producto', 'producto', 'anio_min', 'anio_max', 'fecha_vencimiento_max',
        'total_capital', 'total_valor_seguro', 'cuotas_count', 'first_seen_file', 'last_seen_file',
    ];

    protected $casts = [
        'anio_min' => 'integer',
        'anio_max' => 'integer',
        'fecha_vencimiento_max' => 'date',
        'total_capital' => 'decimal:2',
        'total_valor_seguro' => 'decimal:2',
        'cuotas_count' => 'integer',
    ];

    public function details()
    {
        return $this->hasMany(DesgravamenDetail::class, 'head_id');
    }
}
