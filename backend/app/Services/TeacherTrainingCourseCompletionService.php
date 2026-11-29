<?php

namespace App\Services;

use App\Models\TeacherTrainingCertificate;
use App\Models\TeacherTrainingCourseCompletion;
use App\Models\TeacherTrainingExamAttempt;

class TeacherTrainingCourseCompletionService
{
    public function evaluate(TeacherTrainingExamAttempt $attempt): void
    {
        if (! $attempt->passed) {
            return;
        }

        $course = $attempt->exam->course;
        $teacher = $attempt->teacher;

        if (! $course->isContentCompleteFor($teacher)) {
            return;
        }

        $completion = TeacherTrainingCourseCompletion::firstOrCreate(
            ['teacher_training_course_id' => $course->id, 'teacher_user_id' => $teacher->id],
            ['teacher_training_exam_attempt_id' => $attempt->id, 'completed_at' => now()]
        );

        if (! $completion->wasRecentlyCreated) {
            return;
        }

        $scorePercent = ($attempt->score !== null && $attempt->total_possible_marks)
            ? (int) round($attempt->score / $attempt->total_possible_marks * 100)
            : 0;

        TeacherTrainingCertificate::create([
            'teacher_training_course_completion_id' => $completion->id,
            'teacher_user_id' => $teacher->id,
            'teacher_training_course_id' => $course->id,
            'certificate_number' => sprintf('TTC-%06d', $completion->id),
            'score_percent' => $scorePercent,
            'issued_at' => now(),
        ]);
    }
}
