<?php

// app/Models/NcCompania.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NcCompania extends Model
{
    protected $table = 'nc_compania';

    protected $fillable = [
        'poliza', 'endoso', 'factura', 'ticket', 'contratante', 'asegurado',
        'fecha_emision', 'vigencia_desde', 'vigencia_hasta', 'prima', 'total_nc', 'pje_iva',
        'suma_aseg', 'imp_comis_me', 'tipo_endoso', 'tipo_endoso_2', 'motivo_endoso',
        'provincia', 'ciudad', 'direccion', 'mail', 'si_no_vinculado', 'nro_aseg_ciruc',
        'source_file', 'uploaded_by',
    ];

    protected $casts = [
        'fecha_emision' => 'date', 'vigencia_desde' => 'date', 'vigencia_hasta' => 'date',
        'prima' => 'decimal:2', 'total_nc' => 'decimal:2', 'pje_iva' => 'decimal:2',
        'suma_aseg' => 'decimal:2', 'imp_comis_me' => 'decimal:2',
    ];
}
