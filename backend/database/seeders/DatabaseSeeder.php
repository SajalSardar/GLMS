<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $this->call([
            DivisionSeeder::class,
            DistrictSeeder::class,
            UpazilaSeeder::class,
            SchoolSeeder::class,
            AcademicYearSeeder::class,
            HolidaySeeder::class,
            ClassroomSeeder::class,
            SubjectSeeder::class,
            ClassSeeder::class,
            ClassSubjectSeeder::class,
            TeacherTrainingCourseLevelSeeder::class,
            PermissionSeeder::class,
            RoleSeeder::class,
            RolePermissionSeeder::class,
            UserSeeder::class,
            TeacherStudentGuardianUserSeeder::class,
            StudentProfileSeeder::class,
            ClassRoutineSeeder::class,
            SectionBackfillSeeder::class,
            StudentDemoSeeder::class,
            GuardianSeeder::class,
            TimetableGenerationDemoSeeder::class,
            TeacherProfileSeeder::class,
            LmsContentDemoSeeder::class,
            ChapterMaterialDemoSeeder::class,
            AcademicExamResultsDemoSeeder::class,
            AcademicQuestionDemoSeeder::class,
            AttendanceDemoSeeder::class,
            StudentLeaveApplicationDemoSeeder::class,
            TeacherLeaveApplicationDemoSeeder::class,
            TeacherTrainingDemoSeeder::class,
        ]);
    }
}
