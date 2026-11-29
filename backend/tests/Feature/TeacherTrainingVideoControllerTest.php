<?php

namespace Tests\Feature;

use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingVideo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class TeacherTrainingVideoControllerTest extends TestCase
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

    public function test_store_requires_the_create_permission(): void
    {
        $denied = $this->actorWithNoPermissions();
        $this->actingAs($denied, 'sanctum')
            ->postJson('/api/v1/teacher-training-videos', [
                'teacher_training_course_id' => $this->course->id,
                'source_type' => 'youtube',
                'youtube_video_id' => 'dQw4w9WgXcQ',
                'title' => 'Intro',
            ])
            ->assertForbidden();
    }

    public function test_store_a_youtube_video(): void
    {
        $trainer = $this->actorWithPermissions(['teacher_training_videos.create']);

        $this->actingAs($trainer, 'sanctum')
            ->postJson('/api/v1/teacher-training-videos', [
                'teacher_training_course_id' => $this->course->id,
                'source_type' => 'youtube',
                'youtube_video_id' => 'dQw4w9WgXcQ',
                'title' => 'Intro',
                'duration_seconds' => 600,
            ])
            ->assertCreated()
            ->assertJsonPath('data.source_type', 'youtube')
            ->assertJsonPath('data.youtube_video_id', 'dQw4w9WgXcQ');
    }

    public function test_store_rejects_a_video_without_a_duration(): void
    {
        $trainer = $this->actorWithPermissions(['teacher_training_videos.create']);

        $this->actingAs($trainer, 'sanctum')
            ->postJson('/api/v1/teacher-training-videos', [
                'teacher_training_course_id' => $this->course->id,
                'source_type' => 'youtube',
                'youtube_video_id' => 'dQw4w9WgXcQ',
                'title' => 'Intro',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('duration_seconds');
    }

    public function test_store_an_uploaded_video_file(): void
    {
        Storage::fake('local');
        $trainer = $this->actorWithPermissions(['teacher_training_videos.create']);

        // UploadedFile::fake()->create()'s $mimeType argument only feeds
        // Testing\File::getMimeType() (the content-sniffed guess); the
        // controller reads getClientMimeType() (the browser-declared
        // type), which Testing\File locks in at construction time from
        // Symfony's extension-based guess — 'application/mp4' for a
        // ".mp4" name, not 'video/mp4'. Construct the UploadedFile
        // directly so its client-declared MIME type matches what a real
        // browser upload of an mp4 file would send.
        $tmpPath = tempnam(sys_get_temp_dir(), 'video');
        // A minimal ISO-BMFF "ftyp" box so finfo-based content sniffing
        // (used by the "mimes:mp4,mov,webm" validation rule's
        // guessExtension() check) also recognizes this as an mp4 file.
        file_put_contents($tmpPath, "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42mp41".str_repeat("\x00", 1000 * 1024));
        $file = new UploadedFile($tmpPath, 'lesson.mp4', 'video/mp4', null, true);

        $this->actingAs($trainer, 'sanctum')
            ->post('/api/v1/teacher-training-videos', [
                'teacher_training_course_id' => $this->course->id,
                'source_type' => 'upload',
                'title' => 'Uploaded lesson',
                'duration_seconds' => 600,
                'file' => $file,
            ])
            ->assertCreated()
            ->assertJsonPath('data.source_type', 'upload')
            ->assertJsonPath('data.mime_type', 'video/mp4');

        Storage::disk('local')->assertExists("teacher-training-videos/{$this->course->id}");
    }

    public function test_store_rejects_youtube_without_a_video_id(): void
    {
        $trainer = $this->actorWithPermissions(['teacher_training_videos.create']);

        $this->actingAs($trainer, 'sanctum')
            ->postJson('/api/v1/teacher-training-videos', [
                'teacher_training_course_id' => $this->course->id,
                'source_type' => 'youtube',
                'title' => 'Intro',
            ])
            ->assertUnprocessable();
    }

    public function test_destroy_requires_the_delete_permission(): void
    {
        $video = TeacherTrainingVideo::create([
            'teacher_training_course_id' => $this->course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'a', 'title' => 'Intro',
        ]);
        $denied = $this->actorWithNoPermissions();
        $this->actingAs($denied, 'sanctum')->deleteJson("/api/v1/teacher-training-videos/{$video->id}")->assertForbidden();

        $trainer = $this->actorWithPermissions(['teacher_training_videos.delete']);
        $this->actingAs($trainer, 'sanctum')->deleteJson("/api/v1/teacher-training-videos/{$video->id}")->assertNoContent();
    }

    public function test_stream_returns_the_file_for_a_validly_signed_request_against_an_uploaded_video(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('teacher-training-videos/1/lesson.mp4', 'fake-video-bytes');
        $video = TeacherTrainingVideo::create([
            'teacher_training_course_id' => $this->course->id, 'source_type' => 'upload',
            'stored_path' => 'teacher-training-videos/1/lesson.mp4', 'disk' => 'local', 'mime_type' => 'video/mp4',
            'size_bytes' => 10, 'title' => 'Uploaded',
        ]);

        $url = URL::temporarySignedRoute(
            'teacher-training-videos.stream',
            now()->addMinutes(5),
            ['teacher_training_video' => $video->id]
        );

        $this->get($url)->assertOk()->assertHeader('accept-ranges', 'bytes');
    }

    public function test_stream_serves_a_byte_range_so_seeking_and_resuming_work(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('teacher-training-videos/1/lesson.mp4', 'fake-video-bytes');
        $video = TeacherTrainingVideo::create([
            'teacher_training_course_id' => $this->course->id, 'source_type' => 'upload',
            'stored_path' => 'teacher-training-videos/1/lesson.mp4', 'disk' => 'local', 'mime_type' => 'video/mp4',
            'size_bytes' => 16, 'title' => 'Uploaded',
        ]);

        $url = URL::temporarySignedRoute(
            'teacher-training-videos.stream',
            now()->addMinutes(5),
            ['teacher_training_video' => $video->id]
        );

        $response = $this->get($url, ['Range' => 'bytes=5-9']);

        $response->assertStatus(206)
            ->assertHeader('content-range', 'bytes 5-9/16')
            ->assertHeader('content-type', 'video/mp4');
        $this->assertSame('video', $response->streamedContent());
    }

    public function test_stream_is_not_found_for_a_youtube_video_even_with_a_valid_signature(): void
    {
        $video = TeacherTrainingVideo::create([
            'teacher_training_course_id' => $this->course->id, 'source_type' => 'youtube',
            'youtube_video_id' => 'dQw4w9WgXcQ', 'title' => 'Intro',
        ]);

        $url = URL::temporarySignedRoute(
            'teacher-training-videos.stream',
            now()->addMinutes(5),
            ['teacher_training_video' => $video->id]
        );

        $this->get($url)->assertNotFound();
    }

    public function test_stream_rejects_an_invalid_signature(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('teacher-training-videos/1/lesson.mp4', 'fake-video-bytes');
        $video = TeacherTrainingVideo::create([
            'teacher_training_course_id' => $this->course->id, 'source_type' => 'upload',
            'stored_path' => 'teacher-training-videos/1/lesson.mp4', 'disk' => 'local', 'mime_type' => 'video/mp4',
            'size_bytes' => 10, 'title' => 'Uploaded',
        ]);

        $this->get("/api/v1/teacher-training-videos/{$video->id}/stream?signature=invalid&expires=9999999999")
            ->assertForbidden();
    }
}
