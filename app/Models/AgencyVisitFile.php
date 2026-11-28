<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AgencyVisitFile extends Model
{
    protected $fillable = [
        'public_id',
        'insurer_id',
        'file_id',
        'created_by',
        'status',
        'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $agencyVisitFile): void {
            $agencyVisitFile->public_id ??= (string) Str::ulid();
            $agencyVisitFile->status ??= 'pending';
        });
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    public function insurer(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class, 'insurer_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
