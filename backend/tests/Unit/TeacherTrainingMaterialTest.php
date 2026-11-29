<?php

namespace Tests\Unit;

use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingMaterial;
use App\Models\TeacherTrainingVideo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTrainingMaterialTest extends TestCase
{
    use RefreshDatabase;

    public function test_material_belongs_to_video_and_video_lists_materials(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $video = TeacherTrainingVideo::create(['teacher_training_course_id' => $course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'a', 'title' => 'Intro']);

        $material = TeacherTrainingMaterial::create([
            'teacher_training_video_id' => $video->id,
            'type' => 'pdf',
            'title' => 'Handout',
            'original_filename' => 'handout.pdf',
            'stored_path' => 'teacher-training-materials/1/abc.pdf',
            'disk' => 'local',
            'mime_type' => 'application/pdf',
            'size_bytes' => 2048,
        ]);

        $this->assertSame($video->id, $material->video->id);
        $this->assertSame('Handout', $video->materials->first()->title);
    }
}
