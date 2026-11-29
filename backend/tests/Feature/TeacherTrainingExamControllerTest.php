<?php

namespace Tests\Feature;

use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingExam;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class TeacherTrainingExamControllerTest extends TestCase
{
    use CreatesAuthorizedActors;
    use RefreshDatabase;

    private TeacherTrainingCourse $course;

    protected function setUp(): void
    {
        parent::setUp();
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $this->course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
    }

    public function test_show_returns_null_data_when_no_exam_configured_yet(): void
    {
        $viewer = $this->actorWithPermissions(['teacher_training_exams.view']);
        $this->actingAs($viewer, 'sanctum')
            ->getJson("/api/v1/teacher-training-courses/{$this->course->id}/exam")
            ->assertOk()
            ->assertJsonPath('data', null);
    }

    public function test_update_requires_the_update_permission_and_creates_on_first_save(): void
    {
        $denied = $this->actorWithNoPermissions();
        $this->actingAs($denied, 'sanctum')
            ->putJson("/api/v1/teacher-training-courses/{$this->course->id}/exam", ['pass_mark_percent' => 70])
            ->assertForbidden();

        $trainer = $this->actorWithPermissions(['teacher_training_exams.update']);
        $this->actingAs($trainer, 'sanctum')
            ->putJson("/api/v1/teacher-training-courses/{$this->course->id}/exam", ['pass_mark_percent' => 70, 'time_limit_minutes' => 20, 'max_attempts' => 3])
            ->assertOk()
            ->assertJsonPath('data.pass_mark_percent', 70)
            ->assertJsonPath('data.max_attempts', 3);

        $this->assertDatabaseCount('teacher_training_exams', 1);
    }

    public function test_publish_requires_the_publish_permission(): void
    {
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $this->course->id]);

        $denied = $this->actorWithNoPermissions();
        $this->actingAs($denied, 'sanctum')
            ->postJson("/api/v1/teacher-training-courses/{$this->course->id}/exam/publish")
            ->assertForbidden();

        $trainer = $this->actorWithPermissions(['teacher_training_exams.publish']);
        $this->actingAs($trainer, 'sanctum')
            ->postJson("/api/v1/teacher-training-courses/{$this->course->id}/exam/publish")
            ->assertOk()
            ->assertJsonPath('data.status', 'published');
    }
}
