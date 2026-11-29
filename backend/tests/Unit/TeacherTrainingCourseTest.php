<?php

namespace Tests\Unit;

use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTrainingCourseTest extends TestCase
{
    use RefreshDatabase;

    public function test_course_belongs_to_a_level_and_defaults_to_draft(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);

        $course = TeacherTrainingCourse::create([
            'teacher_training_course_level_id' => $level->id,
            'title' => 'Classroom Management Basics',
        ]);

        $this->assertSame('draft', $course->status);
        $this->assertSame($level->id, $course->level->id);
    }

    public function test_course_records_the_authenticated_creator(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $actor = User::factory()->create();
        $this->actingAs($actor, 'sanctum');

        $course = TeacherTrainingCourse::create([
            'teacher_training_course_level_id' => $level->id,
            'title' => 'Classroom Management Basics',
        ]);

        $this->assertSame($actor->id, $course->created_by_id);
        $this->assertSame(User::class, $course->created_by_type);
    }
}
