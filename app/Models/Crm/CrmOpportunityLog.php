<?php

namespace App\Models\Crm;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CrmOpportunityLog extends Model
{
    protected $fillable = [
        'opportunity_id',
        'user_id',
        'type',
        'body',
        'metadata',
        'from_status_id',
        'to_status_id',
    ];

    protected $casts = [
        'metadata' => 'array',
    ];

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(CrmOpportunity::class, 'opportunity_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fromStatus(): BelongsTo
    {
        return $this->belongsTo(CrmOpportunityStatus::class, 'from_status_id');
    }

    public function toStatus(): BelongsTo
    {
        return $this->belongsTo(CrmOpportunityStatus::class, 'to_status_id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(CrmOpportunityFile::class, 'log_id');
    }
}
