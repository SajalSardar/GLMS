<?php

namespace App\Http\Requests\Api\V1;

use App\Models\QuestionPaper;
use App\Models\TeacherUser;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreQuestionPaperContentImageRequest extends FormRequest
{
    /**
     * Shared by both the "create paper" and "edit paper" canvases, so
     * either permission must be enough — same reasoning as
     * StoreAcademicQuestionContentImageRequest.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof TeacherUser
            && $user->school_id !== null
            && ($user->can('create', QuestionPaper::class) || $user->hasPermission('question_papers.update'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:'.config('content.max_image_size_kb')],
        ];
    }
}
