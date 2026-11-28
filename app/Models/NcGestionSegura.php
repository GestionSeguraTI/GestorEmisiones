<?php

// app/Models/NcGestionSegura.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NcGestionSegura extends Model
{
    protected $table = 'nc_gestionsegura';

    protected $fillable = [
        'sucursal', 'ticket', 'cedula', 'nombre_cliente', 'ejecutivo_banco_solicitante',
        'nro_operacion', 'fecha_req_ba_gs', 'fecha_req_gs_ba', 'valor_liquidacion',
        'status', 'fecha_entrega_negativa', 'observaciones_gs', 'source_file', 'uploaded_by',
    ];

    protected $casts = [
        'fecha_req_ba_gs' => 'date', 'fecha_req_gs_ba' => 'date',
        'valor_liquidacion' => 'decimal:2', 'fecha_entrega_negativa' => 'date',
    ];
}
