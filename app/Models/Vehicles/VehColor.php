<?php

namespace App\Models\Vehicles;

use Illuminate\Database\Eloquent\Model;

class VehColor extends Model
{
    protected $table = 'veh_colors';

    protected $fillable = [
        'unidos_id',
        'description',
        'status',
    ];

    protected $casts = [
        'unidos_id' => 'integer',
        'status'    => 'boolean',
    ];
}
