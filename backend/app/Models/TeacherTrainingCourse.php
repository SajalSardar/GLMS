<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TeacherTrainingCourse extends Model
{
    use Auditable, SoftDeletes;

    protected $attributes = [
        'status' => 'draft',
    ];

    protected $fillable = [
        'teacher_training_course_level_id', 'title', 'bn_title', 'description',
        'bn_description', 'status', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
        ];
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingCourseLevel::class, 'teacher_training_course_level_id');
    }

    public function videos(): HasMany
    {
        return $this->hasMany(TeacherTrainingVideo::class, 'teacher_training_course_id')->orderBy('order_index');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TeacherTrainingAssignment::class, 'teacher_training_course_id');
    }
}
