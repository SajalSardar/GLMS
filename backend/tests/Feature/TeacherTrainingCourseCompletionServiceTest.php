<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\TeacherTrainingCertificate;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseCompletion;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingExam;
use App\Models\TeacherTrainingExamAttempt;
use App\Models\TeacherTrainingExamAttemptAnswer;
use App\Models\TeacherTrainingExamAttemptQuestion;
use App\Models\TeacherTrainingExamOption;
use App\Models\TeacherTrainingExamQuestion;
use App\Models\TeacherTrainingVideo;
use App\Models\TeacherTrainingVideoProgress;
use App\Models\TeacherUser;
use App\Services\TeacherTrainingCourseCompletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTrainingCourseCompletionServiceTest extends TestCase
{
    use RefreshDatabase;

    private function passingAttempt(TeacherTrainingExam $exam, TeacherUser $teacher, int $attemptNumber = 1): TeacherTrainingExamAttempt
    {
        $question = TeacherTrainingExamQuestion::create(['teacher_training_exam_id' => $exam->id, 'question_text' => 'Q', 'marks' => 1]);
        $correct = TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $question->id, 'option_text' => 'A', 'is_correct' => true]);

        $attempt = TeacherTrainingExamAttempt::create([
            'teacher_training_exam_id' => $exam->id,
            'teacher_user_id' => $teacher->id,
            'attempt_number' => $attemptNumber,
            'started_at' => now(),
        ]);
        TeacherTrainingExamAttemptQuestion::create(['teacher_training_exam_attempt_id' => $attempt->id, 'teacher_training_exam_question_id' => $question->id, 'marks' => 1]);
        TeacherTrainingExamAttemptAnswer::create(['teacher_training_exam_attempt_id' => $attempt->id, 'teacher_training_exam_question_id' => $question->id, 'selected_option_ids' => [$correct->id]]);
        $attempt->finalize();

        return $attempt->refresh();
    }

    public function test_evaluate_writes_completion_and_certificate_when_passed_and_content_complete(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $video = TeacherTrainingVideo::create(['teacher_training_course_id' => $course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'a', 'title' => 'One']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id, 'pass_mark_percent' => 50]);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);

        TeacherTrainingVideoProgress::create(['teacher_training_video_id' => $video->id, 'teacher_user_id' => $teacher->id, 'status' => 'completed', 'completed_at' => now()]);
        $attempt = $this->passingAttempt($exam, $teacher);

        app(TeacherTrainingCourseCompletionService::class)->evaluate($attempt);

        $this->assertDatabaseHas('teacher_training_course_completions', [
            'teacher_training_course_id' => $course->id,
            'teacher_user_id' => $teacher->id,
        ]);
        $certificate = TeacherTrainingCertificate::where('teacher_user_id', $teacher->id)->first();
        $this->assertNotNull($certificate);
        $this->assertSame(100, $certificate->score_percent);
    }

    public function test_evaluate_does_nothing_when_content_is_incomplete(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        TeacherTrainingVideo::create(['teacher_training_course_id' => $course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'a', 'title' => 'One']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id, 'pass_mark_percent' => 50]);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);

        $attempt = $this->passingAttempt($exam, $teacher);

        app(TeacherTrainingCourseCompletionService::class)->evaluate($attempt);

        $this->assertDatabaseMissing('teacher_training_course_completions', [
            'teacher_training_course_id' => $course->id,
            'teacher_user_id' => $teacher->id,
        ]);
    }

    public function test_a_second_passing_attempt_never_issues_a_second_certificate(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id, 'pass_mark_percent' => 50]);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);

        $service = app(TeacherTrainingCourseCompletionService::class);
        $firstAttempt = $this->passingAttempt($exam, $teacher);
        $service->evaluate($firstAttempt);
        $secondAttempt = $this->passingAttempt($exam, $teacher, 2);
        $service->evaluate($secondAttempt);

        $this->assertSame(1, TeacherTrainingCourseCompletion::where('teacher_training_course_id', $course->id)->where('teacher_user_id', $teacher->id)->count());
        $this->assertSame(1, TeacherTrainingCertificate::where('teacher_user_id', $teacher->id)->count());
    }
}
