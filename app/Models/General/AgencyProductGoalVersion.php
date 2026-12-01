<?php

namespace App\Models\General;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;

class AgencyProductGoalVersion extends Model
{
    use HasFactory;

    protected $table = 'agency_product_goal_versions';

    protected $fillable = ['agency_id', 'effective_year', 'effective_month', 'valid_to'];

    protected $casts = [
        'effective_year'  => 'integer',
        'effective_month' => 'integer',
        'valid_to'        => 'date:Y-m-d',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $version): void {
            $version->created_by_user_id ??= Auth::id();
            $version->updated_by_user_id ??= Auth::id();
        });

        static::updating(function (self $version): void {
            $version->updated_by_user_id = Auth::id();
        });
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(AgencyProductGoalItem::class, 'version_id')->orderBy('id');
    }
}
