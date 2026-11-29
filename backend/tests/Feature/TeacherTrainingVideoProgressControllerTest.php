<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\TeacherTrainingAssignment;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingVideo;
use App\Models\TeacherUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class TeacherTrainingVideoProgressControllerTest extends TestCase
{
    use CreatesAuthorizedActors, RefreshDatabase;

    public function test_store_is_forbidden_for_a_non_teacher_actor(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $video = TeacherTrainingVideo::create(['teacher_training_course_id' => $course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'a', 'title' => 'Intro', 'duration_seconds' => 100]);
        $actor = $this->actorWithNoPermissions();

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/teacher-training-videos/{$video->id}/progress", ['max_position_seconds' => 10])
            ->assertForbidden();
    }

    public function test_store_is_forbidden_for_a_teacher_not_assigned_to_the_courses_course(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $video = TeacherTrainingVideo::create(['teacher_training_course_id' => $course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'a', 'title' => 'Intro', 'duration_seconds' => 100]);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher-training-videos/{$video->id}/progress", ['max_position_seconds' => 10])
            ->assertForbidden();
    }

    public function test_store_updates_progress_and_flips_to_completed_at_threshold(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $video = TeacherTrainingVideo::create(['teacher_training_course_id' => $course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'a', 'title' => 'Intro', 'duration_seconds' => 100, 'completion_threshold_percent' => 90]);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);
        TeacherTrainingAssignment::create(['teacher_training_course_id' => $course->id, 'teacher_user_id' => $teacher->id, 'assigned_at' => now()]);

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher-training-videos/{$video->id}/progress", ['max_position_seconds' => 50])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress');

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher-training-videos/{$video->id}/progress", ['max_position_seconds' => 95])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');

        $this->assertDatabaseHas('teacher_training_video_progress', [
            'teacher_training_video_id' => $video->id, 'teacher_user_id' => $teacher->id, 'status' => 'completed', 'max_position_seconds' => 95,
        ]);
    }

    public function test_store_never_decreases_max_position(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $video = TeacherTrainingVideo::create(['teacher_training_course_id' => $course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'a', 'title' => 'Intro', 'duration_seconds' => 100]);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);
        TeacherTrainingAssignment::create(['teacher_training_course_id' => $course->id, 'teacher_user_id' => $teacher->id, 'assigned_at' => now()]);

        $this->actingAs($teacher, 'sanctum')->postJson("/api/v1/teacher-training-videos/{$video->id}/progress", ['max_position_seconds' => 80]);
        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher-training-videos/{$video->id}/progress", ['max_position_seconds' => 30])
            ->assertOk()
            ->assertJsonPath('data.max_position_seconds', 80);
    }
}
