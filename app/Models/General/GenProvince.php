<?php

namespace App\Models\General;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GenProvince extends Model
{
    protected $table = 'gen_provinces';

    protected $fillable = [
        'country_id',
        'description',
        'unidos_id',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'country_id' => 'integer',
            'unidos_id' => 'integer',
            'status' => 'boolean',
        ];
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(GenCountry::class, 'country_id');
    }

    public function cities(): HasMany
    {
        return $this->hasMany(GenCity::class, 'province_id');
    }
}
