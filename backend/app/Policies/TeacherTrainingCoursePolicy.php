<?php

namespace App\Policies;

use App\Models\TeacherTrainingAssignment;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherUser;
use Illuminate\Contracts\Auth\Authenticatable;

class TeacherTrainingCoursePolicy
{
    public function viewAny(Authenticatable $user): bool
    {
        return $user->hasPermission('teacher_training_courses.view');
    }

    public function view(Authenticatable $user, TeacherTrainingCourse $course): bool
    {
        return $user->hasPermission('teacher_training_courses.view');
    }

    public function create(Authenticatable $user): bool
    {
        return $user->hasPermission('teacher_training_courses.create');
    }

    public function update(Authenticatable $user, TeacherTrainingCourse $course): bool
    {
        return $user->hasPermission('teacher_training_courses.update');
    }

    public function delete(Authenticatable $user, TeacherTrainingCourse $course): bool
    {
        return $user->hasPermission('teacher_training_courses.delete');
    }

    public function publish(Authenticatable $user, TeacherTrainingCourse $course): bool
    {
        return $user->hasPermission('teacher_training_courses.publish');
    }

    public function viewMine(Authenticatable $user, TeacherTrainingCourse $course): bool
    {
        return $user instanceof TeacherUser
            && TeacherTrainingAssignment::where('teacher_training_course_id', $course->id)
                ->where('teacher_user_id', $user->id)
                ->exists();
    }
}
