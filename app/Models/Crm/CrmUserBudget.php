<?php

namespace App\Models\Crm;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmUserBudget extends Model
{
    public const MONTHS = [
        'enero',
        'febrero',
        'marzo',
        'abril',
        'mayo',
        'junio',
        'julio',
        'agosto',
        'septiembre',
        'octubre',
        'noviembre',
        'diciembre',
    ];

    protected $fillable = [
        'user_id',
        'year',
        'enero',
        'febrero',
        'marzo',
        'abril',
        'mayo',
        'junio',
        'julio',
        'agosto',
        'septiembre',
        'octubre',
        'noviembre',
        'diciembre',
    ];

    protected $casts = [
        'year' => 'integer',
        'enero' => 'decimal:2',
        'febrero' => 'decimal:2',
        'marzo' => 'decimal:2',
        'abril' => 'decimal:2',
        'mayo' => 'decimal:2',
        'junio' => 'decimal:2',
        'julio' => 'decimal:2',
        'agosto' => 'decimal:2',
        'septiembre' => 'decimal:2',
        'octubre' => 'decimal:2',
        'noviembre' => 'decimal:2',
        'diciembre' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function total(): float
    {
        return collect(self::MONTHS)
            ->sum(fn (string $month) => (float) $this->{$month});
    }
}
