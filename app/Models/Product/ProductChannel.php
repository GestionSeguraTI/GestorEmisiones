<?php

namespace App\Models\Product;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductChannel extends Model
{
    protected $table = 'pro_product_channel';
    protected $fillable = ['pro_product_id', 'pro_channel_node_id', 'status'];
    protected $casts = ['status' => 'boolean'];
    public function product(): BelongsTo { return $this->belongsTo(Product::class, 'pro_product_id'); }
    public function channelNode(): BelongsTo { return $this->belongsTo(ChannelNode::class, 'pro_channel_node_id'); }
}
