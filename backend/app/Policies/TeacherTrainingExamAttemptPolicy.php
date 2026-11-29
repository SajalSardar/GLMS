<?php

namespace App\Policies;

use App\Models\TeacherTrainingExamAttempt;
use App\Models\TeacherUser;
use Illuminate\Contracts\Auth\Authenticatable;

class TeacherTrainingExamAttemptPolicy
{
    public function view(Authenticatable $user, TeacherTrainingExamAttempt $attempt): bool
    {
        return $user instanceof TeacherUser && $attempt->teacher_user_id === $user->id;
    }

    public function update(Authenticatable $user, TeacherTrainingExamAttempt $attempt): bool
    {
        return $this->view($user, $attempt);
    }
}
