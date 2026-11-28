<?php

namespace App\Models\General;

use Illuminate\Database\Eloquent\Model;

class GenRamoType extends Model
{
    protected $table = 'gen_ramo_types';

    protected $fillable = [
        'description',
        'unidos_id',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'unidos_id' => 'integer',
            'status'    => 'boolean',
        ];
    }
}
