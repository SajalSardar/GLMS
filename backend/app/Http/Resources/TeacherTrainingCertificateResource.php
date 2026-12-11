<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeacherTrainingCertificateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'certificate_number' => $this->certificate_number,
            'score_percent' => $this->score_percent,
            'issued_at' => $this->issued_at,
            'teacher_training_course_id' => $this->teacher_training_course_id,
            'course_title' => $this->whenLoaded('course', fn () => $this->course->title),
            'teacher_name' => $this->whenLoaded('teacher', fn () => $this->teacher->name),
        ];
    }
}
