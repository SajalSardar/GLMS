<?php

namespace Tests\Feature;

use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingExam;
use App\Models\TeacherTrainingExamOption;
use App\Models\TeacherTrainingExamQuestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class TeacherTrainingExamQuestionControllerTest extends TestCase
{
    use CreatesAuthorizedActors;
    use RefreshDatabase;

    private TeacherTrainingExam $exam;

    protected function setUp(): void
    {
        parent::setUp();
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $this->exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id]);
    }

    private function payload(): array
    {
        return [
            'teacher_training_exam_id' => $this->exam->id,
            'question_text' => 'What is 2+2?',
            'marks' => 2,
            'options' => [
                ['option_text' => '3', 'is_correct' => false],
                ['option_text' => '4', 'is_correct' => true],
            ],
        ];
    }

    public function test_store_requires_the_update_permission(): void
    {
        $denied = $this->actorWithNoPermissions();
        $this->actingAs($denied, 'sanctum')
            ->postJson('/api/v1/teacher-training-exam-questions', $this->payload())
            ->assertForbidden();
    }

    public function test_store_creates_a_question_with_its_options(): void
    {
        $trainer = $this->actorWithPermissions(['teacher_training_exams.update']);

        $this->actingAs($trainer, 'sanctum')
            ->postJson('/api/v1/teacher-training-exam-questions', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.question_text', 'What is 2+2?')
            ->assertJsonCount(2, 'data.options')
            ->assertJsonPath('data.options.1.option_text', '4')
            ->assertJsonPath('data.options.1.is_correct', true);
    }

    public function test_store_rejects_a_question_with_no_correct_option(): void
    {
        $trainer = $this->actorWithPermissions(['teacher_training_exams.update']);
        $payload = $this->payload();
        $payload['options'] = [['option_text' => '3', 'is_correct' => false], ['option_text' => '5', 'is_correct' => false]];

        $this->actingAs($trainer, 'sanctum')
            ->postJson('/api/v1/teacher-training-exam-questions', $payload)
            ->assertUnprocessable();
    }

    public function test_update_replaces_options(): void
    {
        $trainer = $this->actorWithPermissions(['teacher_training_exams.update']);
        $question = TeacherTrainingExamQuestion::create(['teacher_training_exam_id' => $this->exam->id, 'question_text' => 'Old']);
        TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $question->id, 'option_text' => 'X', 'is_correct' => true]);

        $this->actingAs($trainer, 'sanctum')
            ->putJson("/api/v1/teacher-training-exam-questions/{$question->id}", [
                'question_text' => 'New',
                'options' => [['option_text' => 'Y', 'is_correct' => true], ['option_text' => 'Z', 'is_correct' => false]],
            ])
            ->assertOk()
            ->assertJsonPath('data.question_text', 'New')
            ->assertJsonCount(2, 'data.options');
    }

    public function test_destroy_requires_the_update_permission(): void
    {
        $question = TeacherTrainingExamQuestion::create(['teacher_training_exam_id' => $this->exam->id, 'question_text' => 'Q']);

        $denied = $this->actorWithNoPermissions();
        $this->actingAs($denied, 'sanctum')->deleteJson("/api/v1/teacher-training-exam-questions/{$question->id}")->assertForbidden();

        $trainer = $this->actorWithPermissions(['teacher_training_exams.update']);
        $this->actingAs($trainer, 'sanctum')->deleteJson("/api/v1/teacher-training-exam-questions/{$question->id}")->assertNoContent();
    }
}
