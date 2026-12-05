<?php

namespace Tests\Unit;

use App\Models\AcademicYear;
use App\Models\Book;
use App\Models\Chapter;
use App\Models\ClassVersion;
use App\Models\District;
use App\Models\Division;
use App\Models\Exam;
use App\Models\Question;
use App\Models\Role;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Upazila;
use App\Models\User;
use App\Models\Version;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class ExamTenantScopeTest extends TestCase
{
    use RefreshDatabase;

    private Exam $examA;

    private School $schoolA;

    private ClassVersion $versionA;

    private Subject $subject;

    private AcademicYear $academicYearA;

    protected function setUp(): void
    {
        parent::setUp();

        $division = Division::create(['name' => 'Division', 'bn_name' => 'বিভাগ']);
        $districtA = District::create(['division_id' => $division->id, 'name' => 'District A', 'bn_name' => 'জেলা এ']);
        $districtB = District::create(['division_id' => $division->id, 'name' => 'District B', 'bn_name' => 'জেলা বি']);
        $upazilaA = Upazila::create(['district_id' => $districtA->id, 'name' => 'Upazila A', 'bn_name' => 'উপজেলা এ']);
        $upazilaB = Upazila::create(['district_id' => $districtB->id, 'name' => 'Upazila B', 'bn_name' => 'উপজেলা বি']);

        $this->schoolA = School::create(['division_id' => $division->id, 'district_id' => $districtA->id, 'upazila_id' => $upazilaA->id, 'name' => 'School A']);
        $schoolB = School::create(['division_id' => $division->id, 'district_id' => $districtB->id, 'upazila_id' => $upazilaB->id, 'name' => 'School B']);

        $this->subject = Subject::create(['name' => 'Mathematics']);

        $classA = SchoolClass::create(['name' => 'Class 6']);
        $classB = SchoolClass::create(['name' => 'Class 6 B']);

        $this->versionA = ClassVersion::create(['class_id' => $classA->id, 'school_id' => $this->schoolA->id, 'district_id' => $this->schoolA->district_id, 'version_id' => Version::where('name', 'Bangla')->value('id')]);
        $versionB = ClassVersion::create(['class_id' => $classB->id, 'school_id' => $schoolB->id, 'district_id' => $schoolB->district_id, 'version_id' => Version::where('name', 'Bangla')->value('id')]);

        $this->academicYearA = AcademicYear::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
        $academicYearB = AcademicYear::create(['name' => '2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31']);

        $this->examA = Exam::create([
            'class_version_id' => $this->versionA->id,
            'subject_id' => $this->subject->id,
            'academic_year_id' => $this->academicYearA->id,
            'school_id' => $this->versionA->school_id,
            'district_id' => $this->versionA->district_id,
            'name' => 'Midterm',
            'selection_mode' => 'manual',
        ]);

        Exam::create([
            'class_version_id' => $versionB->id,
            'subject_id' => $this->subject->id,
            'academic_year_id' => $academicYearB->id,
            'school_id' => $versionB->school_id,
            'district_id' => $versionB->district_id,
            'name' => 'Midterm',
            'selection_mode' => 'manual',
        ]);
    }

    public function test_school_scoped_actor_sees_only_their_own_school_exams(): void
    {
        $role = Role::create(['name' => 'school_admin_exams', 'label' => 'School Admin']);
        $actor = User::factory()->create(['role_id' => $role->id, 'school_id' => $this->schoolA->id, 'district_id' => $this->schoolA->district_id]);

        Auth::login($actor);

        $visible = Exam::all();

        $this->assertCount(1, $visible);
        $this->assertSame($this->examA->id, $visible->first()->id);
    }

    public function test_unscoped_actor_sees_both_schools_exams(): void
    {
        $role = Role::create(['name' => 'national_admin_exams', 'label' => 'National Admin']);
        $actor = User::factory()->create(['role_id' => $role->id, 'school_id' => null, 'district_id' => null]);

        Auth::login($actor);

        $this->assertCount(2, Exam::all());
    }

    /**
     * A practice exam's school_id/district_id are arbitrary cosmetic
     * metadata (see PracticeExamController::resolveOwnerContext()) — books/
     * chapters carry no school at all, so a guest or profile-less actor's
     * practice exam gets attributed to whichever school's ClassVersion
     * happened to match first. Hard tenant-filtering on that value would
     * 404 any actor whose own school doesn't happen to match it, even
     * though a practice exam is meant to be reachable by everyone —
     * TenantScope must OR the usual school/district filter with
     * is_practice for Exam specifically, confirmed here from a DIFFERENT
     * school than the one the practice exam is attributed to.
     */
    public function test_school_scoped_actor_can_still_see_a_practice_exam_attributed_to_another_school(): void
    {
        $practiceExam = Exam::create([
            'class_version_id' => $this->versionA->id,
            'subject_id' => $this->subject->id,
            'academic_year_id' => $this->academicYearA->id,
            'school_id' => $this->versionA->school_id,
            'district_id' => $this->versionA->district_id,
            'name' => 'Practice: Chapter 1',
            'selection_mode' => 'per_attempt_random',
            'is_practice' => true,
        ]);

        $division = Division::create(['name' => 'Division C', 'bn_name' => 'বিভাগ সি']);
        $districtC = District::create(['division_id' => $division->id, 'name' => 'District C', 'bn_name' => 'জেলা সি']);
        $upazilaC = Upazila::create(['district_id' => $districtC->id, 'name' => 'Upazila C', 'bn_name' => 'উপজেলা সি']);
        $schoolC = School::create(['division_id' => $division->id, 'district_id' => $districtC->id, 'upazila_id' => $upazilaC->id, 'name' => 'School C']);

        $role = Role::create(['name' => 'school_admin_other', 'label' => 'School Admin']);
        $actor = User::factory()->create(['role_id' => $role->id, 'school_id' => $schoolC->id, 'district_id' => $schoolC->district_id]);

        Auth::login($actor);

        $this->assertNotNull(Exam::find($practiceExam->id));
        $this->assertNull(Exam::find($this->examA->id));
    }

    public function test_status_defaults_to_draft(): void
    {
        $this->assertSame('draft', $this->examA->status);
    }

    public function test_denormalized_tenant_columns_match_the_parent_class_version(): void
    {
        $this->assertSame($this->versionA->school_id, $this->examA->school_id);
        $this->assertSame($this->versionA->district_id, $this->examA->district_id);
    }

    public function test_total_marks_sums_attached_questions_for_manual_mode(): void
    {
        $book = Book::create(['class_id' => $this->versionA->class_id, 'version_id' => $this->versionA->version_id, 'subject_id' => $this->subject->id, 'school_id' => $this->versionA->school_id, 'district_id' => $this->versionA->district_id, 'name' => 'Mathematics Book']);
        $chapter = Chapter::create(['book_id' => $book->id, 'name' => 'Chapter 1']);

        $q1 = Question::create(['chapter_id' => $chapter->id, 'question_type' => 'mcq_single', 'question_text' => 'Q1', 'marks' => 2]);
        $q2 = Question::create(['chapter_id' => $chapter->id, 'question_type' => 'mcq_single', 'question_text' => 'Q2', 'marks' => 3]);

        $this->examA->questions()->attach([$q1->id => ['order_index' => 0], $q2->id => ['order_index' => 1]]);

        $this->assertSame(5, $this->examA->load('questions')->total_marks);
    }

    public function test_total_marks_multiplies_count_by_marks_per_question_for_per_attempt_random_mode(): void
    {
        $exam = Exam::create([
            'class_version_id' => $this->versionA->id,
            'subject_id' => $this->subject->id,
            'academic_year_id' => $this->academicYearA->id,
            'school_id' => $this->versionA->school_id,
            'district_id' => $this->versionA->district_id,
            'name' => 'Final',
            'selection_mode' => 'per_attempt_random',
            'random_question_count' => 5,
            'marks_per_question' => 2,
        ]);

        $this->assertSame(10, $exam->total_marks);
    }
}
