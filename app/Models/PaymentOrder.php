<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class PaymentOrder extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'public_id',
        'code', 'status', 'currency',
        'supplier_ruc', 'supplier_name',
        'subtotal', 'tax_total', 'withholding_total', 'total',
        'description', 'created_by', 'assigned_to', 'closed_at',
    ];

    protected $casts = [
        'closed_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'tax_total' => 'decimal:2',
        'withholding_total' => 'decimal:2',
        'total' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $paymentOrder): void {
            $paymentOrder->public_id ??= (string) Str::ulid();
        });
    }

    public function xmlDocuments(): HasMany
    {
        return $this->hasMany(InvoiceXmlDocument::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(PaymentOrderStageFile::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(PaymentOrderLog::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
