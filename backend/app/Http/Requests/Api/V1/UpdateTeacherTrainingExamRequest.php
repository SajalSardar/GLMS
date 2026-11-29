<?php

namespace App\Http\Requests\Api\V1;

use App\Models\TeacherTrainingExam;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTeacherTrainingExamRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', TeacherTrainingExam::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'pass_mark_percent' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'time_limit_minutes' => ['nullable', 'integer', 'min:1'],
            'max_attempts' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
