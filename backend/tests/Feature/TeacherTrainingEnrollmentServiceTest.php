<?php

namespace Tests\Feature;

use App\Models\District;
use App\Models\Division;
use App\Models\Role;
use App\Models\School;
use App\Models\TeacherTrainingAssignment;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherUser;
use App\Models\Upazila;
use App\Services\TeacherTrainingEnrollmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTrainingEnrollmentServiceTest extends TestCase
{
    use RefreshDatabase;

    private function makeSchool(string $level): School
    {
        $division = Division::create(['name' => 'Division', 'bn_name' => 'বিভাগ']);
        $district = District::create(['division_id' => $division->id, 'name' => 'District', 'bn_name' => 'জেলা']);
        $upazila = Upazila::create(['district_id' => $district->id, 'name' => 'Upazila', 'bn_name' => 'উপজেলা']);

        return School::create([
            'division_id' => $division->id,
            'district_id' => $district->id,
            'upazila_id' => $upazila->id,
            'name' => 'School '.$level,
            'level' => $level,
        ]);
    }

    private function makeTeacher(School $school): TeacherUser
    {
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);

        return TeacherUser::factory()->create(['role_id' => $role->id, 'school_id' => $school->id]);
    }

    public function test_sync_for_course_enrolls_every_teacher_at_the_matching_level_only(): void
    {
        $secondaryLevel = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        TeacherTrainingCourseLevel::create(['code' => 'primary', 'name' => 'Primary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $secondaryLevel->id, 'title' => 'Course', 'status' => 'published']);

        $secondaryTeacher = $this->makeTeacher($this->makeSchool('secondary'));
        $primaryTeacher = $this->makeTeacher($this->makeSchool('primary'));

        app(TeacherTrainingEnrollmentService::class)->syncForCourse($course);

        $this->assertDatabaseHas('teacher_training_assignments', [
            'teacher_training_course_id' => $course->id,
            'teacher_user_id' => $secondaryTeacher->id,
        ]);
        $this->assertDatabaseMissing('teacher_training_assignments', [
            'teacher_training_course_id' => $course->id,
            'teacher_user_id' => $primaryTeacher->id,
        ]);
    }

    public function test_sync_for_course_is_additive_and_idempotent(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course', 'status' => 'published']);
        $teacher = $this->makeTeacher($this->makeSchool('secondary'));

        $service = app(TeacherTrainingEnrollmentService::class);
        $service->syncForCourse($course);
        $service->syncForCourse($course);

        $this->assertSame(1, TeacherTrainingAssignment::where('teacher_training_course_id', $course->id)
            ->where('teacher_user_id', $teacher->id)->count());
    }

    public function test_sync_for_teacher_enrolls_into_every_published_course_at_their_level(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $publishedCourse = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Published', 'status' => 'published']);
        $draftCourse = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Draft', 'status' => 'draft']);
        $teacher = $this->makeTeacher($this->makeSchool('secondary'));

        app(TeacherTrainingEnrollmentService::class)->syncForTeacher($teacher);

        $this->assertDatabaseHas('teacher_training_assignments', [
            'teacher_training_course_id' => $publishedCourse->id,
            'teacher_user_id' => $teacher->id,
        ]);
        $this->assertDatabaseMissing('teacher_training_assignments', [
            'teacher_training_course_id' => $draftCourse->id,
            'teacher_user_id' => $teacher->id,
        ]);
    }

    public function test_assignment_is_never_removed_when_teacher_school_level_changes(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course', 'status' => 'published']);
        $school = $this->makeSchool('secondary');
        $teacher = $this->makeTeacher($school);

        app(TeacherTrainingEnrollmentService::class)->syncForCourse($course);
        $school->update(['level' => 'primary']);
        app(TeacherTrainingEnrollmentService::class)->syncForTeacher($teacher->refresh());

        $this->assertDatabaseHas('teacher_training_assignments', [
            'teacher_training_course_id' => $course->id,
            'teacher_user_id' => $teacher->id,
        ]);
    }

    public function test_creating_a_teacher_triggers_automatic_enrollment(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course', 'status' => 'published']);
        $school = $this->makeSchool('secondary');

        $teacher = $this->makeTeacher($school);

        $this->assertDatabaseHas('teacher_training_assignments', [
            'teacher_training_course_id' => $course->id,
            'teacher_user_id' => $teacher->id,
        ]);
    }

    public function test_changing_a_schools_level_triggers_automatic_enrollment_for_its_teachers(): void
    {
        $primaryLevel = TeacherTrainingCourseLevel::create(['code' => 'primary', 'name' => 'Primary']);
        $secondaryLevel = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $secondaryCourse = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $secondaryLevel->id, 'title' => 'Secondary course', 'status' => 'published']);
        TeacherTrainingCourseLevel::class;

        $school = $this->makeSchool('primary');
        $teacher = $this->makeTeacher($school);

        $this->assertDatabaseMissing('teacher_training_assignments', [
            'teacher_training_course_id' => $secondaryCourse->id,
            'teacher_user_id' => $teacher->id,
        ]);

        $school->update(['level' => 'secondary']);

        $this->assertDatabaseHas('teacher_training_assignments', [
            'teacher_training_course_id' => $secondaryCourse->id,
            'teacher_user_id' => $teacher->id,
        ]);
    }
}
