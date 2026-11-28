<?php

namespace App\Models\General;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

class AgencyExecutiveAssignment extends Model
{
    protected $table = 'agency_executive_assignments';

    protected $fillable = ['agency_id', 'executive_id', 'valid_from', 'valid_to'];

    protected $casts = ['valid_from' => 'date', 'valid_to' => 'date'];

    protected static function booted(): void
    {
        static::creating(function (self $assignment): void {
            $assignment->created_by_user_id ??= Auth::id();
            $assignment->updated_by_user_id ??= Auth::id();
        });

        static::updating(function (self $assignment): void {
            $assignment->updated_by_user_id = Auth::id();
        });
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function executive(): BelongsTo
    {
        return $this->belongsTo(Executive::class);
    }

    public function scopeActiveAt(Builder $query, mixed $date): Builder
    {
        return $query
            ->where(fn (Builder $builder) => $builder->whereNull('valid_from')->orWhereDate('valid_from', '<=', $date))
            ->where(fn (Builder $builder) => $builder->whereNull('valid_to')->orWhereDate('valid_to', '>=', $date));
    }
}
