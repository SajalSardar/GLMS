<?php

namespace App\Policies;

use App\Models\TeacherTrainingCertificate;
use App\Models\TeacherUser;
use Illuminate\Contracts\Auth\Authenticatable;

class TeacherTrainingCertificatePolicy
{
    public function view(Authenticatable $user, TeacherTrainingCertificate $certificate): bool
    {
        if ($user instanceof TeacherUser) {
            return $certificate->teacher_user_id === $user->id;
        }

        return $user->hasPermission('teacher_training_courses.view');
    }
}
