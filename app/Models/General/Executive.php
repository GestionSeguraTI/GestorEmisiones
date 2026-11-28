<?php

namespace App\Models\General;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;

class Executive extends Model
{
    use HasFactory;

    protected $table = 'executives';

    protected $fillable = ['name', 'cedula', 'email'];

    protected static function booted(): void
    {
        static::creating(function (self $executive): void {
            $executive->created_by_user_id ??= Auth::id();
            $executive->updated_by_user_id ??= Auth::id();
        });

        static::updating(function (self $executive): void {
            $executive->updated_by_user_id = Auth::id();
        });
    }

    public function agencyAssignments(): HasMany
    {
        return $this->hasMany(AgencyExecutiveAssignment::class);
    }
}
