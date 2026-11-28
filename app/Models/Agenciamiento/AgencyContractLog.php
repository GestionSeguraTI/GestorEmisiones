<?php

namespace App\Models\Agenciamiento;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgencyContractLog extends Model
{
    protected $table = 'agency_contract_logs';

    protected $fillable = [
        'agency_contract_id',
        'user_id',
        'type',
        'body',
        'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
    ];

    public function contract(): BelongsTo
    {
        return $this->belongsTo(AgencyContract::class, 'agency_contract_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
