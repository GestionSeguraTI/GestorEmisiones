<?php

namespace App\Models;

use App\Models\General\Executive;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class QuestionAttempt extends Model
{
    use HasFactory;

    public const STATUS_CREATED = 0;
    public const STATUS_FINISHED = 1;

    protected $fillable = [
        'uuid',
        'executive_id',
        'promoter_id',
        'client_id',
        'question_campaign_id',
        'question_type_id',
        'status',
        'attempt_number',
        'score',
        'visitor_hash',
        'created_by',
        'source',
        'expires_at',
        'metadata',
    ];

    protected $casts = [
        'status' => 'integer',
        'score' => 'decimal:2',
        'expires_at' => 'datetime',
        'metadata' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (QuestionAttempt $attempt) {
            if (empty($attempt->uuid)) {
                $attempt->uuid = (string) Str::uuid();
            }

            if ($attempt->status === null) {
                $attempt->status = self::STATUS_FINISHED;
            }

            if ($attempt->score === null) {
                $attempt->score = 0;
            }

            if (empty($attempt->question_type_id)) {
                $attempt->question_type_id = QuestionType::where('slug', 'quiz_seguros')->value('id');
            }
        });
    }

    public function responses()
    {
        return $this->hasMany(QuestionResponse::class);
    }

    public function promoter()
    {
        return $this->belongsTo(User::class, 'promoter_id');
    }

    public function executive()
    {
        return $this->belongsTo(Executive::class, 'executive_id');
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function campaign()
    {
        return $this->belongsTo(QuestionCampaign::class, 'question_campaign_id');
    }

    public function type()
    {
        return $this->belongsTo(QuestionType::class, 'question_type_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
