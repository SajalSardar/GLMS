<?php

namespace Tests\Feature;

use App\Models\District;
use App\Models\Division;
use App\Models\School;
use App\Models\Upazila;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class QuestionPaperContentImageControllerTest extends TestCase
{
    use CreatesAuthorizedActors;
    use RefreshDatabase;

    private School $school;

    protected function setUp(): void
    {
        parent::setUp();

        $division = Division::create(['name' => 'Division', 'bn_name' => 'বিভাগ']);
        $district = District::create(['division_id' => $division->id, 'name' => 'District', 'bn_name' => 'জেলা']);
        $upazila = Upazila::create(['district_id' => $district->id, 'name' => 'Upazila', 'bn_name' => 'উপজেলা']);
        $this->school = School::create(['division_id' => $division->id, 'district_id' => $district->id, 'upazila_id' => $upazila->id, 'name' => 'School']);
    }

    public function test_a_teacher_with_the_create_permission_can_upload_an_inline_image(): void
    {
        Storage::fake('public');
        $teacher = $this->teacherActorWithPermissions(['question_papers.create'], $this->school->id, $this->school->district_id);

        $response = $this->actingAs($teacher, 'sanctum')
            ->post('/api/v1/question-papers/content-images', [
                'image' => UploadedFile::fake()->image('diagram.jpg'),
            ])
            ->assertCreated();

        $url = $response->json('url');
        $this->assertNotEmpty($url);
        $this->assertStringContainsString('question-papers/inline/', $url);

        $path = ltrim(explode('/storage/', $url, 2)[1], '/');
        Storage::disk('public')->assertExists($path);
    }

    public function test_a_teacher_with_only_the_update_permission_can_also_upload_an_inline_image(): void
    {
        Storage::fake('public');
        $teacher = $this->teacherActorWithPermissions(['question_papers.update'], $this->school->id, $this->school->district_id);

        $this->actingAs($teacher, 'sanctum')
            ->post('/api/v1/question-papers/content-images', [
                'image' => UploadedFile::fake()->image('diagram.png'),
            ])
            ->assertCreated();
    }

    public function test_upload_is_forbidden_without_either_permission(): void
    {
        $teacher = $this->teacherActorWithPermissions(['question_papers.view'], $this->school->id, $this->school->district_id);

        $this->actingAs($teacher, 'sanctum')
            ->post('/api/v1/question-papers/content-images', [
                'image' => UploadedFile::fake()->image('diagram.jpg'),
            ])
            ->assertForbidden();
    }

    public function test_upload_is_forbidden_for_a_non_teacher_actor(): void
    {
        $nationalAdmin = $this->actorWithPermissions(['question_papers.create', 'question_papers.update']);

        $this->actingAs($nationalAdmin, 'sanctum')
            ->post('/api/v1/question-papers/content-images', [
                'image' => UploadedFile::fake()->image('diagram.jpg'),
            ])
            ->assertForbidden();
    }

    public function test_upload_rejects_a_non_image_file(): void
    {
        $teacher = $this->teacherActorWithPermissions(['question_papers.create'], $this->school->id, $this->school->district_id);

        $this->actingAs($teacher, 'sanctum')
            ->post('/api/v1/question-papers/content-images', [
                'image' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('image');
    }
}
