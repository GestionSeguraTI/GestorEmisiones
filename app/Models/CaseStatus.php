<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CaseStatus extends Model
{
    protected $table = 'case_statuses';

    protected $fillable = [
        'name',      // Ej: "Abierto", "En gestión", "Cerrado"
        'slug',      // Ej: "open", "in_progress", "closed"
        'order',     // para ordenar en el combo
        'is_final',  // boolean opcional, por si quieres marcar cerrado / terminal
    ];

    public $timestamps = false;
}
