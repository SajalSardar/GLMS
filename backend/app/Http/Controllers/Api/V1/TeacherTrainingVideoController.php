<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreTeacherTrainingVideoRequest;
use App\Http\Requests\Api\V1\UpdateTeacherTrainingVideoRequest;
use App\Http\Resources\TeacherTrainingVideoResource;
use App\Models\TeacherTrainingVideo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TeacherTrainingVideoController extends Controller
{
    public function store(StoreTeacherTrainingVideoRequest $request): JsonResponse
    {
        $this->authorize('create', TeacherTrainingVideo::class);

        $data = $request->validated();

        if ($data['source_type'] === 'upload') {
            $file = $request->file('file');
            $disk = config('content.video_disk');
            $path = $file->storeAs(
                "teacher-training-videos/{$data['teacher_training_course_id']}",
                Str::uuid().'.'.$file->guessExtension(),
                $disk
            );

            $data['stored_path'] = $path;
            $data['disk'] = $disk;
            $data['mime_type'] = $file->getClientMimeType();
            $data['size_bytes'] = $file->getSize();
        }

        unset($data['file']);

        $video = TeacherTrainingVideo::create($data);

        return response()->json(['data' => new TeacherTrainingVideoResource($video)], 201);
    }

    public function update(UpdateTeacherTrainingVideoRequest $request, TeacherTrainingVideo $teacher_training_video): JsonResponse
    {
        $this->authorize('update', $teacher_training_video);

        $data = $request->validated();

        if ($request->hasFile('file')) {
            if ($teacher_training_video->disk && $teacher_training_video->stored_path) {
                Storage::disk($teacher_training_video->disk)->delete($teacher_training_video->stored_path);
            }

            $file = $request->file('file');
            $disk = config('content.video_disk');
            $path = $file->storeAs(
                "teacher-training-videos/{$teacher_training_video->teacher_training_course_id}",
                Str::uuid().'.'.$file->guessExtension(),
                $disk
            );

            $data['stored_path'] = $path;
            $data['disk'] = $disk;
            $data['mime_type'] = $file->getClientMimeType();
            $data['size_bytes'] = $file->getSize();
        }

        unset($data['file']);

        $teacher_training_video->update($data);

        return response()->json(['data' => new TeacherTrainingVideoResource($teacher_training_video)]);
    }

    public function destroy(TeacherTrainingVideo $teacher_training_video): Response
    {
        $this->authorize('delete', $teacher_training_video);

        if ($teacher_training_video->disk && $teacher_training_video->stored_path) {
            Storage::disk($teacher_training_video->disk)->delete($teacher_training_video->stored_path);
        }

        $teacher_training_video->delete();

        return response()->noContent();
    }

    public function stream(TeacherTrainingVideo $teacher_training_video): StreamedResponse
    {
        abort_if($teacher_training_video->source_type !== 'upload' || ! $teacher_training_video->stored_path, 404);

        return Storage::disk($teacher_training_video->disk)->response($teacher_training_video->stored_path);
    }
}
