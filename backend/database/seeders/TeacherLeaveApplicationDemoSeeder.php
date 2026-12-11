<?php

namespace Database\Seeders;

use App\Models\TeacherLeaveApplication;
use App\Models\TeacherUser;
use App\Models\User;
use Illuminate\Database\Seeder;

class TeacherLeaveApplicationDemoSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Three leave applications for the sample class teacher
     * (teacher@tlap.test, class_teacher of the sample student's "Main"
     * section): one approved and in effect right now — with a colleague
     * at the same school named as the substitute delegate, so
     * AttendancePolicy::isApprovedDelegateFor() has a real row to grant
     * that delegate attendance access through — one already rejected,
     * and one still pending. Reviewed by the sample school_admin, same
     * as a live review() call would stamp (teacher_leave_applications.
     * reviewed_by_id is a `users` FK, not teacher_users — the reviewer is
     * always a staff actor, never a TeacherUser).
     *
     * A no-op if its prerequisites (the sample teacher, a same-school
     * colleague to act as substitute, the sample school_admin) aren't
     * present.
     */
    public function run(): void
    {
        $teacher = TeacherUser::where('email', 'teacher@tlap.test')->first();

        if (! $teacher || $teacher->school_id === null) {
            return;
        }

        $delegate = TeacherUser::where('school_id', $teacher->school_id)
            ->where('id', '!=', $teacher->id)
            ->orderBy('id')
            ->first();

        $reviewer = User::where('email', 'school.admin@tlap.test')->first();

        $this->seedApplication($teacher, [
            'from_date' => now()->subDay()->toDateString(),
            'to_date' => now()->addDay()->toDateString(),
            'reason' => 'Medical leave — minor surgery recovery.',
            'status' => 'approved',
            'delegate_teacher_id' => $delegate?->id,
            'admin_comment' => 'Approved. Get well soon.',
        ], $reviewer);

        $this->seedApplication($teacher, [
            'from_date' => now()->subDays(15)->toDateString(),
            'to_date' => now()->subDays(14)->toDateString(),
            'reason' => 'Personal travel during a scheduled exam week.',
            'status' => 'rejected',
            'delegate_teacher_id' => null,
            'admin_comment' => 'Cannot approve leave during the exam proctoring schedule.',
        ], $reviewer);

        $this->seedApplication($teacher, [
            'from_date' => now()->addDays(10)->toDateString(),
            'to_date' => now()->addDays(11)->toDateString(),
            'reason' => 'Attending a sibling\'s wedding.',
            'status' => 'pending',
            'delegate_teacher_id' => $delegate?->id,
            'admin_comment' => null,
        ], null);
    }

    /**
     * @param  array{from_date: string, to_date: string, reason: string, status: string, delegate_teacher_id: ?int, admin_comment: ?string}  $attributes
     */
    private function seedApplication(TeacherUser $teacher, array $attributes, ?User $reviewer): void
    {
        $isReviewed = $attributes['status'] !== 'pending';

        $application = TeacherLeaveApplication::updateOrCreate(
            ['teacher_id' => $teacher->id, 'from_date' => $attributes['from_date'], 'reason' => $attributes['reason']],
            [
                'school_id' => $teacher->school_id,
                'district_id' => $teacher->district_id,
                'to_date' => $attributes['to_date'],
                'status' => $attributes['status'],
                'delegate_teacher_id' => $attributes['delegate_teacher_id'],
                'admin_comment' => $attributes['admin_comment'],
                'reviewed_by_id' => $isReviewed ? $reviewer?->id : null,
                'reviewed_at' => $isReviewed ? now()->subHours(6) : null,
            ],
        );

        // created_by_type/created_by_id are stamped automatically from
        // Auth::user() (see Auditable::bootAuditable()), which is empty
        // in a console seeder run — forced here instead, so this reads
        // the same as a real teacher-submitted application.
        $application->forceFill([
            'created_by_type' => $teacher::class,
            'created_by_id' => $teacher->id,
        ])->save();
    }
}
