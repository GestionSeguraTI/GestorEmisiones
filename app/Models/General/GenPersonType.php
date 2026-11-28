<?php

namespace App\Models\General;

use Illuminate\Database\Eloquent\Model;

class GenPersonType extends Model
{
    public const NATURAL_UNIDOS_ID = 1;

    public const JURIDICA_UNIDOS_ID = 2;

    protected $table = 'gen_person_types';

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

    public function isNatural(): bool
    {
        return (int) $this->unidos_id === self::NATURAL_UNIDOS_ID;
    }

    public function isJuridica(): bool
    {
        return (int) $this->unidos_id === self::JURIDICA_UNIDOS_ID;
    }

    public static function naturalId(): ?int
    {
        return static::query()
            ->where('unidos_id', self::NATURAL_UNIDOS_ID)
            ->value('id');
    }

    public static function juridicaId(): ?int
    {
        return static::query()
            ->where('unidos_id', self::JURIDICA_UNIDOS_ID)
            ->value('id');
    }
}
