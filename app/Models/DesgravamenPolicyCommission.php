<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DesgravamenPolicyCommission extends Model
{
    protected $table = 'desgravamen_policy_commission';

    protected $fillable = [
        'policy_number',
        'capital_type',
        'commission_percentage',
        'rate',
        'start_date',
        'end_date',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'commission_percentage' => 'decimal:4',
        'rate' => 'decimal:4',
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $commission): void {
            $userId = auth()->id();

            if ($userId && ! $commission->created_by) {
                $commission->created_by = $userId;
            }

            if ($userId && ! $commission->updated_by) {
                $commission->updated_by = $userId;
            }
        });

        static::updating(function (self $commission): void {
            $userId = auth()->id();

            if ($userId) {
                $commission->updated_by = $userId;
            }
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
