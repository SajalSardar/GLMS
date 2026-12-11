<?php

namespace App\Http\Requests\Api\V1;

use App\Models\TeacherTrainingCourse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTeacherTrainingCourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', TeacherTrainingCourse::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'teacher_training_course_level_id' => ['required', 'integer', Rule::exists('teacher_training_course_levels', 'id')],
            'title' => ['required', 'string', 'max:255'],
            'bn_title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'bn_description' => ['nullable', 'string'],
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
        ];
    }
}
