<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class AcademicQuestionContentImageControllerTest extends TestCase
{
    use CreatesAuthorizedActors;
    use RefreshDatabase;

    public function test_an_actor_with_the_create_permission_can_upload_an_inline_image(): void
    {
        Storage::fake('public');
        $nationalAdmin = $this->actorWithPermissions(['academic_questions.create']);

        $response = $this->actingAs($nationalAdmin, 'sanctum')
            ->post('/api/v1/academic-questions/content-images', [
                'image' => UploadedFile::fake()->image('diagram.jpg'),
            ])
            ->assertCreated();

        $url = $response->json('url');
        $this->assertNotEmpty($url);
        $this->assertStringContainsString('academic-questions/inline/', $url);

        $path = ltrim(explode('/storage/', $url, 2)[1], '/');
        Storage::disk('public')->assertExists($path);
    }

    public function test_an_actor_with_only_the_update_permission_can_also_upload_an_inline_image(): void
    {
        Storage::fake('public');
        $nationalAdmin = $this->actorWithPermissions(['academic_questions.update']);

        $this->actingAs($nationalAdmin, 'sanctum')
            ->post('/api/v1/academic-questions/content-images', [
                'image' => UploadedFile::fake()->image('diagram.png'),
            ])
            ->assertCreated();
    }

    public function test_upload_is_forbidden_without_either_permission(): void
    {
        $teacher = $this->teacherActorWithPermissions(['academic_questions.view']);

        $this->actingAs($teacher, 'sanctum')
            ->post('/api/v1/academic-questions/content-images', [
                'image' => UploadedFile::fake()->image('diagram.jpg'),
            ])
            ->assertForbidden();
    }

    public function test_upload_rejects_a_non_image_file(): void
    {
        $nationalAdmin = $this->actorWithPermissions(['academic_questions.create']);

        $this->actingAs($nationalAdmin, 'sanctum')
            ->post('/api/v1/academic-questions/content-images', [
                'image' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('image');
    }
}
