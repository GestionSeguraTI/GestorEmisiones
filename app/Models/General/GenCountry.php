<?php

namespace App\Models\General;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GenCountry extends Model
{
    protected $table = 'gen_countries';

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

    public function provinces(): HasMany
    {
        return $this->hasMany(GenProvince::class, 'country_id');
    }
}
