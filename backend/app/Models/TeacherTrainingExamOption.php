<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherTrainingExamOption extends Model
{
    protected $attributes = [
        'is_correct' => false,
        'order_index' => 0,
    ];

    protected $fillable = [
        'teacher_training_exam_question_id', 'option_text', 'bn_option_text', 'is_correct', 'order_index',
    ];

    protected function casts(): array
    {
        return [
            'is_correct' => 'boolean',
        ];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingExamQuestion::class, 'teacher_training_exam_question_id');
    }
}
