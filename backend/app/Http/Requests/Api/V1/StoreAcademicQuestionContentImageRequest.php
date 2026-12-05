<?php

namespace App\Http\Requests\Api\V1;

use App\Models\AcademicQuestion;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreAcademicQuestionContentImageRequest extends FormRequest
{
    /**
     * Shared by both the "add new question" and "edit question" forms, so
     * either permission must be enough — a caller holding only update
     * (reviewing/editing existing bank questions) still needs to be able
     * to insert an image into one.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && ($user->can('create', AcademicQuestion::class) || $user->hasPermission('academic_questions.update'));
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
