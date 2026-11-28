<?php

namespace App\Models\General;

use Illuminate\Database\Eloquent\Model;

class GenMaritalStatus extends Model
{
    protected $table = 'gen_marital_statuses';

    protected $fillable = [
        'description',
        'unidos_id',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'unidos_id' => 'integer',
            'status' => 'boolean',
        ];
    }
}
