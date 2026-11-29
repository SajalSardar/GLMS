<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TeacherTrainingExam extends Model
{
    use Auditable, SoftDeletes;

    protected $attributes = [
        'pass_mark_percent' => 60,
        'status' => 'draft',
    ];

    protected $fillable = [
        'teacher_training_course_id', 'pass_mark_percent', 'time_limit_minutes',
        'max_attempts', 'status',
    ];

    /**
     * withTrashed() so isTakeableBy() below does not 500 on a null course
     * once the course has been soft-deleted — the same reason
     * TeacherTrainingExamAttempt::exam() carries it.
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingCourse::class, 'teacher_training_course_id')->withTrashed();
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(TeacherTrainingExamAttempt::class, 'teacher_training_exam_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(TeacherTrainingExamQuestion::class, 'teacher_training_exam_id')->orderBy('order_index');
    }

    public function isTakeableBy(TeacherUser $teacher): bool
    {
        if ($this->status !== 'published') {
            return false;
        }

        if (! $this->course->isContentCompleteFor($teacher)) {
            return false;
        }

        if ($this->max_attempts !== null
            && $this->attempts()->where('teacher_user_id', $teacher->id)->count() >= $this->max_attempts) {
            return false;
        }

        return true;
    }
}
