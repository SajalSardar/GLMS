<?php

namespace App\Policies;

use App\Models\TeacherTrainingVideo;
use Illuminate\Contracts\Auth\Authenticatable;

class TeacherTrainingVideoPolicy
{
    public function create(Authenticatable $user): bool
    {
        return $user->hasPermission('teacher_training_videos.create');
    }

    public function update(Authenticatable $user, TeacherTrainingVideo $video): bool
    {
        return $user->hasPermission('teacher_training_videos.update');
    }

    public function delete(Authenticatable $user, TeacherTrainingVideo $video): bool
    {
        return $user->hasPermission('teacher_training_videos.delete');
    }
}
