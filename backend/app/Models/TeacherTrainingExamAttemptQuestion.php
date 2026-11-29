<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherTrainingExamAttemptQuestion extends Model
{
    protected $attributes = [
        'order_index' => 0,
    ];

    protected $fillable = [
        'teacher_training_exam_attempt_id', 'teacher_training_exam_question_id', 'order_index', 'marks',
    ];

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingExamAttempt::class, 'teacher_training_exam_attempt_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingExamQuestion::class, 'teacher_training_exam_question_id')->withTrashed();
    }
}
