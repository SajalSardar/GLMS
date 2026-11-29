<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\TeacherTrainingCertificate;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseCompletion;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingExam;
use App\Models\TeacherTrainingExamAttempt;
use App\Models\TeacherUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class TeacherTrainingCertificateControllerTest extends TestCase
{
    use CreatesAuthorizedActors;
    use RefreshDatabase;

    private function makeCertificate(): array
    {
        $level = TeacherTrainingCourseLevel::firstOrCreate(['code' => 'secondary'], ['name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id, 'pass_mark_percent' => 50]);
        $attempt = TeacherTrainingExamAttempt::create([
            'teacher_training_exam_id' => $exam->id, 'teacher_user_id' => $teacher->id,
            'attempt_number' => 1, 'status' => 'submitted', 'started_at' => now(), 'submitted_at' => now(),
            'score' => 90, 'total_possible_marks' => 100, 'passed' => true,
        ]);
        $completion = TeacherTrainingCourseCompletion::create([
            'teacher_training_course_id' => $course->id, 'teacher_user_id' => $teacher->id,
            'teacher_training_exam_attempt_id' => $attempt->id, 'completed_at' => now(),
        ]);
        $certificate = TeacherTrainingCertificate::create([
            'teacher_training_course_completion_id' => $completion->id, 'teacher_user_id' => $teacher->id,
            'teacher_training_course_id' => $course->id, 'certificate_number' => 'TTC-'.$completion->id,
            'score_percent' => 90, 'issued_at' => now(),
        ]);

        return [$teacher, $certificate];
    }

    public function test_mine_lists_only_the_authenticated_teachers_certificates(): void
    {
        [$teacher, $certificate] = $this->makeCertificate();
        [, $otherCertificate] = $this->makeCertificate();

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/teacher-training/certificates/mine')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.certificate_number', $certificate->certificate_number);
    }

    public function test_mine_is_forbidden_for_a_non_teacher_actor(): void
    {
        $this->makeCertificate();
        $actor = $this->actorWithNoPermissions();

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/v1/teacher-training/certificates/mine')
            ->assertForbidden();
    }

    public function test_show_is_visible_to_the_owning_teacher(): void
    {
        [$teacher, $certificate] = $this->makeCertificate();

        $this->actingAs($teacher, 'sanctum')
            ->getJson("/api/v1/teacher-training-certificates/{$certificate->id}")
            ->assertOk()
            ->assertJsonPath('data.score_percent', 90);
    }

    public function test_show_is_forbidden_for_an_unrelated_teacher(): void
    {
        [, $certificate] = $this->makeCertificate();
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $other = TeacherUser::factory()->create(['role_id' => $role->id]);

        $this->actingAs($other, 'sanctum')
            ->getJson("/api/v1/teacher-training-certificates/{$certificate->id}")
            ->assertForbidden();
    }

    public function test_show_is_visible_to_a_trainer_for_oversight(): void
    {
        [, $certificate] = $this->makeCertificate();
        $trainer = $this->actorWithPermissions(['teacher_training_courses.view']);

        $this->actingAs($trainer, 'sanctum')
            ->getJson("/api/v1/teacher-training-certificates/{$certificate->id}")
            ->assertOk();
    }
}
