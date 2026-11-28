<?php

namespace App\Models\General;

use Illuminate\Database\Eloquent\Model;

class GenOccupation extends Model
{
    protected $table = 'gen_occupations';

    protected $fillable = [
        'unidos_id',
        'description',
        'status',
    ];

    protected $casts = [
        'unidos_id' => 'integer',
        'status' => 'boolean',
    ];
}
