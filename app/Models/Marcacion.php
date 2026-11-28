<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Marcacion extends Model
{
    use HasFactory;
    protected $table = 'marcaciones';
    protected $fillable = [
        'usuarioId',
        'regionalId',
        'agency_visit_id',
        'latitudMarca',
        'longitudMarca',
        'latitudRegional',
        'longitudRegional',
        'fecha',
        'hora_entrada1',
        'hora_salida1',
        'observacion',
        'hora_entrada2',
        'hora_salida2',
        'hora_entrada3',
        'hora_salida3',
        'hora_entrada4',
        'hora_salida4',
    ];

    public function usuario()
    {
        return $this->belongsTo(User::class, 'usuarioId');
    }

    public function agencyVisit()
    {
        return $this->belongsTo(AgencyVisit::class);
    }
}
