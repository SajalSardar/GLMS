<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TeacherTrainingExamQuestion extends Model
{
    use Auditable, SoftDeletes;

    protected $attributes = [
        'marks' => 1,
        'order_index' => 0,
    ];

    protected $fillable = [
        'teacher_training_exam_id', 'question_text', 'bn_question_text', 'marks', 'order_index',
    ];

    public function exam(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingExam::class, 'teacher_training_exam_id');
    }

    public function options(): HasMany
    {
        return $this->hasMany(TeacherTrainingExamOption::class, 'teacher_training_exam_question_id')->orderBy('order_index');
    }
}
