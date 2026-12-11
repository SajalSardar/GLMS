<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\TeacherTrainingAssignment;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingExam;
use App\Models\TeacherTrainingExamAttempt;
use App\Models\TeacherTrainingMaterial;
use App\Models\TeacherTrainingVideo;
use App\Models\TeacherTrainingVideoProgress;
use App\Models\TeacherUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class TeacherTrainingMyCourseControllerTest extends TestCase
{
    use CreatesAuthorizedActors;
    use RefreshDatabase;

    public function test_index_lists_only_courses_the_teacher_is_assigned_to(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $assignedCourse = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Assigned', 'status' => 'published']);
        TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Not assigned', 'status' => 'published']);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);
        TeacherTrainingAssignment::create(['teacher_training_course_id' => $assignedCourse->id, 'teacher_user_id' => $teacher->id, 'assigned_at' => now()]);

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/teacher-training/my-courses')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Assigned');
    }

    public function test_index_includes_the_date_range_and_exam_status(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);

        $courseWithoutExam = TeacherTrainingCourse::create([
            'teacher_training_course_level_id' => $level->id, 'title' => 'No Exam', 'status' => 'published',
            'from_date' => '2027-01-01', 'to_date' => '2027-01-31',
        ]);
        TeacherTrainingAssignment::create(['teacher_training_course_id' => $courseWithoutExam->id, 'teacher_user_id' => $teacher->id, 'assigned_at' => now()]);

        $courseNotAttempted = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Not Attempted', 'status' => 'published']);
        TeacherTrainingExam::create(['teacher_training_course_id' => $courseNotAttempted->id, 'status' => 'published']);
        TeacherTrainingAssignment::create(['teacher_training_course_id' => $courseNotAttempted->id, 'teacher_user_id' => $teacher->id, 'assigned_at' => now()]);

        $coursePassed = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Passed', 'status' => 'published']);
        $passedExam = TeacherTrainingExam::create(['teacher_training_course_id' => $coursePassed->id, 'status' => 'published']);
        TeacherTrainingExamAttempt::create([
            'teacher_training_exam_id' => $passedExam->id, 'teacher_user_id' => $teacher->id, 'attempt_number' => 1,
            'status' => 'submitted', 'started_at' => now(), 'submitted_at' => now(), 'score' => 90, 'total_possible_marks' => 100, 'passed' => true,
        ]);
        TeacherTrainingAssignment::create(['teacher_training_course_id' => $coursePassed->id, 'teacher_user_id' => $teacher->id, 'assigned_at' => now()]);

        $response = $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/teacher-training/my-courses')
            ->assertOk();

        $byTitle = collect($response->json('data'))->keyBy('title');
        $this->assertSame('2027-01-01', $byTitle['No Exam']['from_date']);
        $this->assertSame('2027-01-31', $byTitle['No Exam']['to_date']);
        $this->assertNull($byTitle['No Exam']['exam_status']);
        $this->assertSame('not_attempted', $byTitle['Not Attempted']['exam_status']);
        $this->assertSame('passed', $byTitle['Passed']['exam_status']);
    }

    public function test_index_is_forbidden_for_a_non_teacher_actor(): void
    {
        $actor = $this->actorWithNoPermissions();

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/v1/teacher-training/my-courses')
            ->assertForbidden();
    }

    public function test_show_is_forbidden_for_a_teacher_not_assigned_to_the_course(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course', 'status' => 'published']);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);

        $this->actingAs($teacher, 'sanctum')
            ->getJson("/api/v1/teacher-training-courses/{$course->id}/mine")
            ->assertForbidden();
    }

    public function test_show_includes_videos_progress_and_exam_lock_state(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course', 'status' => 'published']);
        $video = TeacherTrainingVideo::create(['teacher_training_course_id' => $course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'a', 'title' => 'Intro']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id, 'status' => 'published']);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);
        TeacherTrainingAssignment::create(['teacher_training_course_id' => $course->id, 'teacher_user_id' => $teacher->id, 'assigned_at' => now()]);

        $this->actingAs($teacher, 'sanctum')
            ->getJson("/api/v1/teacher-training-courses/{$course->id}/mine")
            ->assertOk()
            ->assertJsonPath('data.videos.0.id', $video->id)
            ->assertJsonPath('data.videos.0.progress_status', 'not_started')
            ->assertJsonPath('data.exam.is_takeable', false);

        TeacherTrainingVideoProgress::create(['teacher_training_video_id' => $video->id, 'teacher_user_id' => $teacher->id, 'status' => 'completed', 'completed_at' => now()]);

        $this->actingAs($teacher, 'sanctum')
            ->getJson("/api/v1/teacher-training-courses/{$course->id}/mine")
            ->assertOk()
            ->assertJsonPath('data.exam.is_takeable', true);
    }

    public function test_show_includes_a_signed_stream_url_for_an_uploaded_video(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course', 'status' => 'published']);
        $video = TeacherTrainingVideo::create([
            'teacher_training_course_id' => $course->id, 'source_type' => 'upload',
            'stored_path' => 'teacher-training-videos/1/x.mp4', 'disk' => 'local', 'mime_type' => 'video/mp4',
            'size_bytes' => 10, 'title' => 'Uploaded',
        ]);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);
        TeacherTrainingAssignment::create(['teacher_training_course_id' => $course->id, 'teacher_user_id' => $teacher->id, 'assigned_at' => now()]);

        $response = $this->actingAs($teacher, 'sanctum')
            ->getJson("/api/v1/teacher-training-courses/{$course->id}/mine")
            ->assertOk();

        $this->assertStringContainsString('/teacher-training-videos/'.$video->id.'/stream', $response->json('data.videos.0.stream_url'));
        $this->assertStringContainsString('signature=', $response->json('data.videos.0.stream_url'));
    }

    public function test_show_includes_a_signed_download_url_for_each_material(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course', 'status' => 'published']);
        $video = TeacherTrainingVideo::create([
            'teacher_training_course_id' => $course->id, 'source_type' => 'youtube',
            'youtube_video_id' => 'dQw4w9WgXcQ', 'title' => 'Intro', 'duration_seconds' => 600,
        ]);
        $material = TeacherTrainingMaterial::create([
            'teacher_training_video_id' => $video->id, 'type' => 'pdf', 'title' => 'Handout',
            'original_filename' => 'handout.pdf', 'stored_path' => 'teacher-training-materials/1/x.pdf',
            'disk' => 'local', 'mime_type' => 'application/pdf', 'size_bytes' => 10,
        ]);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);
        TeacherTrainingAssignment::create(['teacher_training_course_id' => $course->id, 'teacher_user_id' => $teacher->id, 'assigned_at' => now()]);

        $response = $this->actingAs($teacher, 'sanctum')
            ->getJson("/api/v1/teacher-training-courses/{$course->id}/mine")
            ->assertOk()
            ->assertJsonPath('data.videos.0.materials.0.title', 'Handout');

        $downloadUrl = $response->json('data.videos.0.materials.0.download_url');
        $this->assertStringContainsString('/teacher-training-materials/'.$material->id.'/download', $downloadUrl);
        $this->assertStringContainsString('signature=', $downloadUrl);

        // The URL the teacher is handed must actually work.
        Storage::fake('local');
        Storage::disk('local')->put('teacher-training-materials/1/x.pdf', 'pdf-bytes');
        $this->get($downloadUrl)->assertOk();
    }
}
