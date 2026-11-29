<?php

namespace App\Policies;

use App\Models\TeacherTrainingCourse;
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
}
