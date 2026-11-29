<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreTeacherTrainingExamQuestionRequest;
use App\Http\Requests\Api\V1\UpdateTeacherTrainingExamQuestionRequest;
use App\Http\Resources\TeacherTrainingExamQuestionResource;
use App\Models\TeacherTrainingExam;
use App\Models\TeacherTrainingExamOption;
use App\Models\TeacherTrainingExamQuestion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class TeacherTrainingExamQuestionController extends Controller
{
    public function store(StoreTeacherTrainingExamQuestionRequest $request): JsonResponse
    {
        $data = $request->validated();

        $question = TeacherTrainingExamQuestion::create([
            'teacher_training_exam_id' => $data['teacher_training_exam_id'],
            'question_text' => $data['question_text'],
            'bn_question_text' => $data['bn_question_text'] ?? null,
            'marks' => $data['marks'] ?? 1,
            'order_index' => $data['order_index'] ?? 0,
        ]);

        $this->replaceOptions($question, $data['options']);

        return response()->json(['data' => new TeacherTrainingExamQuestionResource($question->load('options'))], 201);
    }

    public function update(UpdateTeacherTrainingExamQuestionRequest $request, TeacherTrainingExamQuestion $teacher_training_exam_question): JsonResponse
    {
        $data = $request->validated();

        $teacher_training_exam_question->update(array_diff_key($data, ['options' => null]));

        if (array_key_exists('options', $data)) {
            $this->replaceOptions($teacher_training_exam_question, $data['options']);
        }

        return response()->json(['data' => new TeacherTrainingExamQuestionResource($teacher_training_exam_question->load('options'))]);
    }

    public function destroy(TeacherTrainingExamQuestion $teacher_training_exam_question): Response
    {
        // destroy() has no FormRequest of its own (unlike store()/update()),
        // so this is the only authorization check it gets — not a redundant
        // defense-in-depth duplicate like the ones in store()/update() below.
        $this->authorize('update', TeacherTrainingExam::class);

        $teacher_training_exam_question->delete();

        return response()->noContent();
    }

    private function replaceOptions(TeacherTrainingExamQuestion $question, array $options): void
    {
        $question->options()->delete();

        foreach ($options as $index => $option) {
            TeacherTrainingExamOption::create([
                'teacher_training_exam_question_id' => $question->id,
                'option_text' => $option['option_text'],
                'bn_option_text' => $option['bn_option_text'] ?? null,
                'is_correct' => $option['is_correct'],
                'order_index' => $option['order_index'] ?? $index,
            ]);
        }
    }
}
