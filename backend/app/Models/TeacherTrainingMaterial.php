<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class TeacherTrainingMaterial extends Model
{
    use Auditable, SoftDeletes;

    protected $attributes = [
        'order_index' => 0,
    ];

    protected $fillable = [
        'teacher_training_video_id', 'type', 'title', 'original_filename',
        'stored_path', 'disk', 'mime_type', 'size_bytes', 'order_index',
    ];

    public function video(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingVideo::class, 'teacher_training_video_id');
    }
}
