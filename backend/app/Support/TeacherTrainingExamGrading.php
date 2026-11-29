<?php

namespace App\Support;

use App\Models\TeacherTrainingExamQuestion;

class TeacherTrainingExamGrading
{
    public static function isCorrect(TeacherTrainingExamQuestion $question, array $selectedOptionIds): bool
    {
        $correctIds = $question->options->where('is_correct', true)->pluck('id')->sort()->values()->all();
        $selectedIds = collect($selectedOptionIds)->sort()->values()->all();

        return $correctIds === $selectedIds;
    }
}
