<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class CaseModel extends Model
{
    protected $table = 'cases';

    protected $fillable = [
        'pre_notification_id', 'case_status_id', 'client_id',
        'ramo_id', 'assigned_to', 'taken_at', 'liquidated_at',
        'value_pay', 'city_id',
        'ramo_type_id',
        'payed_at',
    ];

    protected static function booted()
    {
        $resolver = function (CaseModel $case) {
            // Normaliza slug
            if ($case->ramo) {
                $case->ramo = Str::of($case->ramo)->trim()->lower()->ascii()->value();
            }
            // Resuelve ramo_id si falta
            if (empty($case->ramo_id) && ! empty($case->ramo)) {
                $case->ramo_id = Ramo::ensureIdOrFallback($case->ramo);
            }
        };

        static::creating($resolver);
        static::updating($resolver);
    }

    public function vehicle()
    {
        return $this->hasOne(CaseVehicleDetail::class, 'case_id');
    }

    public function caseLogs()
    {
        return $this->hasMany(CaseLog::class, 'case_id');
    }

    public function preNotification()
    {
        return $this->belongsTo(PreNotification::class, 'pre_notification_id');
    }

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function logs()
    {
        return $this->hasMany(CaseLog::class, 'case_id')->latest('id');
    }

    public function generic()
    {
        return $this->hasOne(CaseGenericDetail::class, 'case_id');
    }

    // app/Models/CaseModel.php
    public function ramoRef()
    {
        return $this->belongsTo(Ramo::class, 'ramo_id');
    }

    public function ramoType()
    {
        return $this->belongsTo(RamoType::class, 'ramo_type_id');
    }

    // Helper para UI
    public function getRamoNameAttribute(): ?string
    {
        return $this->ramoRef?->name ?? ucfirst($this->ramo);
    }

    public function getRamoSlugAttribute(): ?string
    {
        return $this->ramoRef?->slug ?? $this->ramo;
    }

    public function status()
    {
        return $this->belongsTo(CaseStatus::class, 'case_status_id');
    }

    public function city()
    {
        return $this->belongsTo(\App\Models\City::class, 'city_id');
    }

}
