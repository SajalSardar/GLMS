<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherTrainingExamAttemptAnswer extends Model
{
    protected $fillable = [
        'teacher_training_exam_attempt_id', 'teacher_training_exam_question_id',
        'selected_option_ids', 'is_correct', 'marks_awarded',
    ];

    protected function casts(): array
    {
        return [
            'selected_option_ids' => 'array',
            'is_correct' => 'boolean',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingExamAttempt::class, 'teacher_training_exam_attempt_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingExamQuestion::class, 'teacher_training_exam_question_id');
    }
}
