<?php

namespace Tests\Feature;

use App\Models\ClassVersion;
use App\Models\District;
use App\Models\Division;
use App\Models\Guardian;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Shift;
use App\Models\StudentProfile;
use App\Models\StudentUser;
use App\Models\Subject;
use App\Models\SubjectTeacherAssignment;
use App\Models\TeacherLeaveApplication;
use App\Models\Upazila;
use App\Models\Version;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class StudentProfileMyStudentsTest extends TestCase
{
    use CreatesAuthorizedActors;
    use RefreshDatabase;

    private School $school;

    private Section $section;

    private Shift $shift;

    private ClassVersion $version;

    protected function setUp(): void
    {
        parent::setUp();

        $division = Division::create(['name' => 'Division', 'bn_name' => 'বিভাগ']);
        $district = District::create(['division_id' => $division->id, 'name' => 'District', 'bn_name' => 'জেলা']);
        $upazila = Upazila::create(['district_id' => $district->id, 'name' => 'Upazila', 'bn_name' => 'উপজেলা']);
        $this->school = School::create(['division_id' => $division->id, 'district_id' => $district->id, 'upazila_id' => $upazila->id, 'name' => 'School']);

        $class = SchoolClass::create(['name' => 'Class 6']);
        $this->version = ClassVersion::create(['class_id' => $class->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'version_id' => Version::where('name', 'Bangla')->value('id')]);
        $this->shift = Shift::create(['class_version_id' => $this->version->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'name' => 'Day Shift', 'start_time' => '08:00', 'end_time' => '13:00', 'days_of_week' => ['sunday']]);
        $this->section = Section::create(['shift_id' => $this->shift->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'name' => 'Main']);
    }

    private function studentInSection(Section $section, ?string $rollNumber = '1'): StudentProfile
    {
        $student = StudentUser::factory()->create(['school_id' => $this->school->id, 'district_id' => $this->school->district_id]);

        return StudentProfile::create([
            'user_id' => $student->id,
            'school_id' => $this->school->id,
            'district_id' => $this->school->district_id,
            'class_id' => $section->shift->classVersion->class_id,
            'section_id' => $section->id,
            'shift_id' => $section->shift_id,
            'class_version_id' => $section->shift->class_version_id,
            'roll_number' => $rollNumber,
        ]);
    }

    public function test_the_class_teacher_sees_students_from_their_own_section(): void
    {
        $classTeacher = $this->teacherActorWithPermissions([], $this->school->id, $this->school->district_id);
        $this->section->update(['class_teacher_id' => $classTeacher->id]);

        $profile = $this->studentInSection($this->section);

        $this->actingAs($classTeacher, 'sanctum')
            ->getJson('/api/v1/student-profiles/my-students')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.student_profile_id', $profile->id)
            ->assertJsonPath('data.0.name', $profile->user->name)
            ->assertJsonPath('data.0.section_id', $this->section->id);
    }

    public function test_a_subject_teacher_sees_students_from_their_assigned_section(): void
    {
        $subject = Subject::create(['name' => 'Math']);
        $subjectTeacher = $this->teacherActorWithPermissions([], $this->school->id, $this->school->district_id);
        SubjectTeacherAssignment::create([
            'section_id' => $this->section->id,
            'subject_id' => $subject->id,
            'teacher_id' => $subjectTeacher->id,
            'school_id' => $this->school->id,
            'district_id' => $this->school->district_id,
        ]);

        $profile = $this->studentInSection($this->section);

        $this->actingAs($subjectTeacher, 'sanctum')
            ->getJson('/api/v1/student-profiles/my-students')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.student_profile_id', $profile->id);
    }

    public function test_a_delegate_teacher_sees_students_from_the_section_they_are_covering(): void
    {
        $classTeacher = $this->teacherActorWithPermissions([], $this->school->id, $this->school->district_id);
        $this->section->update(['class_teacher_id' => $classTeacher->id]);
        $profile = $this->studentInSection($this->section);

        $delegate = $this->teacherActorWithPermissions([], $this->school->id, $this->school->district_id);
        TeacherLeaveApplication::create([
            'teacher_id' => $classTeacher->id,
            'school_id' => $this->school->id,
            'district_id' => $this->school->district_id,
            'from_date' => now()->subDay(),
            'to_date' => now()->addDay(),
            'reason' => 'Sick leave',
            'status' => 'approved',
            'delegate_teacher_id' => $delegate->id,
        ]);

        $this->actingAs($delegate, 'sanctum')
            ->getJson('/api/v1/student-profiles/my-students')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.student_profile_id', $profile->id);
    }

    /**
     * The delegate window is date-bound — a substitute only gains access
     * while today falls inside their approved leave application's
     * from_date/to_date. Same boundary AttendanceDelegationTest::
     * test_a_delegate_cannot_record_outside_the_leave_date_range() pins
     * for the record() path.
     */
    public function test_a_delegate_teacher_sees_no_students_outside_the_leave_date_range(): void
    {
        $classTeacher = $this->teacherActorWithPermissions([], $this->school->id, $this->school->district_id);
        $this->section->update(['class_teacher_id' => $classTeacher->id]);
        $this->studentInSection($this->section);

        $substitute = $this->teacherActorWithPermissions([], $this->school->id, $this->school->district_id);
        TeacherLeaveApplication::create([
            'teacher_id' => $classTeacher->id,
            'school_id' => $this->school->id,
            'district_id' => $this->school->district_id,
            'from_date' => now()->addDays(5)->toDateString(),
            'to_date' => now()->addDays(7)->toDateString(),
            'reason' => 'Sick',
            'status' => 'approved',
            'delegate_teacher_id' => $substitute->id,
        ]);

        $this->actingAs($substitute, 'sanctum')
            ->getJson('/api/v1/student-profiles/my-students')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_a_teacher_with_no_relation_to_any_section_sees_no_students(): void
    {
        $this->studentInSection($this->section);

        $unrelatedTeacher = $this->teacherActorWithPermissions([], $this->school->id, $this->school->district_id);

        $this->actingAs($unrelatedTeacher, 'sanctum')
            ->getJson('/api/v1/student-profiles/my-students')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_results_from_multiple_assigned_sections_are_combined(): void
    {
        $teacher = $this->teacherActorWithPermissions([], $this->school->id, $this->school->district_id);
        $this->section->update(['class_teacher_id' => $teacher->id]);
        $profileInOwnSection = $this->studentInSection($this->section);

        $otherSection = Section::create(['shift_id' => $this->shift->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'name' => 'Section B']);
        $subject = Subject::create(['name' => 'Math']);
        SubjectTeacherAssignment::create([
            'section_id' => $otherSection->id,
            'subject_id' => $subject->id,
            'teacher_id' => $teacher->id,
            'school_id' => $this->school->id,
            'district_id' => $this->school->district_id,
        ]);
        $profileInOtherSection = $this->studentInSection($otherSection, '2');

        $response = $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/student-profiles/my-students')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $ids = collect($response->json('data'))->pluck('student_profile_id');
        $this->assertTrue($ids->contains($profileInOwnSection->id));
        $this->assertTrue($ids->contains($profileInOtherSection->id));
    }

    /**
     * Returned rows carry the Class/Version/Shift/Section labels the
     * Teacher Portal's cascade filter derives its options from — a
     * missing field here would silently break that filter, not just this
     * list.
     */
    public function test_a_returned_row_carries_the_denormalized_class_version_shift_section_labels(): void
    {
        $classTeacher = $this->teacherActorWithPermissions([], $this->school->id, $this->school->district_id);
        $this->section->update(['class_teacher_id' => $classTeacher->id]);
        $this->studentInSection($this->section);

        $this->actingAs($classTeacher, 'sanctum')
            ->getJson('/api/v1/student-profiles/my-students')
            ->assertOk()
            ->assertJsonPath('data.0.class_id', $this->version->class_id)
            ->assertJsonPath('data.0.class_version_id', $this->version->id)
            ->assertJsonPath('data.0.shift_id', $this->shift->id)
            ->assertJsonPath('data.0.section_id', $this->section->id)
            ->assertJsonPath('data.0.section_name', $this->section->name);
    }

    /**
     * The teacher-portal view-details modal needs the full profile (not
     * just the list columns) plus the student's guardians — this payload
     * is the only source for that modal, there's no separate show
     * endpoint, so every field it reads must be present here.
     */
    public function test_a_returned_row_carries_the_full_profile_and_guardians(): void
    {
        $classTeacher = $this->teacherActorWithPermissions([], $this->school->id, $this->school->district_id);
        $this->section->update(['class_teacher_id' => $classTeacher->id]);
        $profile = $this->studentInSection($this->section);
        $profile->update([
            'student_id' => 'STU-0099',
            'admission_date' => '2026-01-10',
            'date_of_birth' => '2015-05-20',
            'blood_group' => 'O+',
            'present_address' => '123 Present Rd',
            'permanent_address' => '456 Permanent Rd',
        ]);
        $profile->user->update(['email' => 'student99@example.com']);

        $guardian = Guardian::create(['name' => 'Guardian One', 'phone' => '01700000099', 'email' => 'guardian@example.com']);
        $guardian->students()->attach($profile->id, ['relation' => 'father', 'is_primary' => true]);

        $this->actingAs($classTeacher, 'sanctum')
            ->getJson('/api/v1/student-profiles/my-students')
            ->assertOk()
            ->assertJsonPath('data.0.email', 'student99@example.com')
            ->assertJsonPath('data.0.student_id', 'STU-0099')
            ->assertJsonPath('data.0.admission_date', '2026-01-10')
            ->assertJsonPath('data.0.date_of_birth', '2015-05-20')
            ->assertJsonPath('data.0.blood_group', 'O+')
            ->assertJsonPath('data.0.present_address', '123 Present Rd')
            ->assertJsonPath('data.0.permanent_address', '456 Permanent Rd')
            ->assertJsonPath('data.0.school_name', $this->school->name)
            ->assertJsonPath('data.0.guardians.0.name', 'Guardian One')
            ->assertJsonPath('data.0.guardians.0.phone', '01700000099')
            ->assertJsonPath('data.0.guardians.0.email', 'guardian@example.com')
            ->assertJsonPath('data.0.guardians.0.relation', 'father')
            ->assertJsonPath('data.0.guardians.0.is_primary', true);
    }

    public function test_a_non_teacher_actor_cannot_call_this_endpoint(): void
    {
        $this->studentInSection($this->section);

        $schoolAdmin = $this->actorWithPermissions(['student_profiles.view'], $this->school->id, $this->school->district_id);

        $this->actingAs($schoolAdmin, 'sanctum')
            ->getJson('/api/v1/student-profiles/my-students')
            ->assertForbidden();
    }
}
