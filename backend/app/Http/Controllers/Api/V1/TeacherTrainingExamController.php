<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateTeacherTrainingExamRequest;
use App\Http\Resources\TeacherTrainingExamResource;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingExam;
use Illuminate\Http\JsonResponse;

class TeacherTrainingExamController extends Controller
{
    public function show(TeacherTrainingCourse $teacher_training_course): JsonResponse
    {
        $this->authorize('view', TeacherTrainingExam::class);

        $exam = $teacher_training_course->exam()->with('questions.options')->first();

        return response()->json(['data' => $exam ? new TeacherTrainingExamResource($exam) : null]);
    }

    public function update(UpdateTeacherTrainingExamRequest $request, TeacherTrainingCourse $teacher_training_course): JsonResponse
    {
        $this->authorize('update', TeacherTrainingExam::class);

        $exam = TeacherTrainingExam::updateOrCreate(
            ['teacher_training_course_id' => $teacher_training_course->id],
            $request->validated()
        );

        return response()->json(['data' => new TeacherTrainingExamResource($exam->load('questions.options'))]);
    }

    public function publish(TeacherTrainingCourse $teacher_training_course): JsonResponse
    {
        $this->authorize('publish', TeacherTrainingExam::class);

        $exam = $teacher_training_course->exam;
        abort_if($exam === null, 404);

        $exam->update(['status' => 'published']);

        return response()->json(['data' => new TeacherTrainingExamResource($exam->load('questions.options'))]);
    }
}
