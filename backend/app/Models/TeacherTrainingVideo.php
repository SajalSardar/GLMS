<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TeacherTrainingVideo extends Model
{
    use Auditable, SoftDeletes;

    protected $attributes = [
        'completion_threshold_percent' => 90,
        'order_index' => 0,
        'is_enabled' => true,
    ];

    protected $fillable = [
        'teacher_training_course_id', 'source_type', 'youtube_video_id', 'stored_path',
        'disk', 'mime_type', 'size_bytes', 'title', 'bn_title', 'description',
        'duration_seconds', 'completion_threshold_percent', 'order_index', 'is_enabled',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingCourse::class, 'teacher_training_course_id');
    }

    public function materials(): HasMany
    {
        return $this->hasMany(TeacherTrainingMaterial::class, 'teacher_training_video_id')->orderBy('order_index');
    }
}
