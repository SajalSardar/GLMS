<?php

namespace App\Http\Requests\Api\V1;

use App\Models\TeacherTrainingExam;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTeacherTrainingExamQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', TeacherTrainingExam::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'question_text' => ['sometimes', 'string'],
            'bn_question_text' => ['nullable', 'string'],
            'marks' => ['sometimes', 'integer', 'min:1'],
            'order_index' => ['sometimes', 'integer', 'min:0'],
            'options' => ['sometimes', 'array', 'min:2'],
            'options.*.option_text' => ['required_with:options', 'string', 'max:255'],
            'options.*.bn_option_text' => ['nullable', 'string', 'max:255'],
            'options.*.is_correct' => ['required_with:options', 'boolean'],
            'options.*.order_index' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function withValidator(ValidatorContract $validator): void
    {
        $validator->after(function (ValidatorContract $validator) {
            if (! $this->has('options')) {
                return;
            }

            $options = $this->input('options', []);
            if (! collect($options)->contains('is_correct', true)) {
                $validator->errors()->add('options', 'At least one option must be marked correct.');
            }
        });
    }
}
