<?php

namespace App\Services;

use App\Models\School;
use App\Models\Scopes\TenantScope;
use App\Models\TeacherTrainingAssignment;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherUser;

/**
 * The single place "which teachers are eligible for which published
 * course" is decided. Additive-only: a teacher's school level changing
 * away from a course's level never removes an existing assignment or
 * any history built on top of it.
 *
 * Eligibility is deliberately computed GLOBALLY, never through the
 * tenant scope: a training course belongs to a national level, not to
 * one school. Both TeacherUser and School are TenantScoped, so every
 * query here drops TenantScope explicitly (including inside whereHas
 * closures, which otherwise build the related model's query with its
 * global scopes attached). Without that, publishing a course as a
 * trainer who happens to have a school_id would silently enroll only
 * that one school's teachers and leave every other school out, with no
 * error to notice.
 */
class TeacherTrainingEnrollmentService
{
    public function syncForCourse(TeacherTrainingCourse $course): void
    {
        if ($course->status !== 'published') {
            return;
        }

        $teacherIds = TeacherUser::query()
            ->withoutGlobalScope(TenantScope::class)
            ->whereHas(
                'school',
                fn ($query) => $query->withoutGlobalScope(TenantScope::class)->where('level', $course->level->code)
            )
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
        // Resolved unscoped rather than via $teacher->school: the relation
        // would come back null for a teacher outside the acting user's own
        // tenant, and this method would then silently enroll nobody.
        $school = $teacher->school_id === null
            ? null
            : School::withoutGlobalScope(TenantScope::class)->find($teacher->school_id);

        if (! $school) {
            return;
        }

        $courseIds = TeacherTrainingCourse::query()
            ->where('status', 'published')
            ->whereHas('level', fn ($query) => $query->where('code', $school->level))
            ->pluck('id');

        foreach ($courseIds as $courseId) {
            TeacherTrainingAssignment::firstOrCreate(
                ['teacher_training_course_id' => $courseId, 'teacher_user_id' => $teacher->id],
                ['assigned_at' => now()]
            );
        }
    }
}
