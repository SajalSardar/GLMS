<?php

namespace Database\Seeders;

use App\Models\TeacherTrainingCourseLevel;
use Illuminate\Database\Seeder;

class TeacherTrainingCourseLevelSeeder extends Seeder
{
    public function run(): void
    {
        $levels = [
            ['code' => 'primary', 'name' => 'Primary', 'bn_name' => 'প্রাথমিক', 'sort_order' => 1],
            ['code' => 'secondary', 'name' => 'Secondary', 'bn_name' => 'মাধ্যমিক', 'sort_order' => 2],
            ['code' => 'higher_secondary', 'name' => 'Higher Secondary', 'bn_name' => 'উচ্চ মাধ্যমিক', 'sort_order' => 3],
            ['code' => 'college', 'name' => 'College', 'bn_name' => 'কলেজ', 'sort_order' => 4],
        ];

        foreach ($levels as $level) {
            TeacherTrainingCourseLevel::updateOrCreate(['code' => $level['code']], $level);
        }
    }
}
