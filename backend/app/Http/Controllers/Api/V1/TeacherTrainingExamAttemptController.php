<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\TeacherTrainingExamAttemptResource;
use App\Models\TeacherTrainingExam;
use App\Models\TeacherTrainingExamAttempt;
use App\Models\TeacherTrainingExamAttemptAnswer;
use App\Models\TeacherTrainingExamAttemptQuestion;
use App\Models\TeacherTrainingExamQuestion;
use App\Models\TeacherUser;
use App\Services\TeacherTrainingCourseCompletionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TeacherTrainingExamAttemptController extends Controller
{
    public function start(Request $request, TeacherTrainingExam $teacher_training_exam): JsonResponse
    {
        $teacher = $request->user('sanctum');
        abort_if(! $teacher instanceof TeacherUser, 403);
        abort_if(! $teacher_training_exam->isTakeableBy($teacher), 403);

        // One transaction so a failure part-way through the snapshot loop
        // cannot leave an attempt row behind with only some of the exam's
        // questions attached — which would be graded against an incomplete
        // question set and still consume one of the teacher's attempts.
        //
        // attemptNumber is computed inside the transaction under
        // lockForUpdate() rather than beforehand: two concurrent start()
        // calls for the same teacher+exam (double-click, double tab) would
        // otherwise both read the same number and collide on
        // tt_exam_attempt_unique. The locking SELECT takes a gap lock on
        // this teacher+exam's slice of the unique index, serializing the
        // second call behind the first's commit.
        //
        // withTrashed()->max() rather than count(): a soft-deleted attempt
        // still occupies its attempt_number in that same unique index, so
        // basing the next number on a count of only the active rows can
        // hand out a number that collides with a trashed one. Taking the
        // max across all rows ever created, trashed included, permanently
        // retires a soft-deleted attempt's number instead of reissuing it.
        [$attempt, $questions] = DB::transaction(function () use ($teacher, $teacher_training_exam) {
            $highestAttemptNumber = $teacher_training_exam->attempts()
                ->withTrashed()
                ->where('teacher_user_id', $teacher->id)
                ->lockForUpdate()
                ->max('attempt_number');
            $attemptNumber = ($highestAttemptNumber ?? 0) + 1;

            $attempt = TeacherTrainingExamAttempt::create([
                'teacher_training_exam_id' => $teacher_training_exam->id,
                'teacher_user_id' => $teacher->id,
                'attempt_number' => $attemptNumber,
                'started_at' => now(),
            ]);

            $questions = $teacher_training_exam->questions()->with('options')->get();

            foreach ($questions as $index => $question) {
                TeacherTrainingExamAttemptQuestion::create([
                    'teacher_training_exam_attempt_id' => $attempt->id,
                    'teacher_training_exam_question_id' => $question->id,
                    'order_index' => $question->order_index ?: $index,
                    'marks' => $question->marks,
                ]);
            }

            return [$attempt, $questions];
        });

        return response()->json(['data' => [
            'id' => $attempt->id,
            'status' => $attempt->status,
            'started_at' => $attempt->started_at,
            'time_limit_minutes' => $teacher_training_exam->time_limit_minutes,
            'questions' => $questions->map(fn (TeacherTrainingExamQuestion $question) => [
                'id' => $question->id,
                'question_text' => $question->question_text,
                'bn_question_text' => $question->bn_question_text,
                'marks' => $question->marks,
                'options' => $question->options->map(fn ($option) => [
                    'id' => $option->id,
                    'option_text' => $option->option_text,
                    'bn_option_text' => $option->bn_option_text,
                ])->values(),
            ])->values(),
        ]], 201);
    }

    public function saveAnswer(Request $request, TeacherTrainingExamAttempt $teacher_training_exam_attempt, TeacherTrainingExamQuestion $teacher_training_exam_question): JsonResponse
    {
        $this->authorize('update', $teacher_training_exam_attempt);

        $teacher_training_exam_attempt->finalizeIfExpired();
        abort_if($teacher_training_exam_attempt->refresh()->status !== 'in_progress', 422);

        $request->validate(['selected_option_ids' => ['array']]);

        TeacherTrainingExamAttemptAnswer::updateOrCreate(
            [
                'teacher_training_exam_attempt_id' => $teacher_training_exam_attempt->id,
                'teacher_training_exam_question_id' => $teacher_training_exam_question->id,
            ],
            ['selected_option_ids' => $request->input('selected_option_ids', [])]
        );

        return response()->json(['data' => ['saved' => true]]);
    }

    public function submit(TeacherTrainingExamAttempt $teacher_training_exam_attempt): JsonResponse
    {
        $this->authorize('update', $teacher_training_exam_attempt);

        if ($teacher_training_exam_attempt->status === 'in_progress') {
            $teacher_training_exam_attempt->finalize();
        }

        app(TeacherTrainingCourseCompletionService::class)->evaluate($teacher_training_exam_attempt->refresh());

        return response()->json(['data' => new TeacherTrainingExamAttemptResource($teacher_training_exam_attempt)]);
    }
}
