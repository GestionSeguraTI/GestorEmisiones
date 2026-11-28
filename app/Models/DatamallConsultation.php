<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DatamallConsultation extends Model
{
    protected $fillable = [
        'cedula',
        'response_json',
        'ok',
        'error_message',
        'consulted_at',
    ];

    protected $casts = [
        'response_json' => 'array',
        'ok' => 'boolean',
        'consulted_at' => 'datetime',
    ];

    public static function lastOkForCedula(string $cedula): ?self
    {
        return self::where('cedula', $cedula)
            ->where('ok', true)
            ->orderByDesc('consulted_at')
            ->first();
    }

    public static function lastOkForCedulaRecent(string $cedula, \DateTimeInterface $minConsultedAt): ?self
    {
        return self::where('cedula', $cedula)
            ->where('ok', true)
            ->where('consulted_at', '>=', $minConsultedAt)
            ->orderByDesc('consulted_at')
            ->first();
    }

}
