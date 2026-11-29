<?php

namespace App\Http\Requests\Api\V1;

use App\Models\TeacherTrainingMaterial;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTeacherTrainingMaterialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', TeacherTrainingMaterial::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'teacher_training_video_id' => ['required', 'integer', Rule::exists('teacher_training_videos', 'id')->withoutTrashed()],
            'type' => ['required', 'string', Rule::in(['pdf', 'note'])],
            'title' => ['nullable', 'string', 'max:255'],
            'file' => ['required', 'file', 'mimes:pdf', 'max:'.config('content.max_pdf_size_kb')],
            'order_index' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
