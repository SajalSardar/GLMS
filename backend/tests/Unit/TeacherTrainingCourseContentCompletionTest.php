<?php

namespace Tests\Unit;

use App\Models\Role;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingVideo;
use App\Models\TeacherTrainingVideoProgress;
use App\Models\TeacherUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTrainingCourseContentCompletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_course_is_not_complete_until_every_enabled_video_is_completed_for_the_teacher(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $videoOne = TeacherTrainingVideo::create(['teacher_training_course_id' => $course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'a', 'title' => 'One']);
        $videoTwo = TeacherTrainingVideo::create(['teacher_training_course_id' => $course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'b', 'title' => 'Two']);
        $disabledVideo = TeacherTrainingVideo::create(['teacher_training_course_id' => $course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'c', 'title' => 'Disabled', 'is_enabled' => false]);

        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);

        $this->assertFalse($course->isContentCompleteFor($teacher));

        TeacherTrainingVideoProgress::create(['teacher_training_video_id' => $videoOne->id, 'teacher_user_id' => $teacher->id, 'status' => 'completed', 'completed_at' => now()]);
        $this->assertFalse($course->isContentCompleteFor($teacher));

        TeacherTrainingVideoProgress::create(['teacher_training_video_id' => $videoTwo->id, 'teacher_user_id' => $teacher->id, 'status' => 'completed', 'completed_at' => now()]);
        $this->assertTrue($course->isContentCompleteFor($teacher));
    }
}
