<?php

namespace Tests\Feature;

use App\Models\District;
use App\Models\Division;
use App\Models\Role;
use App\Models\School;
use App\Models\TeacherTrainingAssignment;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingVideo;
use App\Models\TeacherUser;
use App\Models\Upazila;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class TeacherTrainingCourseControllerTest extends TestCase
{
    use CreatesAuthorizedActors;
    use RefreshDatabase;

    private TeacherTrainingCourseLevel $level;

    protected function setUp(): void
    {
        parent::setUp();
        $this->level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
    }

    public function test_store_requires_the_create_permission(): void
    {
        $denied = $this->actorWithNoPermissions();
        $this->actingAs($denied, 'sanctum')
            ->postJson('/api/v1/teacher-training-courses', ['teacher_training_course_level_id' => $this->level->id, 'title' => 'Course'])
            ->assertForbidden();
    }

    public function test_store_creates_a_draft_course(): void
    {
        $trainer = $this->actorWithPermissions(['teacher_training_courses.create']);

        $this->actingAs($trainer, 'sanctum')
            ->postJson('/api/v1/teacher-training-courses', ['teacher_training_course_level_id' => $this->level->id, 'title' => 'Classroom Management'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.title', 'Classroom Management');
    }

    public function test_store_accepts_a_from_date_and_to_date(): void
    {
        $trainer = $this->actorWithPermissions(['teacher_training_courses.create']);

        $this->actingAs($trainer, 'sanctum')
            ->postJson('/api/v1/teacher-training-courses', [
                'teacher_training_course_level_id' => $this->level->id,
                'title' => 'Classroom Management',
                'from_date' => '2027-01-01',
                'to_date' => '2027-01-31',
            ])
            ->assertCreated()
            ->assertJsonPath('data.from_date', '2027-01-01')
            ->assertJsonPath('data.to_date', '2027-01-31');
    }

    public function test_store_rejects_a_to_date_before_the_from_date(): void
    {
        $trainer = $this->actorWithPermissions(['teacher_training_courses.create']);

        $this->actingAs($trainer, 'sanctum')
            ->postJson('/api/v1/teacher-training-courses', [
                'teacher_training_course_level_id' => $this->level->id,
                'title' => 'Classroom Management',
                'from_date' => '2027-01-31',
                'to_date' => '2027-01-01',
            ])
            ->assertInvalid(['to_date']);
    }

    public function test_update_can_change_the_date_range(): void
    {
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $this->level->id, 'title' => 'Course']);
        $trainer = $this->actorWithPermissions(['teacher_training_courses.update']);

        $this->actingAs($trainer, 'sanctum')
            ->putJson("/api/v1/teacher-training-courses/{$course->id}", [
                'from_date' => '2027-02-01',
                'to_date' => '2027-02-28',
            ])
            ->assertOk()
            ->assertJsonPath('data.from_date', '2027-02-01')
            ->assertJsonPath('data.to_date', '2027-02-28');
    }

    public function test_publish_requires_the_publish_permission_and_enrolls_matching_teachers(): void
    {
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $this->level->id, 'title' => 'Course']);
        $division = Division::create(['name' => 'Division', 'bn_name' => 'বিভাগ']);
        $district = District::create(['division_id' => $division->id, 'name' => 'District', 'bn_name' => 'জেলা']);
        $upazila = Upazila::create(['district_id' => $district->id, 'name' => 'Upazila', 'bn_name' => 'উপজেলা']);
        $school = School::create(['division_id' => $division->id, 'district_id' => $district->id, 'upazila_id' => $upazila->id, 'name' => 'Secondary School', 'level' => 'secondary']);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id, 'school_id' => $school->id]);

        $denied = $this->actorWithNoPermissions();
        $this->actingAs($denied, 'sanctum')->postJson("/api/v1/teacher-training-courses/{$course->id}/publish")->assertForbidden();

        $trainer = $this->actorWithPermissions(['teacher_training_courses.publish']);
        $this->actingAs($trainer, 'sanctum')
            ->postJson("/api/v1/teacher-training-courses/{$course->id}/publish")
            ->assertOk()
            ->assertJsonPath('data.status', 'published');

        $this->assertDatabaseHas('teacher_training_assignments', [
            'teacher_training_course_id' => $course->id,
            'teacher_user_id' => $teacher->id,
        ]);
    }

    public function test_publish_enrolls_teachers_from_other_schools_even_when_the_publisher_is_school_scoped(): void
    {
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $this->level->id, 'title' => 'Course']);
        $division = Division::create(['name' => 'Division', 'bn_name' => 'বিভাগ']);
        $district = District::create(['division_id' => $division->id, 'name' => 'District', 'bn_name' => 'জেলা']);
        $upazila = Upazila::create(['district_id' => $district->id, 'name' => 'Upazila', 'bn_name' => 'উপজেলা']);
        $publisherSchool = School::create(['division_id' => $division->id, 'district_id' => $district->id, 'upazila_id' => $upazila->id, 'name' => 'Publisher School', 'level' => 'secondary']);
        $otherSchool = School::create(['division_id' => $division->id, 'district_id' => $district->id, 'upazila_id' => $upazila->id, 'name' => 'Other School', 'level' => 'secondary']);

        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $otherSchoolTeacher = TeacherUser::factory()->create(['role_id' => $role->id, 'school_id' => $otherSchool->id]);

        // A trainer that happens to be school-scoped. Eligibility for a
        // national training course must not narrow to the publisher's own
        // school, so TeacherTrainingEnrollmentService runs outside TenantScope.
        $trainer = $this->actorWithPermissions(['teacher_training_courses.publish'], $publisherSchool->id);

        $this->actingAs($trainer, 'sanctum')
            ->postJson("/api/v1/teacher-training-courses/{$course->id}/publish")
            ->assertOk();

        $this->assertDatabaseHas('teacher_training_assignments', [
            'teacher_training_course_id' => $course->id,
            'teacher_user_id' => $otherSchoolTeacher->id,
        ]);
    }

    public function test_progress_roster_lists_every_assigned_teacher(): void
    {
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $this->level->id, 'title' => 'Course', 'status' => 'published']);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);
        TeacherTrainingAssignment::create(['teacher_training_course_id' => $course->id, 'teacher_user_id' => $teacher->id, 'assigned_at' => now()]);

        $viewer = $this->actorWithPermissions(['teacher_training_courses.view']);

        $this->actingAs($viewer, 'sanctum')
            ->getJson("/api/v1/teacher-training-courses/{$course->id}/progress")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.teacher_user_id', $teacher->id)
            ->assertJsonPath('data.0.video_progress_percent', 100)
            ->assertJsonPath('data.0.passed', false);
    }

    public function test_index_and_show_require_the_view_permission(): void
    {
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $this->level->id, 'title' => 'Course']);

        $denied = $this->actorWithNoPermissions();
        $this->actingAs($denied, 'sanctum')->getJson('/api/v1/teacher-training-courses')->assertForbidden();
        $this->actingAs($denied, 'sanctum')->getJson("/api/v1/teacher-training-courses/{$course->id}")->assertForbidden();

        $viewer = $this->actorWithPermissions(['teacher_training_courses.view']);
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/teacher-training-courses')->assertOk();
        $this->actingAs($viewer, 'sanctum')
            ->getJson("/api/v1/teacher-training-courses/{$course->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $course->id);
    }

    public function test_show_includes_the_courses_videos(): void
    {
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $this->level->id, 'title' => 'Course']);
        TeacherTrainingVideo::create(['teacher_training_course_id' => $course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'a', 'title' => 'Intro']);
        $viewer = $this->actorWithPermissions(['teacher_training_courses.view']);

        $this->actingAs($viewer, 'sanctum')
            ->getJson("/api/v1/teacher-training-courses/{$course->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.videos')
            ->assertJsonPath('data.videos.0.title', 'Intro');
    }
}
