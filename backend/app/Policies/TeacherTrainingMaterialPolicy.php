<?php

namespace App\Policies;

use App\Models\TeacherTrainingMaterial;
use Illuminate\Contracts\Auth\Authenticatable;

class TeacherTrainingMaterialPolicy
{
    public function create(Authenticatable $user): bool
    {
        return $user->hasPermission('teacher_training_materials.create');
    }

    public function delete(Authenticatable $user, TeacherTrainingMaterial $material): bool
    {
        return $user->hasPermission('teacher_training_materials.delete');
    }
}
