<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\TeacherTrainingMaterialResource;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseCompletion;
use App\Models\TeacherTrainingExamAttempt;
use App\Models\TeacherTrainingMaterial;
use App\Models\TeacherTrainingVideoProgress;
use App\Models\TeacherUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

class TeacherTrainingMyCourseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $teacher = $request->user('sanctum');
        abort_unless($teacher instanceof TeacherUser, 403);

        $courses = TeacherTrainingCourse::query()
            ->whereHas('assignments', fn ($query) => $query->where('teacher_user_id', $teacher->id))
            ->with(['level', 'exam'])
            ->get()
            ->map(function (TeacherTrainingCourse $course) use ($teacher) {
                $enabledVideoIds = $course->videos()->where('is_enabled', true)->pluck('id');
                $completedCount = TeacherTrainingVideoProgress::where('teacher_user_id', $teacher->id)
                    ->whereIn('teacher_training_video_id', $enabledVideoIds)
                    ->where('status', 'completed')
                    ->count();

                return [
                    'id' => $course->id,
                    'title' => $course->title,
                    'bn_title' => $course->bn_title,
                    'level' => $course->level,
                    'from_date' => $course->from_date?->toDateString(),
                    'to_date' => $course->to_date?->toDateString(),
                    'video_progress_percent' => $enabledVideoIds->isEmpty() ? 100 : (int) round($completedCount / $enabledVideoIds->count() * 100),
                    'completed' => TeacherTrainingCourseCompletion::where('teacher_training_course_id', $course->id)
                        ->where('teacher_user_id', $teacher->id)
                        ->exists(),
                    'exam_status' => $this->resolveExamStatus($course, $teacher),
                ];
            });

        return response()->json(['data' => $courses]);
    }

    /**
     * This teacher's own latest exam outcome for $course — null when the
     * course has no exam at all (so the frontend can hide the column
     * rather than show a misleading "Not Attempted"), 'not_attempted'
     * when an exam exists but this teacher has no submitted attempt yet,
     * otherwise 'passed'/'failed' from their most recently submitted
     * attempt (an in-progress attempt doesn't count — only one that's
     * actually been graded via TeacherTrainingExamAttempt::finalize()).
     */
    private function resolveExamStatus(TeacherTrainingCourse $course, TeacherUser $teacher): ?string
    {
        if ($course->exam === null) {
            return null;
        }

        $latestAttempt = TeacherTrainingExamAttempt::where('teacher_training_exam_id', $course->exam->id)
            ->where('teacher_user_id', $teacher->id)
            ->where('status', 'submitted')
            ->latest('submitted_at')
            ->first();

        if ($latestAttempt === null) {
            return 'not_attempted';
        }

        return $latestAttempt->passed ? 'passed' : 'failed';
    }

    public function show(Request $request, TeacherTrainingCourse $teacher_training_course): JsonResponse
    {
        $this->authorize('viewMine', $teacher_training_course);

        $teacher = $request->user('sanctum');

        $videos = $teacher_training_course->videos()->where('is_enabled', true)->with('materials')->get()
            ->map(function ($video) use ($teacher) {
                $progress = TeacherTrainingVideoProgress::where('teacher_training_video_id', $video->id)
                    ->where('teacher_user_id', $teacher->id)
                    ->first();

                return [
                    'id' => $video->id,
                    'source_type' => $video->source_type,
                    'youtube_video_id' => $video->youtube_video_id,
                    'stream_url' => $video->source_type === 'upload'
                        ? URL::temporarySignedRoute(
                            'teacher-training-videos.stream',
                            now()->addMinutes(config('content.signed_download_expiry_minutes')),
                            ['teacher_training_video' => $video->id]
                        )
                        : null,
                    'title' => $video->title,
                    'bn_title' => $video->bn_title,
                    'duration_seconds' => $video->duration_seconds,
                    'completion_threshold_percent' => $video->completion_threshold_percent,
                    // Each material carries its own temporary signed download
                    // URL, exactly like stream_url above — without one there
                    // is no way for a teacher to ever open an attached PDF.
                    'materials' => $video->materials->map(function (TeacherTrainingMaterial $material) {
                        $payload = (new TeacherTrainingMaterialResource($material))->resolve();
                        $payload['download_url'] = $material->stored_path
                            ? URL::temporarySignedRoute(
                                'teacher-training-materials.download',
                                now()->addMinutes(config('content.signed_download_expiry_minutes')),
                                ['teacher_training_material' => $material->id]
                            )
                            : null;

                        return $payload;
                    }),
                    'progress_status' => $progress->status ?? 'not_started',
                    'max_position_seconds' => $progress->max_position_seconds ?? 0,
                ];
            });

        $exam = $teacher_training_course->exam;

        return response()->json(['data' => [
            'id' => $teacher_training_course->id,
            'title' => $teacher_training_course->title,
            'bn_title' => $teacher_training_course->bn_title,
            'videos' => $videos,
            'exam' => $exam ? [
                'id' => $exam->id,
                'pass_mark_percent' => $exam->pass_mark_percent,
                'time_limit_minutes' => $exam->time_limit_minutes,
                'max_attempts' => $exam->max_attempts,
                'is_takeable' => $exam->isTakeableBy($teacher),
                'content_complete' => $teacher_training_course->isContentCompleteFor($teacher),
                'attempts_used' => $exam->attempts()->where('teacher_user_id', $teacher->id)->count(),
            ] : null,
        ]]);
    }
}
