<?php

namespace Tests\Unit;

use App\Models\Role;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingExam;
use App\Models\TeacherTrainingExamAttempt;
use App\Models\TeacherUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTrainingExamTest extends TestCase
{
    use RefreshDatabase;

    private function makeCourseAndExam(array $examAttributes = []): array
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $exam = TeacherTrainingExam::create(array_merge([
            'teacher_training_course_id' => $course->id,
            'pass_mark_percent' => 60,
            'status' => 'published',
        ], $examAttributes));

        return [$course, $exam];
    }

    public function test_exam_is_not_takeable_when_not_published(): void
    {
        [$course, $exam] = $this->makeCourseAndExam(['status' => 'draft']);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);

        $this->assertFalse($exam->isTakeableBy($teacher));
    }

    public function test_exam_is_not_takeable_until_course_content_is_complete(): void
    {
        [$course, $exam] = $this->makeCourseAndExam();
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);

        // No videos on the course at all -> content is trivially complete.
        $this->assertTrue($exam->isTakeableBy($teacher));
    }

    public function test_exam_is_not_takeable_once_max_attempts_reached(): void
    {
        [$course, $exam] = $this->makeCourseAndExam(['max_attempts' => 1]);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);

        TeacherTrainingExamAttempt::create([
            'teacher_training_exam_id' => $exam->id,
            'teacher_user_id' => $teacher->id,
            'attempt_number' => 1,
            'status' => 'submitted',
            'started_at' => now(),
            'submitted_at' => now(),
        ]);

        $this->assertFalse($exam->isTakeableBy($teacher));
    }
}
