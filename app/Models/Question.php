<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Question extends Model
{
    use HasFactory;

     protected $fillable = [
        'question_type_id',
        'answer_type_id',
        'text',
        'options',
        'settings',
        'correct_answer',
        'proveedor_id',
        'sort',
        'is_active',
    ];

    protected $casts = [
        'options' => 'array',
        'settings' => 'array',
        'sort' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * Relación: una pregunta tiene muchas respuestas.
     */
    public function responses()
    {
        return $this->hasMany(QuestionResponse::class);
    }

    public function type()
    {
        return $this->belongsTo(QuestionType::class, 'question_type_id');
    }

    public function answerType()
    {
        return $this->belongsTo(AnswerType::class);
    }
}
