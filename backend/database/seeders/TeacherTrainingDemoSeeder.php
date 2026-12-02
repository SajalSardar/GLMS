<?php

namespace Database\Seeders;

use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingExam;
use App\Models\TeacherTrainingExamAttempt;
use App\Models\TeacherTrainingExamAttemptAnswer;
use App\Models\TeacherTrainingExamAttemptQuestion;
use App\Models\TeacherTrainingExamOption;
use App\Models\TeacherTrainingExamQuestion;
use App\Models\TeacherTrainingMaterial;
use App\Models\TeacherTrainingVideo;
use App\Models\TeacherTrainingVideoProgress;
use App\Models\TeacherUser;
use App\Services\TeacherTrainingCourseCompletionService;
use App\Services\TeacherTrainingEnrollmentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class TeacherTrainingDemoSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Two courses for the 'secondary' level — the only level any demo
     * teacher's school actually has (see TeacherProfileSeeder/SchoolSeeder),
     * so publishing a course here really does exercise
     * TeacherTrainingEnrollmentService::syncForCourse() against real rows
     * instead of enrolling nobody:
     *
     * - "Classroom Management Essentials": published, 2 videos (with
     *   duration_seconds set — the one field a management-portal video
     *   form must populate for the completion→exam→certificate chain to
     *   ever unlock; its absence was the final review's most serious
     *   finding on this module) + materials + a published exam. Auto-
     *   enrolls every secondary-level teacher. The first teacher finishes
     *   both videos and passes the exam via the same finalize() +
     *   TeacherTrainingCourseCompletionService::evaluate() path
     *   TeacherTrainingExamAttemptController::submit() uses, producing a
     *   real completion + certificate. The second teacher finishes both
     *   videos but hasn't attempted the exam yet (exam now unlocked). The
     *   rest sit at "assigned, not started".
     * - "Digital Teaching Tools for the Classroom": left in 'draft' status
     *   with one video and no exam yet — demonstrates a trainer's
     *   in-progress authoring, and (being unpublished) never triggers
     *   enrollment.
     *
     * A no-op if its prerequisites (the course-level catalog, any
     * secondary-level teacher) aren't present.
     */
    public function run(): void
    {
        $level = TeacherTrainingCourseLevel::where('code', 'secondary')->first();

        $teachers = TeacherUser::whereHas('school', fn ($query) => $query->where('level', 'secondary'))
            ->orderBy('id')
            ->get();

        if (! $level || $teachers->isEmpty()) {
            return;
        }

        $course = $this->seedPublishedCourseWithExam($level);
        app(TeacherTrainingEnrollmentService::class)->syncForCourse($course);

        $this->seedDraftCourse($level);

        [$finisher, $readyForExam] = [$teachers->get(0), $teachers->get(1)];

        if ($finisher) {
            $this->completeVideos($course, $finisher);
            $this->seedPassedAttempt($course->exam, $finisher);
        }

        if ($readyForExam) {
            $this->completeVideos($course, $readyForExam);
        }
    }

    /**
     * Builds a real, minimal one-page PDF (hand-rolled, not a library call)
     * so the demo materials' download routes have an actual file to serve
     * — same approach as LmsContentDemoSeeder::demoPdfBytes().
     */
    private function demoPdfBytes(string $title): string
    {
        $escapedTitle = addcslashes($title, '()\\');
        $stream = "BT /F1 18 Tf 20 100 Td ({$escapedTitle}) Tj ET";

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            4 => '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= "{$number} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;

        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";

        return $pdf;
    }

    private function seedPublishedCourseWithExam(TeacherTrainingCourseLevel $level): TeacherTrainingCourse
    {
        $course = TeacherTrainingCourse::updateOrCreate(
            ['teacher_training_course_level_id' => $level->id, 'title' => 'Classroom Management Essentials'],
            [
                'bn_title' => 'শ্রেণিকক্ষ ব্যবস্থাপনার মূল বিষয়',
                'description' => 'Practical strategies for keeping a secondary classroom focused, safe, and engaged.',
                'bn_description' => 'মাধ্যমিক শ্রেণিকক্ষকে মনোযোগী, নিরাপদ ও সক্রিয় রাখার ব্যবহারিক কৌশল।',
                'status' => 'published',
                'published_at' => now()->subDays(10),
            ],
        );

        $video1 = $this->seedVideo($course, 'DemoCMEss01', 'Positive Classroom Management Strategies', 900, orderIndex: 1);
        $this->seedMaterial($video1, 'Positive Classroom Management — Lecture Notes');

        $video2 = $this->seedVideo($course, 'DemoCMEss02', 'Effective Lesson Planning', 1200, orderIndex: 2);
        $this->seedMaterial($video2, 'Effective Lesson Planning — Lecture Notes');

        $exam = TeacherTrainingExam::updateOrCreate(
            ['teacher_training_course_id' => $course->id],
            ['pass_mark_percent' => 70, 'time_limit_minutes' => 20, 'max_attempts' => 2, 'status' => 'published'],
        );

        if (! $exam->questions()->exists()) {
            $this->seedQuestion($exam, 'Which of the following best describes positive reinforcement?', 2, 1, [
                ['text' => 'Rewarding a desired behaviour to encourage it to happen again', 'correct' => true],
                ['text' => 'Ignoring every behaviour, good or bad', 'correct' => false],
                ['text' => 'Punishing undesired behaviour immediately', 'correct' => false],
                ['text' => 'Removing a privilege at random', 'correct' => false],
            ]);

            $this->seedQuestion($exam, 'Which of these are key components of an effective lesson plan? (select all that apply)', 2, 2, [
                ['text' => 'Clear learning objectives', 'correct' => true],
                ['text' => 'Planned assessment of understanding', 'correct' => true],
                ['text' => 'Unlimited free time with no structure', 'correct' => false],
                ['text' => 'Ignoring the students\' prior knowledge', 'correct' => false],
            ]);

            $this->seedQuestion($exam, 'A consistent classroom routine helps reduce disruptive behaviour.', 1, 3, [
                ['text' => 'True', 'correct' => true],
                ['text' => 'False', 'correct' => false],
            ]);
        }

        return $course->refresh();
    }

    private function seedDraftCourse(TeacherTrainingCourseLevel $level): void
    {
        $course = TeacherTrainingCourse::updateOrCreate(
            ['teacher_training_course_level_id' => $level->id, 'title' => 'Digital Teaching Tools for the Classroom'],
            [
                'bn_title' => 'শ্রেণিকক্ষের জন্য ডিজিটাল শিক্ষণ উপকরণ',
                'description' => 'An in-progress course introducing free digital tools for lesson delivery and formative assessment.',
                'bn_description' => 'পাঠ উপস্থাপন ও মূল্যায়নের জন্য বিনামূল্যের ডিজিটাল উপকরণ পরিচিতি — এখনও তৈরি হচ্ছে।',
                'status' => 'draft',
            ],
        );

        $this->seedVideo($course, 'DemoDigTl01', 'Using Google Classroom Effectively', 1100, orderIndex: 1);
    }

    private function seedVideo(TeacherTrainingCourse $course, string $youtubeId, string $title, int $durationSeconds, int $orderIndex): TeacherTrainingVideo
    {
        return TeacherTrainingVideo::updateOrCreate(
            ['teacher_training_course_id' => $course->id, 'youtube_video_id' => $youtubeId],
            [
                'source_type' => 'youtube',
                'title' => $title,
                'duration_seconds' => $durationSeconds,
                'completion_threshold_percent' => 90,
                'order_index' => $orderIndex,
                'is_enabled' => true,
            ],
        );
    }

    private function seedMaterial(TeacherTrainingVideo $video, string $title): void
    {
        $storedPath = 'demo/teacher-training/video-'.$video->id.'-notes.pdf';
        $bytes = $this->demoPdfBytes($title);
        Storage::disk('local')->put($storedPath, $bytes);

        TeacherTrainingMaterial::updateOrCreate(
            ['teacher_training_video_id' => $video->id, 'type' => 'pdf', 'title' => $title],
            [
                'original_filename' => 'lecture-notes.pdf',
                'stored_path' => $storedPath,
                'disk' => 'local',
                'mime_type' => 'application/pdf',
                'size_bytes' => strlen($bytes),
                'order_index' => 1,
            ],
        );
    }

    /**
     * @param  list<array{text: string, correct: bool}>  $options
     */
    private function seedQuestion(TeacherTrainingExam $exam, string $text, int $marks, int $orderIndex, array $options): void
    {
        $question = TeacherTrainingExamQuestion::create([
            'teacher_training_exam_id' => $exam->id,
            'question_text' => $text,
            'marks' => $marks,
            'order_index' => $orderIndex,
        ]);

        foreach ($options as $index => $option) {
            TeacherTrainingExamOption::create([
                'teacher_training_exam_question_id' => $question->id,
                'option_text' => $option['text'],
                'is_correct' => $option['correct'],
                'order_index' => $index + 1,
            ]);
        }
    }

    private function completeVideos(TeacherTrainingCourse $course, TeacherUser $teacher): void
    {
        $course->videos->each(function (TeacherTrainingVideo $video) use ($teacher) {
            TeacherTrainingVideoProgress::updateOrCreate(
                ['teacher_training_video_id' => $video->id, 'teacher_user_id' => $teacher->id],
                [
                    'status' => 'completed',
                    'max_position_seconds' => $video->duration_seconds,
                    'started_at' => now()->subDays(3),
                    'completed_at' => now()->subDays(3)->addMinutes(20),
                ],
            );
        });
    }

    /**
     * Snapshots the exam's questions into attempt rows, answers every one
     * correctly, then grades it via the real
     * TeacherTrainingExamAttempt::finalize() +
     * TeacherTrainingCourseCompletionService::evaluate() — the same two
     * calls TeacherTrainingExamAttemptController::submit() makes — so the
     * resulting completion + certificate are computed consistently rather
     * than hand-filled.
     */
    private function seedPassedAttempt(TeacherTrainingExam $exam, TeacherUser $teacher): void
    {
        $attempt = TeacherTrainingExamAttempt::where('teacher_training_exam_id', $exam->id)
            ->where('teacher_user_id', $teacher->id)
            ->where('attempt_number', 1)
            ->first();

        // Already graded — leave it alone. updateOrCreate() here would
        // unconditionally overwrite status/started_at on every re-run,
        // regressing an already-submitted, already-passed attempt back to
        // 'in_progress' (while leaving its score/passed/submitted_at
        // untouched), which is exactly the inconsistent state a second
        // seeder run produced before this guard existed.
        if ($attempt && $attempt->status === 'submitted') {
            return;
        }

        $attempt ??= TeacherTrainingExamAttempt::create([
            'teacher_training_exam_id' => $exam->id,
            'teacher_user_id' => $teacher->id,
            'attempt_number' => 1,
            'status' => 'in_progress',
            'started_at' => now()->subDays(2),
        ]);

        if ($attempt->attemptQuestions()->exists()) {
            return;
        }

        /** @var Collection<int, TeacherTrainingExamQuestion> $questions */
        $questions = $exam->questions()->with('options')->get();

        foreach ($questions as $index => $question) {
            TeacherTrainingExamAttemptQuestion::create([
                'teacher_training_exam_attempt_id' => $attempt->id,
                'teacher_training_exam_question_id' => $question->id,
                'order_index' => $index + 1,
                'marks' => $question->marks,
            ]);

            TeacherTrainingExamAttemptAnswer::create([
                'teacher_training_exam_attempt_id' => $attempt->id,
                'teacher_training_exam_question_id' => $question->id,
                'selected_option_ids' => $question->options->where('is_correct', true)->pluck('id')->all(),
            ]);
        }

        $attempt->finalize();

        app(TeacherTrainingCourseCompletionService::class)->evaluate($attempt->refresh());
    }
}
