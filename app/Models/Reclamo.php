<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Reclamo extends Model
{
    protected $fillable = [
        'cedula',
        'nombres',
        'apellidos',
        'email',
        'celular',
        'descripcion',
        'autorizacion',
        'status',
    ];

    protected $casts = [
        'autorizacion' => 'boolean',
    ];
}
