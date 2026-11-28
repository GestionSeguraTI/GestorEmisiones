<?php

namespace App\Models\Crm;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmOpportunityFile extends Model
{
    protected $fillable = [
        'opportunity_id',
        'file_id',
        'log_id',
        'user_id',
        'document_type',
        'is_current',
        'metadata',
        'disk',
        'path',
        'original_name',
        'mime',
        'size',
    ];

    protected $casts = [
        'is_current' => 'boolean',
        'metadata'   => 'array',
    ];

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(CrmOpportunity::class, 'opportunity_id');
    }

    public function log(): BelongsTo
    {
        return $this->belongsTo(CrmOpportunityLog::class, 'log_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
