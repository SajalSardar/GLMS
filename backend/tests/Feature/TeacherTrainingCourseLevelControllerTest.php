<?php

namespace Tests\Feature;

use App\Models\TeacherTrainingCourseLevel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class TeacherTrainingCourseLevelControllerTest extends TestCase
{
    use CreatesAuthorizedActors;
    use RefreshDatabase;

    public function test_index_lists_seeded_levels_in_sort_order(): void
    {
        TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary', 'sort_order' => 2]);
        TeacherTrainingCourseLevel::create(['code' => 'primary', 'name' => 'Primary', 'sort_order' => 1]);

        $actor = $this->actorWithNoPermissions();

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/v1/teacher-training/course-levels')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'primary')
            ->assertJsonPath('data.1.code', 'secondary');
    }

    public function test_index_requires_authentication(): void
    {
        $this->getJson('/api/v1/teacher-training/course-levels')->assertUnauthorized();
    }
}
