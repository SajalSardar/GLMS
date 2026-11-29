<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreTeacherTrainingCourseRequest;
use App\Http\Requests\Api\V1\UpdateTeacherTrainingCourseRequest;
use App\Http\Resources\TeacherTrainingCourseResource;
use App\Models\TeacherTrainingAssignment;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingVideoProgress;
use App\Services\TeacherTrainingEnrollmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class TeacherTrainingCourseController extends Controller
{
    public function index(): JsonResponse
    {
        $this->authorize('viewAny', TeacherTrainingCourse::class);

        $courses = TeacherTrainingCourse::with('level')->latest()->get();

        return response()->json(['data' => TeacherTrainingCourseResource::collection($courses)]);
    }

    public function store(StoreTeacherTrainingCourseRequest $request): JsonResponse
    {
        $this->authorize('create', TeacherTrainingCourse::class);

        $course = TeacherTrainingCourse::create($request->validated());

        return response()->json(['data' => new TeacherTrainingCourseResource($course->load('level'))], 201);
    }

    public function show(TeacherTrainingCourse $teacher_training_course): JsonResponse
    {
        $this->authorize('view', $teacher_training_course);

        return response()->json(['data' => new TeacherTrainingCourseResource($teacher_training_course->load(['level', 'videos.materials']))]);
    }

    public function update(UpdateTeacherTrainingCourseRequest $request, TeacherTrainingCourse $teacher_training_course): JsonResponse
    {
        $this->authorize('update', $teacher_training_course);

        $teacher_training_course->update($request->validated());

        return response()->json(['data' => new TeacherTrainingCourseResource($teacher_training_course->load('level'))]);
    }

    public function destroy(TeacherTrainingCourse $teacher_training_course): Response
    {
        $this->authorize('delete', $teacher_training_course);

        $teacher_training_course->delete();

        return response()->noContent();
    }

    public function publish(TeacherTrainingCourse $teacher_training_course): JsonResponse
    {
        $this->authorize('publish', $teacher_training_course);

        $teacher_training_course->update(['status' => 'published', 'published_at' => now()]);
        app(TeacherTrainingEnrollmentService::class)->syncForCourse($teacher_training_course);

        return response()->json(['data' => new TeacherTrainingCourseResource($teacher_training_course->load('level'))]);
    }

    public function progress(TeacherTrainingCourse $teacher_training_course): JsonResponse
    {
        $this->authorize('view', $teacher_training_course);

        $enabledVideoCount = $teacher_training_course->videos()->where('is_enabled', true)->count();

        $rows = TeacherTrainingAssignment::where('teacher_training_course_id', $teacher_training_course->id)
            ->with('teacher')
            ->get()
            ->map(function (TeacherTrainingAssignment $assignment) use ($teacher_training_course, $enabledVideoCount) {
                $completedVideos = TeacherTrainingVideoProgress::where('teacher_user_id', $assignment->teacher_user_id)
                    ->whereIn('teacher_training_video_id', $teacher_training_course->videos()->where('is_enabled', true)->pluck('id'))
                    ->where('status', 'completed')
                    ->count();

                $latestAttempt = $teacher_training_course->exam
                    ? $teacher_training_course->exam->attempts()
                        ->where('teacher_user_id', $assignment->teacher_user_id)
                        ->where('status', 'submitted')
                        ->latest('submitted_at')
                        ->first()
                    : null;

                return [
                    'teacher_user_id' => $assignment->teacher_user_id,
                    'teacher_name' => $assignment->teacher?->name,
                    'video_progress_percent' => $enabledVideoCount > 0 ? (int) round($completedVideos / $enabledVideoCount * 100) : 100,
                    'attempt_count' => $teacher_training_course->exam
                        ? $teacher_training_course->exam->attempts()->where('teacher_user_id', $assignment->teacher_user_id)->count()
                        : 0,
                    'passed' => (bool) $latestAttempt?->passed,
                ];
            });

        return response()->json(['data' => $rows]);
    }
}
