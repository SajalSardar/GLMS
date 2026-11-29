<?php

namespace App\Http\Requests\Api\V1;

use App\Models\TeacherTrainingExam;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTeacherTrainingExamQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', TeacherTrainingExam::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'teacher_training_exam_id' => ['required', 'integer', Rule::exists('teacher_training_exams', 'id')->withoutTrashed()],
            'question_text' => ['required', 'string'],
            'bn_question_text' => ['nullable', 'string'],
            'marks' => ['nullable', 'integer', 'min:1'],
            'order_index' => ['nullable', 'integer', 'min:0'],
            'options' => ['required', 'array', 'min:2'],
            'options.*.option_text' => ['required', 'string', 'max:255'],
            'options.*.bn_option_text' => ['nullable', 'string', 'max:255'],
            'options.*.is_correct' => ['required', 'boolean'],
            'options.*.order_index' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function withValidator(ValidatorContract $validator): void
    {
        $validator->after(function (ValidatorContract $validator) {
            $options = $this->input('options', []);
            if (! collect($options)->contains('is_correct', true)) {
                $validator->errors()->add('options', 'At least one option must be marked correct.');
            }
        });
    }
}
