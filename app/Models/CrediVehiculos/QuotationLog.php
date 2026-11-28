<?php

namespace App\Models\CrediVehiculos;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationLog extends Model
{
    protected $table = 'cot_quotation_logs';

    protected $fillable = [
        'quotation_id',
        'user_id',
        'user_uuid',
        'event',
        'description',
        'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
    ];

    protected function newRelatedInstance($class)
    {
        $instance = parent::newRelatedInstance($class);
        if ($class === User::class && $this->getConnectionName() === 'mysql') {
            $instance->setConnection('core');
        }

        return $instance;
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function user(): BelongsTo
    {
        return $this->getConnectionName() === 'mysql'
            ? $this->belongsTo(User::class, 'user_uuid', 'uuid')
            : $this->belongsTo(User::class, 'user_id');
    }
}
