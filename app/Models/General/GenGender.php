<?php

namespace App\Models\General;

use Illuminate\Database\Eloquent\Model;

class GenGender extends Model
{
    protected $table = 'gen_genders';

    protected $fillable = [
        'description',
        'unidos_id',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => 'boolean',
        ];
    }
}
