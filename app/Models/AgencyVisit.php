<?php

namespace App\Models;

use App\Models\General\Agency;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AgencyVisit extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'agency_id',
        'user_id',
        'scheduled_date',
        'start_time',
        'end_time',
        'target_team',
        'modality',
        'insurer_id',
        'status',
        'checkin_at',
        'justified_at',
        'justified_by',
        'justification_note',
        'checkout_at',
        'notes',
        'created_at',
        'is_modified',
        'modified_at',
        'modified_by',
    ];

    protected $casts = [
        'scheduled_date' => 'date',
        'insurer_id'     => 'integer',
        'checkin_at'     => 'datetime',
        'justified_at'   => 'datetime',
        'justified_by'   => 'integer',
        'checkout_at'    => 'datetime',
        'created_at'     => 'datetime',
        'is_modified'    => 'boolean',
        'modified_at'    => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (AgencyVisit $visit) {
            $visit->created_at ??= now();
        });
    }

    public function agency()
    {
        return $this->belongsTo(Agency::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function marcaciones()
    {
        return $this->hasMany(Marcacion::class);
    }

    public function insurer()
    {
        return $this->belongsTo(Proveedor::class, 'insurer_id');
    }

    public function modifiedBy()
    {
        return $this->belongsTo(User::class, 'modified_by');
    }

    public function justifiedBy()
    {
        return $this->belongsTo(User::class, 'justified_by');
    }
}
