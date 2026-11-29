<?php

namespace App\Services;

use App\Models\TeacherTrainingAssignment;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherUser;

/**
 * The single place "which teachers are eligible for which published
 * course" is decided. Additive-only: a teacher's school level changing
 * away from a course's level never removes an existing assignment or
 * any history built on top of it.
 */
class TeacherTrainingEnrollmentService
{
    public function syncForCourse(TeacherTrainingCourse $course): void
    {
        if ($course->status !== 'published') {
            return;
        }

        $teacherIds = TeacherUser::query()
            ->whereHas('school', fn ($query) => $query->where('level', $course->level->code))
            ->pluck('id');

        foreach ($teacherIds as $teacherId) {
            TeacherTrainingAssignment::firstOrCreate(
                ['teacher_training_course_id' => $course->id, 'teacher_user_id' => $teacherId],
                ['assigned_at' => now()]
            );
        }
    }

    public function syncForTeacher(TeacherUser $teacher): void
    {
        $teacher->loadMissing('school');

        if (! $teacher->school) {
            return;
        }

        $courseIds = TeacherTrainingCourse::query()
            ->where('status', 'published')
            ->whereHas('level', fn ($query) => $query->where('code', $teacher->school->level))
            ->pluck('id');

        foreach ($courseIds as $courseId) {
            TeacherTrainingAssignment::firstOrCreate(
                ['teacher_training_course_id' => $courseId, 'teacher_user_id' => $teacher->id],
                ['assigned_at' => now()]
            );
        }
    }
}
