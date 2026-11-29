<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeacherTrainingExamResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'teacher_training_course_id' => $this->teacher_training_course_id,
            'pass_mark_percent' => $this->pass_mark_percent,
            'time_limit_minutes' => $this->time_limit_minutes,
            'max_attempts' => $this->max_attempts,
            'status' => $this->status,
            'questions' => TeacherTrainingExamQuestionResource::collection($this->whenLoaded('questions')),
        ];
    }
}
