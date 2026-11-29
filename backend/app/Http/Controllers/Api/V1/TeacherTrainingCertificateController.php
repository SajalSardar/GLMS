<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\TeacherTrainingCertificateResource;
use App\Models\TeacherTrainingCertificate;
use App\Models\TeacherUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TeacherTrainingCertificateController extends Controller
{
    public function mine(Request $request): JsonResponse
    {
        $teacher = $request->user('sanctum');
        abort_unless($teacher instanceof TeacherUser, 403);

        $certificates = TeacherTrainingCertificate::where('teacher_user_id', $teacher->id)
            ->with('course')
            ->latest('issued_at')
            ->get();

        return response()->json(['data' => TeacherTrainingCertificateResource::collection($certificates)]);
    }

    public function show(TeacherTrainingCertificate $teacher_training_certificate): JsonResponse
    {
        $this->authorize('view', $teacher_training_certificate);

        return response()->json(['data' => new TeacherTrainingCertificateResource($teacher_training_certificate->load(['course', 'teacher']))]);
    }
}
