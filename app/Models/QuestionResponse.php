<?php

namespace App\Models;

use App\Models\General\Executive;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class QuestionResponse extends Model
{
    use HasFactory;

    protected $fillable = [
        'executive_id',
        'question_id',
        'question_attempt_id',
        'answer',
        'is_correct',
    ];
    
    public function question()
    {
        return $this->belongsTo(Question::class);
    }

    public function executive()
    {
        return $this->belongsTo(Executive::class);
    }
    public function attempt()
    {
        return $this->belongsTo(QuestionAttempt::class, 'question_attempt_id');
    }
}
