<?php

namespace App\Models\General;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

class Agency extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'agencies';

    protected $fillable = ['parent_agency_id', 'bank_code', 'name', 'latitud', 'longitud'];

    protected $casts = ['latitud' => 'decimal:7', 'longitud' => 'decimal:7'];

    protected static function booted(): void
    {
        static::creating(function (self $agency): void {
            $agency->created_by_user_id ??= Auth::id();
            $agency->updated_by_user_id ??= Auth::id();
        });

        static::updating(function (self $agency): void {
            $agency->updated_by_user_id = Auth::id();
        });
    }

    public function parentAgency(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_agency_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_agency_id')->orderBy('name');
    }

    public function executiveAssignments(): HasMany
    {
        return $this->hasMany(AgencyExecutiveAssignment::class);
    }
}
