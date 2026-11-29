<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreTeacherTrainingMaterialRequest;
use App\Http\Resources\TeacherTrainingMaterialResource;
use App\Models\TeacherTrainingMaterial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TeacherTrainingMaterialController extends Controller
{
    public function store(StoreTeacherTrainingMaterialRequest $request): JsonResponse
    {
        $this->authorize('create', TeacherTrainingMaterial::class);

        $file = $request->file('file');
        $disk = config('content.pdf_disk');
        $path = $file->storeAs(
            "teacher-training-materials/{$request->integer('teacher_training_video_id')}",
            Str::uuid().'.'.$file->guessExtension(),
            $disk
        );

        $material = TeacherTrainingMaterial::create([
            'teacher_training_video_id' => $request->integer('teacher_training_video_id'),
            'type' => $request->input('type'),
            'title' => $request->input('title'),
            'original_filename' => $file->getClientOriginalName(),
            'stored_path' => $path,
            'disk' => $disk,
            'mime_type' => $file->getClientMimeType(),
            'size_bytes' => $file->getSize(),
            'order_index' => $request->input('order_index', 0),
        ]);

        return response()->json(['data' => new TeacherTrainingMaterialResource($material)], 201);
    }

    /**
     * Reached only through a temporary signed URL (see the `signed` route
     * group), the same way chapter-materials.download is. Authorization is
     * the signature itself: the URL is minted per material by
     * TeacherTrainingMyCourseController::show(), which already checks the
     * teacher is assigned to the course.
     */
    public function download(TeacherTrainingMaterial $teacher_training_material): StreamedResponse
    {
        abort_unless($teacher_training_material->stored_path, 404);

        return Storage::disk($teacher_training_material->disk)->download(
            $teacher_training_material->stored_path,
            $teacher_training_material->original_filename
        );
    }

    public function destroy(TeacherTrainingMaterial $teacher_training_material): Response
    {
        $this->authorize('delete', $teacher_training_material);

        Storage::disk($teacher_training_material->disk)->delete($teacher_training_material->stored_path);
        $teacher_training_material->delete();

        return response()->noContent();
    }
}
