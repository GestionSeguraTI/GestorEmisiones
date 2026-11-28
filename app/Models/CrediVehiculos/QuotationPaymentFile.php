<?php

namespace App\Models\CrediVehiculos;

use App\Models\File;
use App\Models\Product\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class QuotationPaymentFile extends Model
{
    protected $connection = 'mysql';

    protected $table = 'cot_quotation_payment_files';

    protected $fillable = [
        'public_id', 'pro_product_id', 'due_date',
        'outbound_file_id', 'response_file_id', 'processing_status',
        'total_lines', 'success_count', 'error_count', 'unmatched_count',
        'created_by_user_uuid', 'processed_at',
    ];

    protected $casts = [
        'due_date' => 'date:Y-m-d',
        'processed_at' => 'datetime',
        'total_lines' => 'integer',
        'success_count' => 'integer',
        'error_count' => 'integer',
        'unmatched_count' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $file): void {
            $file->public_id ??= (string) Str::ulid();
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'pro_product_id');
    }

    public function outboundFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'outbound_file_id');
    }

    public function responseFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'response_file_id');
    }

    public function details(): HasMany
    {
        return $this->hasMany(QuotationPaymentFileDetail::class, 'payment_file_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(QuotationPayment::class, 'payment_file_id');
    }
}
