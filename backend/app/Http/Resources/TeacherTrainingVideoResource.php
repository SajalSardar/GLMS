<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeacherTrainingVideoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'teacher_training_course_id' => $this->teacher_training_course_id,
            'source_type' => $this->source_type,
            'youtube_video_id' => $this->youtube_video_id,
            'mime_type' => $this->mime_type,
            'size_bytes' => $this->size_bytes,
            'title' => $this->title,
            'bn_title' => $this->bn_title,
            'description' => $this->description,
            'duration_seconds' => $this->duration_seconds,
            'completion_threshold_percent' => $this->completion_threshold_percent,
            'order_index' => $this->order_index,
            'is_enabled' => $this->is_enabled,
            // Through the resource, not raw: the model itself would leak
            // stored_path, disk and the audit columns.
            'materials' => TeacherTrainingMaterialResource::collection($this->whenLoaded('materials')),
        ];
    }
}
