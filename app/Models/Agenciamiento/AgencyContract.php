<?php

namespace App\Models\Agenciamiento;

use App\Enums\AgencyContractStatus;
use App\Models\Proveedor;
use App\Models\Ramo;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AgencyContract extends Model
{
    protected $table = 'agency_contracts';

    protected $fillable = [
        'insurer_id',
        'ramo_id',
        'contract_date',
        'new_business_pct',
        'renewal_pct',
        'status',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'contract_date'    => 'date',
        'new_business_pct' => 'decimal:4',
        'renewal_pct'      => 'decimal:4',
        'status'           => AgencyContractStatus::class,
    ];

    public function insurer(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class, 'insurer_id');
    }

    public function ramo(): BelongsTo
    {
        return $this->belongsTo(Ramo::class, 'ramo_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function coverages(): HasMany
    {
        return $this->hasMany(AgencyContractCoverage::class, 'agency_contract_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(AgencyContractLog::class, 'agency_contract_id')->latest('id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', AgencyContractStatus::Active);
    }

    public function scopeInactive(Builder $query): Builder
    {
        return $query->where('status', AgencyContractStatus::Inactive);
    }
}
