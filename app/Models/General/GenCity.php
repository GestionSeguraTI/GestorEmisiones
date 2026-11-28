<?php

namespace App\Models\General;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GenCity extends Model
{
    protected $table = 'gen_cities';

    protected $fillable = [
        'province_id',
        'description',
        'unidos_id',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'province_id' => 'integer',
            'unidos_id' => 'integer',
            'status' => 'boolean',
        ];
    }

    public function province(): BelongsTo
    {
        return $this->belongsTo(GenProvince::class, 'province_id');
    }
}
