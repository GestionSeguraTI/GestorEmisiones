<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DesgravamenDetalle extends Model
{
    protected $table = 'desgravamen_detalle';
    protected $fillable = [
        'desgravamen_cabecera_id',
        'no_pago','dias_vista','capital','interes',
        'total_cuota','saldo_capital','valor_seguro','fecha_vencimiento',
    ];

    public function cabecera(): BelongsTo {
        return $this->belongsTo(DesgravamenCabecera::class, 'desgravamen_cabecera_id');
    }
}
