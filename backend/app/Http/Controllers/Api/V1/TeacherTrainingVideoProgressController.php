<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\TeacherTrainingAssignment;
use App\Models\TeacherTrainingVideo;
use App\Models\TeacherTrainingVideoProgress;
use App\Models\TeacherUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TeacherTrainingVideoProgressController extends Controller
{
    public function store(Request $request, TeacherTrainingVideo $teacher_training_video): JsonResponse
    {
        $teacher = $request->user('sanctum');
        abort_if(! $teacher instanceof TeacherUser, 403);
        abort_if(
            ! TeacherTrainingAssignment::where('teacher_training_course_id', $teacher_training_video->teacher_training_course_id)
                ->where('teacher_user_id', $teacher->id)
                ->exists(),
            403
        );

        $request->validate(['max_position_seconds' => ['required', 'integer', 'min:0']]);

        $progress = TeacherTrainingVideoProgress::firstOrNew([
            'teacher_training_video_id' => $teacher_training_video->id,
            'teacher_user_id' => $teacher->id,
        ]);

        $wasNew = ! $progress->exists;
        $progress->max_position_seconds = max($progress->max_position_seconds ?? 0, $request->integer('max_position_seconds'));

        if ($wasNew) {
            $progress->started_at = now();
        }

        $thresholdSeconds = $teacher_training_video->duration_seconds
            ? $teacher_training_video->duration_seconds * $teacher_training_video->completion_threshold_percent / 100
            : null;

        if ($thresholdSeconds !== null && $progress->max_position_seconds >= $thresholdSeconds) {
            if ($progress->status !== 'completed') {
                $progress->completed_at = now();
            }
            $progress->status = 'completed';
        } elseif ($progress->status !== 'completed') {
            $progress->status = 'in_progress';
        }

        $progress->save();

        return response()->json(['data' => [
            'status' => $progress->status,
            'max_position_seconds' => $progress->max_position_seconds,
        ]]);
    }
}
