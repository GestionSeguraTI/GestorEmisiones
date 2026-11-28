<?php

namespace App\Models\General;

use Illuminate\Database\Eloquent\Model;

class GenPaymentMethod extends Model
{
    protected $table = 'gen_payment_methods';

    protected $fillable = [
        'slug',
        'unidos_id',
        'description',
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
