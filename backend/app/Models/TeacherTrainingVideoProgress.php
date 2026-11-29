<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherTrainingVideoProgress extends Model
{
    protected $attributes = [
        'status' => 'not_started',
        'max_position_seconds' => 0,
    ];

    protected $fillable = [
        'teacher_training_video_id', 'teacher_user_id', 'status',
        'max_position_seconds', 'started_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingVideo::class, 'teacher_training_video_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(TeacherUser::class, 'teacher_user_id');
    }
}
