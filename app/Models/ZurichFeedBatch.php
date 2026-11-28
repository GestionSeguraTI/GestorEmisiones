<?php

namespace App\Models;

use App\Models\Product\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ZurichFeedBatch extends Model
{
    protected $fillable = [
        'public_id',
        'user_id',
        'insurer_id',
        'product_id',
        'file_id',
        'original_filename',
        'stored_path',
        'result_path',
        'total_rows',
        'missing_count',
        'status',
        'started_at',
        'finished_at',
        'last_error',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $batch): void {
            $batch->public_id ??= (string) Str::ulid();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function insurer(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class, 'insurer_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }
}
