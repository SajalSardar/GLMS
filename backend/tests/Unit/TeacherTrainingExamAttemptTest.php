<?php

namespace Tests\Unit;

use App\Models\Role;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingExam;
use App\Models\TeacherTrainingExamAttempt;
use App\Models\TeacherTrainingExamAttemptAnswer;
use App\Models\TeacherTrainingExamAttemptQuestion;
use App\Models\TeacherTrainingExamOption;
use App\Models\TeacherTrainingExamQuestion;
use App\Models\TeacherUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTrainingExamAttemptTest extends TestCase
{
    use RefreshDatabase;

    public function test_finalize_scores_the_attempt_and_sets_passed(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id, 'pass_mark_percent' => 50]);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);

        $questionOne = TeacherTrainingExamQuestion::create(['teacher_training_exam_id' => $exam->id, 'question_text' => 'Q1', 'marks' => 1]);
        $correctOne = TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $questionOne->id, 'option_text' => 'Right', 'is_correct' => true]);
        $questionTwo = TeacherTrainingExamQuestion::create(['teacher_training_exam_id' => $exam->id, 'question_text' => 'Q2', 'marks' => 1]);
        TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $questionTwo->id, 'option_text' => 'Right', 'is_correct' => true]);
        $wrongTwo = TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $questionTwo->id, 'option_text' => 'Wrong', 'is_correct' => false]);

        $attempt = TeacherTrainingExamAttempt::create([
            'teacher_training_exam_id' => $exam->id,
            'teacher_user_id' => $teacher->id,
            'attempt_number' => 1,
            'started_at' => now(),
        ]);
        TeacherTrainingExamAttemptQuestion::create(['teacher_training_exam_attempt_id' => $attempt->id, 'teacher_training_exam_question_id' => $questionOne->id, 'marks' => 1]);
        TeacherTrainingExamAttemptQuestion::create(['teacher_training_exam_attempt_id' => $attempt->id, 'teacher_training_exam_question_id' => $questionTwo->id, 'marks' => 1]);
        TeacherTrainingExamAttemptAnswer::create(['teacher_training_exam_attempt_id' => $attempt->id, 'teacher_training_exam_question_id' => $questionOne->id, 'selected_option_ids' => [$correctOne->id]]);
        TeacherTrainingExamAttemptAnswer::create(['teacher_training_exam_attempt_id' => $attempt->id, 'teacher_training_exam_question_id' => $questionTwo->id, 'selected_option_ids' => [$wrongTwo->id]]);

        $attempt->finalize();
        $attempt->refresh();

        $this->assertSame('submitted', $attempt->status);
        $this->assertSame(1, $attempt->score);
        $this->assertSame(2, $attempt->total_possible_marks);
        $this->assertTrue($attempt->passed);
    }

    public function test_finalize_backfills_a_zero_mark_answer_for_a_fully_unanswered_question(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id, 'pass_mark_percent' => 50]);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);

        $questionOne = TeacherTrainingExamQuestion::create(['teacher_training_exam_id' => $exam->id, 'question_text' => 'Q1', 'marks' => 1]);
        $correctOne = TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $questionOne->id, 'option_text' => 'Right', 'is_correct' => true]);
        $questionTwo = TeacherTrainingExamQuestion::create(['teacher_training_exam_id' => $exam->id, 'question_text' => 'Q2 (left blank)', 'marks' => 2]);
        TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $questionTwo->id, 'option_text' => 'Right', 'is_correct' => true]);

        $attempt = TeacherTrainingExamAttempt::create([
            'teacher_training_exam_id' => $exam->id,
            'teacher_user_id' => $teacher->id,
            'attempt_number' => 1,
            'started_at' => now(),
        ]);
        TeacherTrainingExamAttemptQuestion::create(['teacher_training_exam_attempt_id' => $attempt->id, 'teacher_training_exam_question_id' => $questionOne->id, 'marks' => 1]);
        TeacherTrainingExamAttemptQuestion::create(['teacher_training_exam_attempt_id' => $attempt->id, 'teacher_training_exam_question_id' => $questionTwo->id, 'marks' => 2]);
        // Question one is answered; question two is left with no TeacherTrainingExamAttemptAnswer row at all.
        TeacherTrainingExamAttemptAnswer::create(['teacher_training_exam_attempt_id' => $attempt->id, 'teacher_training_exam_question_id' => $questionOne->id, 'selected_option_ids' => [$correctOne->id]]);

        $attempt->finalize();
        $attempt->refresh();

        $this->assertSame('submitted', $attempt->status);
        $this->assertSame(1, $attempt->score);
        $this->assertSame(3, $attempt->total_possible_marks);

        $backfilledAnswer = TeacherTrainingExamAttemptAnswer::where('teacher_training_exam_attempt_id', $attempt->id)
            ->where('teacher_training_exam_question_id', $questionTwo->id)
            ->first();

        $this->assertNotNull($backfilledAnswer);
        $this->assertFalse($backfilledAnswer->is_correct);
        $this->assertSame(0, $backfilledAnswer->marks_awarded);
        $this->assertSame([], $backfilledAnswer->selected_option_ids);
    }

    public function test_finalize_if_expired_finalizes_only_past_the_time_limit(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id, 'time_limit_minutes' => 10]);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);

        $attempt = TeacherTrainingExamAttempt::create([
            'teacher_training_exam_id' => $exam->id,
            'teacher_user_id' => $teacher->id,
            'attempt_number' => 1,
            'started_at' => now()->subMinutes(5),
        ]);
        $this->assertFalse($attempt->finalizeIfExpired());

        $attempt->update(['started_at' => now()->subMinutes(11)]);
        $this->assertTrue($attempt->finalizeIfExpired());
        $this->assertSame('submitted', $attempt->refresh()->status);
    }
}
