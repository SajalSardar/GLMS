<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Book;
use App\Models\Chapter;
use App\Models\ClassVersion;
use App\Models\District;
use App\Models\Division;
use App\Models\Exam;
use App\Models\Guardian;
use App\Models\GuardianUser;
use App\Models\Permission;
use App\Models\Question;
use App\Models\Role;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Shift;
use App\Models\StudentProfile;
use App\Models\StudentUser;
use App\Models\Subject;
use App\Models\Upazila;
use App\Models\Version;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class ExamAttemptControllerTest extends TestCase
{
    use CreatesAuthorizedActors;
    use RefreshDatabase;

    private School $school;

    private ClassVersion $version;

    private Subject $subject;

    private AcademicYear $academicYear;

    private Chapter $chapter;

    private Section $section;

    private Exam $manualExam;

    protected function setUp(): void
    {
        parent::setUp();

        $division = Division::create(['name' => 'Division', 'bn_name' => 'বিভাগ']);
        $district = District::create(['division_id' => $division->id, 'name' => 'District', 'bn_name' => 'জেলা']);
        $upazila = Upazila::create(['district_id' => $district->id, 'name' => 'Upazila', 'bn_name' => 'উপজেলা']);
        $this->school = School::create(['division_id' => $division->id, 'district_id' => $district->id, 'upazila_id' => $upazila->id, 'name' => 'School']);

        $this->subject = Subject::create(['name' => 'Mathematics']);

        $class = SchoolClass::create(['school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'name' => 'Class 6']);
        $this->version = ClassVersion::create(['class_id' => $class->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'version_id' => Version::where('name', 'Bangla')->value('id')]);
        $this->academicYear = AcademicYear::create(['school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);

        $shift = Shift::create(['class_version_id' => $this->version->id, 'academic_year_id' => $this->academicYear->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'name' => 'Shift', 'start_time' => '08:00', 'end_time' => '13:00', 'days_of_week' => ['saturday']]);
        $this->section = Section::create(['shift_id' => $shift->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'name' => 'Section A']);

        $book = Book::create(['class_id' => $this->version->class_id, 'version_id' => $this->version->version_id, 'subject_id' => $this->subject->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'name' => 'Mathematics Book']);
        $this->chapter = Chapter::create(['book_id' => $book->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'name' => 'Chapter 1']);

        $this->manualExam = Exam::create(['class_version_id' => $this->version->id, 'subject_id' => $this->subject->id, 'academic_year_id' => $this->academicYear->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'name' => 'Midterm', 'selection_mode' => 'manual', 'status' => 'published']);

        $question = Question::create(['chapter_id' => $this->chapter->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'question_type' => 'mcq_single', 'question_text' => 'Q1', 'marks' => 5]);
        $this->manualExam->questions()->attach($question->id, ['order_index' => 0]);
    }

    private function eligibleStudent(): StudentUser
    {
        $role = Role::create(['name' => 'student_'.uniqid(), 'label' => 'Student']);
        $permission = Permission::firstOrCreate(['name' => 'exam_attempts.create'], ['label' => 'Start exam attempts']);
        $role->permissions()->attach($permission);

        $user = StudentUser::factory()->create(['role_id' => $role->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        StudentProfile::create(['user_id' => $user->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'section_id' => $this->section->id]);

        return $user;
    }

    public function test_an_eligible_student_can_start_an_attempt(): void
    {
        $student = $this->eligibleStudent();

        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/exams/{$this->manualExam->id}/attempts")
            ->assertCreated()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.attempt_number', 1)
            ->assertJsonCount(1, 'data.questions');
    }

    public function test_start_is_rejected_for_an_unpublished_exam(): void
    {
        $this->manualExam->update(['status' => 'draft']);
        $student = $this->eligibleStudent();

        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/exams/{$this->manualExam->id}/attempts")
            ->assertUnprocessable();
    }

    public function test_start_is_rejected_for_a_student_in_a_different_class_version(): void
    {
        $otherClass = SchoolClass::create(['school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'name' => 'Class 7']);
        $otherVersion = ClassVersion::create(['class_id' => $otherClass->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'version_id' => Version::where('name', 'Bangla')->value('id')]);
        $otherShift = Shift::create(['class_version_id' => $otherVersion->id, 'academic_year_id' => $this->academicYear->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'name' => 'Shift', 'start_time' => '08:00', 'end_time' => '13:00', 'days_of_week' => ['saturday']]);
        $otherSection = Section::create(['shift_id' => $otherShift->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'name' => 'Section B']);

        $role = Role::create(['name' => 'student_ineligible', 'label' => 'Student']);
        $permission = Permission::firstOrCreate(['name' => 'exam_attempts.create'], ['label' => 'Start exam attempts']);
        $role->permissions()->attach($permission);
        $user = StudentUser::factory()->create(['role_id' => $role->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id]);
        StudentProfile::create(['user_id' => $user->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'section_id' => $otherSection->id]);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/exams/{$this->manualExam->id}/attempts")
            ->assertUnprocessable();
    }

    public function test_start_is_rejected_once_max_attempts_is_exceeded(): void
    {
        $this->manualExam->update(['max_attempts' => 1]);
        $student = $this->eligibleStudent();

        $this->actingAs($student, 'sanctum')->postJson("/api/v1/exams/{$this->manualExam->id}/attempts")->assertCreated();
        $this->actingAs($student, 'sanctum')->postJson("/api/v1/exams/{$this->manualExam->id}/attempts")->assertUnprocessable();
    }

    public function test_per_attempt_random_start_rejects_a_too_small_pool(): void
    {
        $exam = Exam::create(['class_version_id' => $this->version->id, 'subject_id' => $this->subject->id, 'academic_year_id' => $this->academicYear->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'name' => 'Final', 'selection_mode' => 'per_attempt_random', 'random_question_count' => 5, 'marks_per_question' => 2, 'status' => 'published']);
        $student = $this->eligibleStudent();

        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/exams/{$exam->id}/attempts")
            ->assertUnprocessable();
    }

    public function test_per_attempt_random_start_performs_the_draw_and_snapshots_marks_per_question(): void
    {
        foreach (range(1, 5) as $i) {
            Question::create(['chapter_id' => $this->chapter->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'question_type' => 'mcq_single', 'question_text' => "Random Q{$i}", 'marks' => $i + 10]);
        }

        $exam = Exam::create(['class_version_id' => $this->version->id, 'subject_id' => $this->subject->id, 'academic_year_id' => $this->academicYear->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'name' => 'Final', 'selection_mode' => 'per_attempt_random', 'random_question_count' => 3, 'marks_per_question' => 2, 'status' => 'published']);
        $student = $this->eligibleStudent();

        $response = $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/exams/{$exam->id}/attempts")
            ->assertCreated();

        $response->assertJsonCount(3, 'data.questions');

        foreach ($response->json('data.questions') as $attemptQuestion) {
            $this->assertSame(2, $attemptQuestion['marks']);
        }
    }

    public function test_start_is_rejected_when_available_from_is_in_the_future(): void
    {
        $this->manualExam->update(['available_from' => now()->addDay()]);
        $student = $this->eligibleStudent();

        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/exams/{$this->manualExam->id}/attempts")
            ->assertUnprocessable();
    }

    public function test_start_is_rejected_when_available_until_is_in_the_past(): void
    {
        $this->manualExam->update(['available_until' => now()->subDay()]);
        $student = $this->eligibleStudent();

        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/exams/{$this->manualExam->id}/attempts")
            ->assertUnprocessable();
    }

    public function test_show_is_visible_to_the_owner_a_linked_guardian_and_management_but_not_an_unrelated_student(): void
    {
        $student = $this->eligibleStudent();
        $attemptId = $this->actingAs($student, 'sanctum')->postJson("/api/v1/exams/{$this->manualExam->id}/attempts")->json('data.id');

        $this->actingAs($student, 'sanctum')->getJson("/api/v1/exam-attempts/{$attemptId}")->assertOk();

        $guardian = Guardian::create(['name' => 'Guardian', 'phone' => '01700000001', 'user_id' => GuardianUser::factory()->create(['school_id' => $this->school->id, 'district_id' => $this->school->district_id])->id]);
        $studentProfile = StudentProfile::where('user_id', $student->id)->first();
        $guardian->students()->attach($studentProfile->id, ['relation' => 'father', 'is_primary' => true]);
        $this->actingAs($guardian->user, 'sanctum')->getJson("/api/v1/exam-attempts/{$attemptId}")->assertOk();

        $manager = $this->actorWithPermissions(['exam_attempts.view'], $this->school->id, $this->school->district_id);
        $this->actingAs($manager, 'sanctum')->getJson("/api/v1/exam-attempts/{$attemptId}")->assertOk();

        $unrelatedStudent = $this->eligibleStudent();
        $this->actingAs($unrelatedStudent, 'sanctum')->getJson("/api/v1/exam-attempts/{$attemptId}")->assertForbidden();
    }

    public function test_submitted_attempt_includes_bn_question_text(): void
    {
        $question = Question::create([
            'chapter_id' => $this->chapter->id,
            'school_id' => $this->school->id,
            'district_id' => $this->school->district_id,
            'question_type' => 'mcq_single',
            'question_text' => 'What is 2+2?',
            'bn_question_text' => 'দুই যোগ দুই কত?',
            'marks' => 5,
        ]);
        $exam = Exam::create(['class_version_id' => $this->version->id, 'subject_id' => $this->subject->id, 'academic_year_id' => $this->academicYear->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'name' => 'Bangla Exam', 'selection_mode' => 'manual', 'status' => 'published']);
        $exam->questions()->attach($question->id, ['order_index' => 0]);

        $student = $this->eligibleStudent();
        $attemptId = $this->actingAs($student, 'sanctum')->postJson("/api/v1/exams/{$exam->id}/attempts")->json('data.id');

        $response = $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/exam-attempts/{$attemptId}/submit")
            ->assertOk();

        $response->assertJsonPath('data.questions.0.question_text', $question->question_text);
        $response->assertJsonPath('data.questions.0.bn_question_text', $question->bn_question_text);
    }

    public function test_index_lists_attempts_for_management_but_not_for_a_student(): void
    {
        $student = $this->eligibleStudent();
        $this->actingAs($student, 'sanctum')->postJson("/api/v1/exams/{$this->manualExam->id}/attempts")->assertCreated();

        $manager = $this->actorWithPermissions(['exam_attempts.view'], $this->school->id, $this->school->district_id);
        $this->actingAs($manager, 'sanctum')
            ->getJson("/api/v1/exams/{$this->manualExam->id}/attempts")
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($student, 'sanctum')->getJson("/api/v1/exams/{$this->manualExam->id}/attempts")->assertForbidden();
    }

    public function test_mine_lists_only_my_own_submitted_practice_exam_attempts(): void
    {
        $practiceExam = Exam::create(['class_version_id' => $this->version->id, 'subject_id' => $this->subject->id, 'academic_year_id' => $this->academicYear->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'name' => 'Practice-xyz', 'selection_mode' => 'manual', 'status' => 'published', 'is_practice' => true, 'passing_score_percent' => 40]);
        $question = Question::create(['chapter_id' => $this->chapter->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'question_type' => 'mcq_single', 'question_text' => 'Q', 'marks' => 5]);
        $practiceExam->questions()->attach($question->id, ['order_index' => 0]);

        $student = $this->eligibleStudent();
        $attemptId = $this->actingAs($student, 'sanctum')->postJson("/api/v1/exams/{$practiceExam->id}/attempts")->json('data.id');
        $this->actingAs($student, 'sanctum')->postJson("/api/v1/exam-attempts/{$attemptId}/submit")->assertOk();

        // An in_progress attempt on the non-practice exam, and a second
        // student's own submitted practice attempt — neither should appear
        // in the first student's list.
        $this->actingAs($student, 'sanctum')->postJson("/api/v1/exams/{$this->manualExam->id}/attempts")->assertCreated();

        $otherStudent = $this->eligibleStudent();
        $otherAttemptId = $this->actingAs($otherStudent, 'sanctum')->postJson("/api/v1/exams/{$practiceExam->id}/attempts")->json('data.id');
        $this->actingAs($otherStudent, 'sanctum')->postJson("/api/v1/exam-attempts/{$otherAttemptId}/submit")->assertOk();

        $response = $this->actingAs($student, 'sanctum')
            ->getJson('/api/v1/my-exam-attempts')
            ->assertOk();

        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.exam_id', $practiceExam->id);
        $response->assertJsonPath('data.0.status', 'submitted');
        $response->assertJsonPath('data.0.exam.subject.name', $this->subject->name);
    }

    public function test_mine_is_forbidden_for_a_non_student_actor(): void
    {
        $teacher = $this->teacherActorWithPermissions([], $this->school->id, $this->school->district_id);

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/my-exam-attempts')
            ->assertForbidden();
    }

    public function test_a_guardian_can_view_their_linked_childs_practice_exam_history(): void
    {
        $practiceExam = Exam::create(['class_version_id' => $this->version->id, 'subject_id' => $this->subject->id, 'academic_year_id' => $this->academicYear->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'name' => 'Practice-xyz', 'selection_mode' => 'manual', 'status' => 'published', 'is_practice' => true, 'passing_score_percent' => 40]);
        $question = Question::create(['chapter_id' => $this->chapter->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'question_type' => 'mcq_single', 'question_text' => 'Q', 'marks' => 5]);
        $practiceExam->questions()->attach($question->id, ['order_index' => 0]);

        $student = $this->eligibleStudent();
        $attemptId = $this->actingAs($student, 'sanctum')->postJson("/api/v1/exams/{$practiceExam->id}/attempts")->json('data.id');
        $this->actingAs($student, 'sanctum')->postJson("/api/v1/exam-attempts/{$attemptId}/submit")->assertOk();

        $studentProfile = StudentProfile::where('user_id', $student->id)->first();
        $guardianUser = $this->guardianActorWithPermissions([], $this->school->id, $this->school->district_id);
        $guardian = Guardian::create(['user_id' => $guardianUser->id, 'name' => 'Guardian', 'phone' => '01700000001']);
        $guardian->students()->attach($studentProfile->id, ['relation' => 'father', 'is_primary' => true]);

        $response = $this->actingAs($guardianUser, 'sanctum')
            ->getJson("/api/v1/my-exam-attempts?student_profile_id={$studentProfile->id}")
            ->assertOk();

        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.exam_id', $practiceExam->id);
    }

    public function test_mine_requires_student_profile_id_for_a_guardian(): void
    {
        $guardianUser = $this->guardianActorWithPermissions([], $this->school->id, $this->school->district_id);

        $this->actingAs($guardianUser, 'sanctum')
            ->getJson('/api/v1/my-exam-attempts')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('student_profile_id');
    }

    public function test_mine_rejects_a_guardian_requesting_a_child_not_linked_to_them(): void
    {
        $student = $this->eligibleStudent();
        $studentProfile = StudentProfile::where('user_id', $student->id)->first();

        $guardianUser = $this->guardianActorWithPermissions([], $this->school->id, $this->school->district_id);
        Guardian::create(['user_id' => $guardianUser->id, 'name' => 'Guardian', 'phone' => '01700000002']);

        $this->actingAs($guardianUser, 'sanctum')
            ->getJson("/api/v1/my-exam-attempts?student_profile_id={$studentProfile->id}")
            ->assertForbidden();
    }

    public function test_eligible_random_question_ids_pools_chapters_across_class_versions_when_narrowed(): void
    {
        $otherSchool = School::create(['division_id' => $this->school->division_id, 'district_id' => $this->school->district_id, 'upazila_id' => $this->school->upazila_id, 'name' => 'Other School']);
        $otherClass = SchoolClass::create(['name' => 'Class 6 Other']);
        $otherVersion = ClassVersion::create(['class_id' => $otherClass->id, 'school_id' => $otherSchool->id, 'district_id' => $otherSchool->district_id, 'version_id' => Version::where('name', 'Bangla')->value('id')]);
        $otherBook = Book::create(['class_id' => $otherVersion->class_id, 'version_id' => $otherVersion->version_id, 'subject_id' => $this->subject->id, 'school_id' => $otherSchool->id, 'district_id' => $otherSchool->district_id, 'name' => 'Other Book']);
        $otherChapter = Chapter::create(['book_id' => $otherBook->id, 'school_id' => $otherSchool->id, 'district_id' => $otherSchool->district_id, 'name' => 'Other Chapter']);
        $otherQuestion = Question::create(['chapter_id' => $otherChapter->id, 'school_id' => $otherSchool->id, 'district_id' => $otherSchool->district_id, 'question_type' => 'mcq_single', 'question_text' => 'Other Q', 'marks' => 1]);

        // $this->chapter (from setUp) belongs to $this->version's school;
        // $otherChapter belongs to a completely different school/class_version.
        // Narrowing the exam's own class_version_id/subject_id to $this->version
        // but pointing exam_random_chapters at BOTH chapters must still surface
        // both chapters' questions — not just $this->chapter's.
        $exam = Exam::create(['class_version_id' => $this->version->id, 'subject_id' => $this->subject->id, 'academic_year_id' => $this->academicYear->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'name' => 'Cross-School Practice', 'selection_mode' => 'per_attempt_random', 'random_question_count' => 2, 'marks_per_question' => 1, 'status' => 'published']);

        $ownQuestion = Question::create(['chapter_id' => $this->chapter->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'question_type' => 'mcq_single', 'question_text' => 'Own Q', 'marks' => 1]);

        $exam->randomChapters()->attach([$this->chapter->id, $otherChapter->id]);

        $eligible = $exam->eligibleRandomQuestionIds();

        $this->assertTrue($eligible->contains($ownQuestion->id));
        $this->assertTrue($eligible->contains($otherQuestion->id));
    }

    public function test_eligible_random_question_ids_still_filters_to_the_exams_own_class_version_when_not_narrowed(): void
    {
        $otherSchool = School::create(['division_id' => $this->school->division_id, 'district_id' => $this->school->district_id, 'upazila_id' => $this->school->upazila_id, 'name' => 'Other School']);
        $otherClass = SchoolClass::create(['name' => 'Class 6 Other 2']);
        $otherVersion = ClassVersion::create(['class_id' => $otherClass->id, 'school_id' => $otherSchool->id, 'district_id' => $otherSchool->district_id, 'version_id' => Version::where('name', 'Bangla')->value('id')]);
        $otherBook = Book::create(['class_id' => $otherVersion->class_id, 'version_id' => $otherVersion->version_id, 'subject_id' => $this->subject->id, 'school_id' => $otherSchool->id, 'district_id' => $otherSchool->district_id, 'name' => 'Other Book 2']);
        $otherChapter = Chapter::create(['book_id' => $otherBook->id, 'school_id' => $otherSchool->id, 'district_id' => $otherSchool->district_id, 'name' => 'Other Chapter 2']);
        $otherQuestion = Question::create(['chapter_id' => $otherChapter->id, 'school_id' => $otherSchool->id, 'district_id' => $otherSchool->district_id, 'question_type' => 'mcq_single', 'question_text' => 'Other Q 2', 'marks' => 1]);

        $exam = Exam::create(['class_version_id' => $this->version->id, 'subject_id' => $this->subject->id, 'academic_year_id' => $this->academicYear->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'name' => 'Unnarrowed', 'selection_mode' => 'per_attempt_random', 'random_question_count' => 1, 'marks_per_question' => 1, 'status' => 'published']);

        $ownQuestion = Question::create(['chapter_id' => $this->chapter->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'question_type' => 'mcq_single', 'question_text' => 'Own Q 2', 'marks' => 1]);

        // No exam_random_chapters attached at all — must fall back to
        // "every chapter under this exam's own class_version_id/subject_id",
        // exactly as before this task's change. setUp() already seeds one
        // question ("Q1") into $this->chapter, so the pool is $ownQuestion
        // plus that seeded question — 2 total — and must exclude the other
        // school's chapter entirely.
        $eligible = $exam->eligibleRandomQuestionIds();

        $this->assertTrue($eligible->contains($ownQuestion->id));
        $this->assertFalse($eligible->contains($otherQuestion->id));
        $this->assertCount(2, $eligible);
    }
}
