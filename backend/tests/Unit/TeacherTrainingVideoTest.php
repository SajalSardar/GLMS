<?php

namespace Tests\Unit;

use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingVideo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTrainingVideoTest extends TestCase
{
    use RefreshDatabase;

    private TeacherTrainingCourse $course;

    protected function setUp(): void
    {
        parent::setUp();
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $this->course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
    }

    public function test_youtube_video_belongs_to_course_and_defaults(): void
    {
        $video = TeacherTrainingVideo::create([
            'teacher_training_course_id' => $this->course->id,
            'source_type' => 'youtube',
            'youtube_video_id' => 'dQw4w9WgXcQ',
            'title' => 'Intro',
        ]);

        $this->assertSame($this->course->id, $video->course->id);
        $this->assertSame(90, $video->completion_threshold_percent);
        $this->assertTrue($video->is_enabled);
    }

    public function test_course_lists_videos_ordered_by_order_index(): void
    {
        TeacherTrainingVideo::create(['teacher_training_course_id' => $this->course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'a', 'title' => 'Second', 'order_index' => 2]);
        TeacherTrainingVideo::create(['teacher_training_course_id' => $this->course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'b', 'title' => 'First', 'order_index' => 1]);

        $this->assertSame(['First', 'Second'], $this->course->videos->pluck('title')->all());
    }

    public function test_uploaded_video_stores_file_columns(): void
    {
        $video = TeacherTrainingVideo::create([
            'teacher_training_course_id' => $this->course->id,
            'source_type' => 'upload',
            'stored_path' => 'teacher-training-videos/1/abc.mp4',
            'disk' => 'local',
            'mime_type' => 'video/mp4',
            'size_bytes' => 123456,
            'title' => 'Uploaded lesson',
        ]);

        $this->assertSame('upload', $video->source_type);
        $this->assertSame(123456, $video->size_bytes);
    }
}
