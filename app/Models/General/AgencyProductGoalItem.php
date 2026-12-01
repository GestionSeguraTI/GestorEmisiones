<?php

namespace App\Models\General;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgencyProductGoalItem extends Model
{
    use HasFactory;

    protected $table = 'agency_product_goal_items';

    protected $fillable = ['version_id', 'product_id', 'target_units'];

    protected $casts = [
        'version_id'   => 'integer',
        'product_id'   => 'integer',
        'target_units' => 'integer',
    ];

    public function version(): BelongsTo
    {
        return $this->belongsTo(AgencyProductGoalVersion::class, 'version_id');
    }
}
