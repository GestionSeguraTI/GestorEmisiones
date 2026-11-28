<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class QuestionCampaign extends Model
{
    use HasFactory;

    protected $fillable = [
        'uuid',
        'question_type_id',
        'slug',
        'name',
        'description',
        'settings',
        'starts_at',
        'ends_at',
        'allow_multiple_responses',
        'prevent_duplicate_responses',
        'is_active',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'settings' => 'array',
        'allow_multiple_responses' => 'boolean',
        'prevent_duplicate_responses' => 'boolean',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (QuestionCampaign $campaign) {
            if (empty($campaign->uuid)) {
                $campaign->uuid = (string) Str::uuid();
            }
        });
    }

    public function type()
    {
        return $this->belongsTo(QuestionType::class, 'question_type_id');
    }

    public function attempts()
    {
        return $this->hasMany(QuestionAttempt::class);
    }
}
