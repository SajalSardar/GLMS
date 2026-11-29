<?php

namespace Tests\Feature;

use App\Models\Role;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTrainingPermissionSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_trainer_and_national_admin_get_the_new_permissions(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $trainer = Role::where('name', 'trainer')->first();
        $nationalAdmin = Role::where('name', 'national_admin')->first();

        $this->assertTrue($trainer->hasPermission('teacher_training_courses.create'));
        $this->assertTrue($trainer->hasPermission('teacher_training_courses.publish'));
        $this->assertTrue($trainer->hasPermission('teacher_training_exams.publish'));
        $this->assertFalse($trainer->hasPermission('teacher_training_courses.delete'));

        $this->assertTrue($nationalAdmin->hasPermission('teacher_training_courses.delete'));
        $this->assertTrue($nationalAdmin->hasPermission('teacher_training_exams.delete'));
    }
}
