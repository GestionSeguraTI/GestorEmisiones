<?php

namespace App\Models\Crm;

use Illuminate\Database\Eloquent\Model;

class CrmOpportunityType extends Model
{
    protected $fillable = ['name', 'slug', 'sort_order', 'is_active'];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];
}
