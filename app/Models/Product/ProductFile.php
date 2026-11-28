<?php

namespace App\Models\Product;

use App\Models\File;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductFile extends Model
{
    protected $table = 'pro_product_files';

    protected $fillable = ['pro_product_id', 'file_id', 'document_type', 'created_by', 'created_by_user_uuid'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'pro_product_id');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class, 'file_id');
    }

    protected function newRelatedInstance($class)
    {
        $instance = parent::newRelatedInstance($class);
        if ($class === File::class) {
            $instance->setConnection(config('database.default'));
        }

        return $instance;
    }
}
