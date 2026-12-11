<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTeacherTrainingCourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('teacher_training_course')) ?? false;
    }

    public function rules(): array
    {
        return [
            'teacher_training_course_level_id' => ['sometimes', 'integer', Rule::exists('teacher_training_course_levels', 'id')],
            'title' => ['sometimes', 'string', 'max:255'],
            'bn_title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'bn_description' => ['nullable', 'string'],
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
        ];
    }
}
