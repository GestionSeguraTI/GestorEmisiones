<?php

namespace App\Models\Vehicles;

use Illuminate\Database\Eloquent\Model;

class VehConcessionaire extends Model
{
    protected $table = 'veh_concessionaires';

    protected $fillable = [
        'name',
        'status',
    ];

    protected $casts = [
        'status' => 'boolean',
    ];
}
