<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeacherTrainingExamQuestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'teacher_training_exam_id' => $this->teacher_training_exam_id,
            'question_text' => $this->question_text,
            'bn_question_text' => $this->bn_question_text,
            'marks' => $this->marks,
            'order_index' => $this->order_index,
            'options' => $this->whenLoaded('options', fn () => $this->options->map(fn ($option) => [
                'id' => $option->id,
                'option_text' => $option->option_text,
                'bn_option_text' => $option->bn_option_text,
                'is_correct' => $option->is_correct,
                'order_index' => $option->order_index,
            ])),
        ];
    }
}
