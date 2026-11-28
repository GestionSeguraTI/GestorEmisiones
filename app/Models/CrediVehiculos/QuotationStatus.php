<?php

namespace App\Models\CrediVehiculos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuotationStatus extends Model
{
    protected $table = 'cot_quotation_statuses';

    protected $fillable = [
        'description',
        'slug',
        'sort_order',
        'status',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'status'     => 'boolean',
    ];

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class, 'status_id');
    }
}
