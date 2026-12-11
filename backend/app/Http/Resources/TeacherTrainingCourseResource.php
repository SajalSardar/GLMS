<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeacherTrainingCourseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'teacher_training_course_level_id' => $this->teacher_training_course_level_id,
            'level' => $this->whenLoaded('level'),
            'videos' => TeacherTrainingVideoResource::collection($this->whenLoaded('videos')),
            'title' => $this->title,
            'bn_title' => $this->bn_title,
            'description' => $this->description,
            'bn_description' => $this->bn_description,
            'status' => $this->status,
            'published_at' => $this->published_at,
            'from_date' => $this->from_date?->toDateString(),
            'to_date' => $this->to_date?->toDateString(),
            'created_by_id' => $this->created_by_id,
            'created_by_type' => $this->created_by_type,
            'updated_by_id' => $this->updated_by_id,
            'updated_by_type' => $this->updated_by_type,
        ];
    }
}
