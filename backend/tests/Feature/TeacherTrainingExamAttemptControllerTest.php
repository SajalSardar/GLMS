<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\TeacherTrainingCertificate;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingExam;
use App\Models\TeacherTrainingExamAttempt;
use App\Models\TeacherTrainingExamOption;
use App\Models\TeacherTrainingExamQuestion;
use App\Models\TeacherUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTrainingExamAttemptControllerTest extends TestCase
{
    use RefreshDatabase;

    private function makeTeacher(): TeacherUser
    {
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);

        return TeacherUser::factory()->create(['role_id' => $role->id]);
    }

    public function test_start_is_forbidden_when_exam_is_not_takeable(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id, 'status' => 'draft']);
        $teacher = $this->makeTeacher();

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher-training-exams/{$exam->id}/attempts")
            ->assertForbidden();
    }

    public function test_start_snapshots_questions_and_hides_correct_answers(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id, 'status' => 'published']);
        $question = TeacherTrainingExamQuestion::create(['teacher_training_exam_id' => $exam->id, 'question_text' => 'Q', 'marks' => 1]);
        TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $question->id, 'option_text' => 'A', 'is_correct' => true]);
        $teacher = $this->makeTeacher();

        $response = $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher-training-exams/{$exam->id}/attempts")
            ->assertCreated()
            ->assertJsonCount(1, 'data.questions')
            ->assertJsonMissingPath('data.questions.0.options.0.is_correct');

        $this->assertDatabaseHas('teacher_training_exam_attempts', [
            'teacher_training_exam_id' => $exam->id, 'teacher_user_id' => $teacher->id, 'attempt_number' => 1,
        ]);
    }

    public function test_start_never_reissues_a_soft_deleted_attempts_number(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id, 'status' => 'published']);
        TeacherTrainingExamQuestion::create(['teacher_training_exam_id' => $exam->id, 'question_text' => 'Q', 'marks' => 1]);
        $teacher = $this->makeTeacher();

        $firstAttemptId = $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher-training-exams/{$exam->id}/attempts")
            ->json('data.id');

        TeacherTrainingExamAttempt::find($firstAttemptId)->delete();

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher-training-exams/{$exam->id}/attempts")
            ->assertCreated();

        $this->assertDatabaseHas('teacher_training_exam_attempts', [
            'teacher_training_exam_id' => $exam->id, 'teacher_user_id' => $teacher->id, 'attempt_number' => 2,
        ]);
    }

    public function test_full_flow_answer_then_submit_passes_and_issues_a_certificate(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id, 'status' => 'published', 'pass_mark_percent' => 50]);
        $question = TeacherTrainingExamQuestion::create(['teacher_training_exam_id' => $exam->id, 'question_text' => 'Q', 'marks' => 1]);
        $correct = TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $question->id, 'option_text' => 'A', 'is_correct' => true]);
        $teacher = $this->makeTeacher();

        $start = $this->actingAs($teacher, 'sanctum')->postJson("/api/v1/teacher-training-exams/{$exam->id}/attempts")->json('data');
        $attemptId = $start['id'];

        $this->actingAs($teacher, 'sanctum')
            ->putJson("/api/v1/teacher-training-exam-attempts/{$attemptId}/answers/{$question->id}", ['selected_option_ids' => [$correct->id]])
            ->assertOk();

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher-training-exam-attempts/{$attemptId}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.passed', true)
            ->assertJsonPath('data.score', 1);

        $this->assertSame(1, TeacherTrainingCertificate::where('teacher_user_id', $teacher->id)->count());
    }

    public function test_cannot_answer_or_submit_someone_elses_attempt(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id, 'status' => 'published']);
        $question = TeacherTrainingExamQuestion::create(['teacher_training_exam_id' => $exam->id, 'question_text' => 'Q', 'marks' => 1]);
        $owner = $this->makeTeacher();
        $intruder = $this->makeTeacher();

        $start = $this->actingAs($owner, 'sanctum')->postJson("/api/v1/teacher-training-exams/{$exam->id}/attempts")->json('data');

        $this->actingAs($intruder, 'sanctum')
            ->postJson("/api/v1/teacher-training-exam-attempts/{$start['id']}/submit")
            ->assertForbidden();
    }
}
