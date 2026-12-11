<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\StudentLeaveApplication;
use App\Models\StudentProfile;
use App\Models\StudentUser;
use App\Models\TeacherUser;
use Illuminate\Database\Seeder;

class StudentLeaveApplicationDemoSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Three leave applications for the sample student (student@tlap.test):
     * one already approved, one already rejected (both reviewed by
     * teacher@tlap.test, who is that student's section's class_teacher —
     * see StudentLeaveApplicationPolicy::review()), and one still pending
     * — so both the student/guardian history view and the teacher's
     * review queue (StudentLeaveApplicationController::index()/mine())
     * have real rows to show. Scoped off the student's own profile, the
     * same denormalization StudentLeaveApplicationController::store()
     * does for a live submission.
     *
     * A no-op if its prerequisites (the sample student's profile, with a
     * section/class/shift/class_version already assigned) aren't present.
     */
    public function run(): void
    {
        $studentUser = StudentUser::where('email', 'student@tlap.test')->first();
        $profile = $studentUser ? StudentProfile::where('user_id', $studentUser->id)->first() : null;

        if (
            ! $studentUser
            || ! $profile
            || $profile->school_id === null
            || $profile->district_id === null
            || $profile->class_id === null
            || $profile->section_id === null
            || $profile->shift_id === null
            || $profile->class_version_id === null
        ) {
            return;
        }

        $teacher = TeacherUser::where('email', 'teacher@tlap.test')->first();
        $academicYearId = AcademicYear::where('is_current', true)->value('id');

        $this->seedApplication($studentUser, $profile, $academicYearId, [
            'from_date' => now()->subDays(20)->toDateString(),
            'to_date' => now()->subDays(18)->toDateString(),
            'reason' => 'Family wedding function out of town.',
            'status' => 'approved',
            'teacher_comment' => 'Approved. Please share notes with a classmate for missed classes.',
        ], $teacher);

        $this->seedApplication($studentUser, $profile, $academicYearId, [
            'from_date' => now()->subDays(7)->toDateString(),
            'to_date' => now()->subDays(7)->toDateString(),
            'reason' => 'Feeling unwell, requesting a day off to rest.',
            'status' => 'rejected',
            'teacher_comment' => 'A half-day exam was scheduled that day — please submit a medical certificate instead.',
        ], $teacher);

        $this->seedApplication($studentUser, $profile, $academicYearId, [
            'from_date' => now()->addDays(5)->toDateString(),
            'to_date' => now()->addDays(6)->toDateString(),
            'reason' => 'Accompanying parents to a family event in another district.',
            'status' => 'pending',
            'teacher_comment' => null,
        ], $teacher);
    }

    /**
     * @param  array{from_date: string, to_date: string, reason: string, status: string, teacher_comment: ?string}  $attributes
     */
    private function seedApplication(StudentUser $studentUser, StudentProfile $profile, ?int $academicYearId, array $attributes, ?TeacherUser $teacher): void
    {
        $isReviewed = $attributes['status'] !== 'pending';

        $application = StudentLeaveApplication::updateOrCreate(
            ['student_profile_id' => $profile->id, 'from_date' => $attributes['from_date'], 'reason' => $attributes['reason']],
            [
                'school_id' => $profile->school_id,
                'district_id' => $profile->district_id,
                'class_id' => $profile->class_id,
                'section_id' => $profile->section_id,
                'shift_id' => $profile->shift_id,
                'class_version_id' => $profile->class_version_id,
                'academic_year_id' => $academicYearId,
                'to_date' => $attributes['to_date'],
                'status' => $attributes['status'],
                'teacher_comment' => $attributes['teacher_comment'],
                'reviewed_by_id' => $isReviewed ? $teacher?->id : null,
                'reviewed_at' => $isReviewed ? now()->subDays(1) : null,
            ],
        );

        // created_by_type/created_by_id are stamped automatically from
        // Auth::user() (see Auditable::bootAuditable()), which is empty
        // in a console seeder run — forced here instead, so this reads
        // the same as a real student-submitted application.
        $application->forceFill([
            'created_by_type' => $studentUser::class,
            'created_by_id' => $studentUser->id,
        ])->save();
    }
}
