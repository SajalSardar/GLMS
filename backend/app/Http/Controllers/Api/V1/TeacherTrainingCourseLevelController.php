<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\TeacherTrainingCourseLevel;
use Illuminate\Http\JsonResponse;

class TeacherTrainingCourseLevelController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => TeacherTrainingCourseLevel::orderBy('sort_order')->get(),
        ]);
    }
}
