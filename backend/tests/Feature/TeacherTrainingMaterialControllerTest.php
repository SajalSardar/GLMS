<?php

namespace Tests\Feature;

use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingMaterial;
use App\Models\TeacherTrainingVideo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class TeacherTrainingMaterialControllerTest extends TestCase
{
    use CreatesAuthorizedActors;
    use RefreshDatabase;

    private TeacherTrainingVideo $video;

    protected function setUp(): void
    {
        parent::setUp();
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $this->video = TeacherTrainingVideo::create(['teacher_training_course_id' => $course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'a', 'title' => 'Intro']);
    }

    public function test_store_requires_the_create_permission(): void
    {
        Storage::fake('local');
        $denied = $this->actorWithNoPermissions();
        $file = UploadedFile::fake()->create('handout.pdf', 100, 'application/pdf');

        $this->actingAs($denied, 'sanctum')
            ->post('/api/v1/teacher-training-materials', [
                'teacher_training_video_id' => $this->video->id, 'type' => 'pdf', 'title' => 'Handout', 'file' => $file,
            ])
            ->assertForbidden();
    }

    public function test_store_uploads_a_pdf_material(): void
    {
        Storage::fake('local');
        $trainer = $this->actorWithPermissions(['teacher_training_materials.create']);
        $file = UploadedFile::fake()->create('handout.pdf', 100, 'application/pdf');

        $this->actingAs($trainer, 'sanctum')
            ->post('/api/v1/teacher-training-materials', [
                'teacher_training_video_id' => $this->video->id, 'type' => 'pdf', 'title' => 'Handout', 'file' => $file,
            ])
            ->assertCreated()
            ->assertJsonPath('data.type', 'pdf')
            ->assertJsonPath('data.title', 'Handout')
            ->assertJsonPath('data.original_filename', 'handout.pdf');
    }

    private function makeMaterial(): TeacherTrainingMaterial
    {
        Storage::disk('local')->put('teacher-training-materials/1/x.pdf', 'pdf-bytes');

        return TeacherTrainingMaterial::create([
            'teacher_training_video_id' => $this->video->id, 'type' => 'pdf', 'title' => 'Handout',
            'original_filename' => 'handout.pdf', 'stored_path' => 'teacher-training-materials/1/x.pdf',
            'disk' => 'local', 'mime_type' => 'application/pdf', 'size_bytes' => 9,
        ]);
    }

    public function test_download_returns_the_file_for_a_validly_signed_request(): void
    {
        Storage::fake('local');
        $material = $this->makeMaterial();

        $url = URL::temporarySignedRoute(
            'teacher-training-materials.download',
            now()->addMinutes(5),
            ['teacher_training_material' => $material->id]
        );

        $response = $this->get($url);

        $response->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename=handout.pdf');
        $this->assertSame('pdf-bytes', $response->streamedContent());
    }

    public function test_download_rejects_an_invalid_signature(): void
    {
        Storage::fake('local');
        $material = $this->makeMaterial();

        $this->get("/api/v1/teacher-training-materials/{$material->id}/download?signature=invalid&expires=9999999999")
            ->assertForbidden();
    }

    public function test_destroy_requires_the_delete_permission_and_removes_the_stored_file(): void
    {
        Storage::fake('local');
        $material = TeacherTrainingMaterial::create([
            'teacher_training_video_id' => $this->video->id, 'type' => 'pdf', 'title' => 'Handout',
            'original_filename' => 'handout.pdf', 'stored_path' => 'teacher-training-materials/1/x.pdf',
            'disk' => 'local', 'mime_type' => 'application/pdf', 'size_bytes' => 10,
        ]);
        Storage::disk('local')->put('teacher-training-materials/1/x.pdf', 'content');

        $denied = $this->actorWithNoPermissions();
        $this->actingAs($denied, 'sanctum')->deleteJson("/api/v1/teacher-training-materials/{$material->id}")->assertForbidden();

        $trainer = $this->actorWithPermissions(['teacher_training_materials.delete']);
        $this->actingAs($trainer, 'sanctum')->deleteJson("/api/v1/teacher-training-materials/{$material->id}")->assertNoContent();
        Storage::disk('local')->assertMissing('teacher-training-materials/1/x.pdf');
    }
}
