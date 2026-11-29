<?php

namespace App\Policies;

use Illuminate\Contracts\Auth\Authenticatable;

class TeacherTrainingExamPolicy
{
    // No model instance is passed to any of these — a course's exam may
    // not exist yet (update() upserts it), so these abilities are always
    // checked class-string style: can('update', TeacherTrainingExam::class).
    public function view(Authenticatable $user): bool
    {
        return $user->hasPermission('teacher_training_exams.view');
    }

    public function update(Authenticatable $user): bool
    {
        return $user->hasPermission('teacher_training_exams.update');
    }

    public function publish(Authenticatable $user): bool
    {
        return $user->hasPermission('teacher_training_exams.publish');
    }
}
