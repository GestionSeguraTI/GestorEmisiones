<?php

namespace App\Models\CrediVehiculos;

use App\Models\File;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationFile extends Model
{
    protected $table = 'cot_quotation_files';

    protected $fillable = [
        'quotation_id',
        'file_id',
        'user_id',
        'user_uuid',
        'document_type',
        'is_current',
    ];

    protected $casts = ['is_current' => 'boolean'];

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
        return $this->belongsTo(Quotation::class, 'quotation_id');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class, 'file_id');
    }

    public function user(): BelongsTo
    {
        return $this->getConnectionName() === 'mysql'
            ? $this->belongsTo(User::class, 'user_uuid', 'uuid')
            : $this->belongsTo(User::class, 'user_id');
    }
}
