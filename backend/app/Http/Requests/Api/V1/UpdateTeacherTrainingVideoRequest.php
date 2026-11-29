<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTeacherTrainingVideoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('teacher_training_video')) ?? false;
    }

    public function rules(): array
    {
        return [
            'file' => ['sometimes', 'file', 'mimes:mp4,mov,webm', 'max:'.config('content.max_video_size_kb')],
            'title' => ['sometimes', 'string', 'max:255'],
            'bn_title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'duration_seconds' => ['nullable', 'integer', 'min:0'],
            'completion_threshold_percent' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'order_index' => ['sometimes', 'integer', 'min:0'],
            'is_enabled' => ['sometimes', 'boolean'],
        ];
    }
}
