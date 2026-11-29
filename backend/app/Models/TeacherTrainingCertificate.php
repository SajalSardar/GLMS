<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherTrainingCertificate extends Model
{
    protected $fillable = [
        'teacher_training_course_completion_id', 'teacher_user_id', 'teacher_training_course_id',
        'certificate_number', 'score_percent', 'issued_at',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
        ];
    }

    public function completion(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingCourseCompletion::class, 'teacher_training_course_completion_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(TeacherUser::class, 'teacher_user_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingCourse::class, 'teacher_training_course_id');
    }
}
