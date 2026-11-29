<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherTrainingCourseCompletion extends Model
{
    protected $fillable = [
        'teacher_training_course_id', 'teacher_user_id', 'teacher_training_exam_attempt_id', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'completed_at' => 'datetime',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingCourse::class, 'teacher_training_course_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(TeacherUser::class, 'teacher_user_id');
    }
}
