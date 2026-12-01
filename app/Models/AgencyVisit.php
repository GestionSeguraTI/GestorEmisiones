<?php

namespace App\Models;

use App\Models\General\Agency;
use App\Models\General\Executive;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgencyVisit extends Model
{
    use HasFactory;

    protected $fillable = [
        'agency_id',
        'executive_id',
        'scheduled_date',
        'start_time',
        'end_time',
        'modality',
        'target_team',
        'status',
        'notes',
        'justified_at',
        'justified_by',
        'justification_note',
        'is_modified',
        'modified_at',
        'modified_by',
        'created_by',
    ];

    protected $casts = [
        'scheduled_date' => 'date',
        'justified_at' => 'datetime',
        'justified_by' => 'integer',
        'is_modified' => 'boolean',
        'modified_at' => 'datetime',
        'modified_by' => 'integer',
        'created_by' => 'integer',
    ];

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function executive(): BelongsTo
    {
        return $this->belongsTo(Executive::class);
    }
}
