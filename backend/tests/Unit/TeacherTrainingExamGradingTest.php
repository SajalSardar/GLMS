<?php

namespace Tests\Unit;

use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingExam;
use App\Models\TeacherTrainingExamOption;
use App\Models\TeacherTrainingExamQuestion;
use App\Support\TeacherTrainingExamGrading;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTrainingExamGradingTest extends TestCase
{
    use RefreshDatabase;

    private function makeQuestion(): TeacherTrainingExamQuestion
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id]);

        return TeacherTrainingExamQuestion::create(['teacher_training_exam_id' => $exam->id, 'question_text' => 'Q']);
    }

    public function test_is_correct_when_selection_exactly_matches_correct_options(): void
    {
        $question = $this->makeQuestion();
        $correct = TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $question->id, 'option_text' => 'A', 'is_correct' => true]);
        TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $question->id, 'option_text' => 'B', 'is_correct' => false]);

        $this->assertTrue(TeacherTrainingExamGrading::isCorrect($question->fresh('options'), [$correct->id]));
    }

    public function test_is_incorrect_when_selection_includes_a_wrong_option(): void
    {
        $question = $this->makeQuestion();
        $correct = TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $question->id, 'option_text' => 'A', 'is_correct' => true]);
        $wrong = TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $question->id, 'option_text' => 'B', 'is_correct' => false]);

        $this->assertFalse(TeacherTrainingExamGrading::isCorrect($question->fresh('options'), [$correct->id, $wrong->id]));
    }

    public function test_is_incorrect_when_nothing_selected(): void
    {
        $question = $this->makeQuestion();
        TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $question->id, 'option_text' => 'A', 'is_correct' => true]);

        $this->assertFalse(TeacherTrainingExamGrading::isCorrect($question->fresh('options'), []));
    }
}
