<?php

namespace Tests\Unit;

use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingExam;
use App\Models\TeacherTrainingExamOption;
use App\Models\TeacherTrainingExamQuestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTrainingExamQuestionTest extends TestCase
{
    use RefreshDatabase;

    public function test_question_belongs_to_exam_and_lists_its_options_in_order(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id]);

        $question = TeacherTrainingExamQuestion::create([
            'teacher_training_exam_id' => $exam->id,
            'question_text' => 'What is 2+2?',
            'marks' => 1,
        ]);
        TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $question->id, 'option_text' => '4', 'is_correct' => true, 'order_index' => 2]);
        TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $question->id, 'option_text' => '3', 'is_correct' => false, 'order_index' => 1]);

        $this->assertSame($exam->id, $question->exam->id);
        $this->assertSame(['3', '4'], $question->options->pluck('option_text')->all());
        $this->assertTrue($exam->questions->first()->options->firstWhere('is_correct', true)->option_text === '4');
    }
}
