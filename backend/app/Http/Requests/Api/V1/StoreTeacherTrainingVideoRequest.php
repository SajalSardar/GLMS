<?php

namespace App\Http\Requests\Api\V1;

use App\Models\TeacherTrainingVideo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTeacherTrainingVideoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', TeacherTrainingVideo::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'teacher_training_course_id' => ['required', 'integer', Rule::exists('teacher_training_courses', 'id')->withoutTrashed()],
            'source_type' => ['required', 'string', Rule::in(['youtube', 'upload'])],
            'youtube_video_id' => ['required_if:source_type,youtube', 'nullable', 'string', 'max:11'],
            'file' => ['required_if:source_type,upload', 'nullable', 'file', 'mimes:mp4,mov,webm', 'max:'.config('content.max_video_size_kb')],
            'title' => ['required', 'string', 'max:255'],
            'bn_title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            // Required (not nullable) on purpose: the completion-threshold math in
            // TeacherTrainingVideoProgressController can only mark a video 'completed'
            // when it knows the video's length, so a null duration would silently
            // make the whole learner flow (completion -> exam unlock -> certificate)
            // unreachable for that video. Making it required keeps that state
            // structurally impossible to create.
            'duration_seconds' => ['required', 'integer', 'min:1'],
            'completion_threshold_percent' => ['nullable', 'integer', 'min:1', 'max:100'],
            'order_index' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
