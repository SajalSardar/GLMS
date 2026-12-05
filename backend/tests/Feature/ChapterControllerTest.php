<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Book;
use App\Models\Chapter;
use App\Models\ClassVersion;
use App\Models\District;
use App\Models\Division;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Upazila;
use App\Models\Version;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class ChapterControllerTest extends TestCase
{
    use CreatesAuthorizedActors;
    use RefreshDatabase;

    private Book $bookA;

    private Book $bookB;

    private School $schoolA;

    private School $schoolB;

    private ClassVersion $versionA;

    private ClassVersion $versionB;

    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $division = Division::create(['name' => 'Division', 'bn_name' => 'বিভাগ']);
        $districtA = District::create(['division_id' => $division->id, 'name' => 'District A', 'bn_name' => 'জেলা এ']);
        $districtB = District::create(['division_id' => $division->id, 'name' => 'District B', 'bn_name' => 'জেলা বি']);
        $upazilaA = Upazila::create(['district_id' => $districtA->id, 'name' => 'Upazila A', 'bn_name' => 'উপজেলা এ']);
        $upazilaB = Upazila::create(['district_id' => $districtB->id, 'name' => 'Upazila B', 'bn_name' => 'উপজেলা বি']);

        $this->schoolA = School::create(['division_id' => $division->id, 'district_id' => $districtA->id, 'upazila_id' => $upazilaA->id, 'name' => 'School A']);
        $this->schoolB = School::create(['division_id' => $division->id, 'district_id' => $districtB->id, 'upazila_id' => $upazilaB->id, 'name' => 'School B']);

        $this->subject = Subject::create(['name' => 'Mathematics']);

        $classA = SchoolClass::create(['name' => 'Class 6']);
        $classB = SchoolClass::create(['name' => 'Class 6 B']);

        // Still two distinct, real ClassVersion rows (Shifts/Sections/etc.
        // still need that per-school concept) — just no longer what a
        // chapter's book is reached through. Kept only as a convenient
        // source of a real class_id/version_id pair for two different
        // classes.
        $this->versionA = ClassVersion::create(['class_id' => $classA->id, 'school_id' => $this->schoolA->id, 'district_id' => $this->schoolA->district_id, 'version_id' => Version::where('name', 'Bangla')->value('id')]);
        $this->versionB = ClassVersion::create(['class_id' => $classB->id, 'school_id' => $this->schoolB->id, 'district_id' => $this->schoolB->district_id, 'version_id' => Version::where('name', 'Bangla')->value('id')]);

        $this->bookA = Book::create(['class_id' => $this->versionA->class_id, 'version_id' => $this->versionA->version_id, 'subject_id' => $this->subject->id, 'name' => 'Mathematics Book']);
        $this->bookB = Book::create(['class_id' => $this->versionB->class_id, 'version_id' => $this->versionB->version_id, 'subject_id' => $this->subject->id, 'name' => 'Mathematics Book']);
    }

    public function test_store_and_update_are_authorized(): void
    {
        $chapter = Chapter::create(['book_id' => $this->bookA->id, 'name' => 'Existing Chapter']);
        $payload = ['book_id' => $this->bookA->id, 'name' => 'New Chapter'];

        $denied = $this->actorWithNoPermissions($this->schoolA->id, $this->schoolA->district_id);
        $this->actingAs($denied, 'sanctum')->postJson('/api/v1/chapters', $payload)->assertForbidden();
        $this->actingAs($denied, 'sanctum')->patchJson("/api/v1/chapters/{$chapter->id}", [])->assertForbidden();

        $allowed = $this->actorWithPermissions(['chapters.create', 'chapters.update'], $this->schoolA->id, $this->schoolA->district_id);
        $this->actingAs($allowed, 'sanctum')->postJson('/api/v1/chapters', $payload)
            ->assertCreated()
            ->assertJsonPath('data.created_by_type', get_class($allowed))
            ->assertJsonPath('data.created_by_id', $allowed->id);
        $this->actingAs($allowed, 'sanctum')->patchJson("/api/v1/chapters/{$chapter->id}", [])
            ->assertOk()
            ->assertJsonPath('data.updated_by_type', get_class($allowed))
            ->assertJsonPath('data.updated_by_id', $allowed->id);
    }

    public function test_index_filters_by_book_id(): void
    {
        Chapter::create(['book_id' => $this->bookA->id, 'name' => 'Chapter 1']);
        Chapter::create(['book_id' => $this->bookB->id, 'name' => 'Chapter 1']);

        $actor = $this->actorWithPermissions(['chapters.view'], null, null);

        $response = $this->actingAs($actor, 'sanctum')->getJson("/api/v1/chapters?book_id={$this->bookA->id}");

        $response->assertOk()->assertJsonCount(1, 'data');
    }

    /**
     * class_id filters by the class the chapter's book belongs to (via
     * that relation), not a column Chapter has directly.
     */
    public function test_index_filters_by_class_id(): void
    {
        Chapter::create(['book_id' => $this->bookA->id, 'name' => 'Chapter A']);
        Chapter::create(['book_id' => $this->bookB->id, 'name' => 'Chapter B']);

        $actor = $this->actorWithPermissions(['chapters.view'], $this->schoolA->id, $this->schoolA->district_id);

        $response = $this->actingAs($actor, 'sanctum')
            ->getJson("/api/v1/chapters?class_id={$this->versionA->class_id}")
            ->assertOk();

        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.name', 'Chapter A');
    }

    /**
     * version_id filters by the national versions catalog (Bangla/
     * English), not by a specific class_versions row — a chapter whose
     * book links to the same global version as another chapter (even
     * across different classes) matches too.
     */
    public function test_index_filters_by_the_national_version_id(): void
    {
        $englishVersion = ClassVersion::create(['class_id' => $this->versionB->class_id, 'school_id' => $this->schoolB->id, 'district_id' => $this->schoolB->district_id, 'version_id' => Version::where('name', 'English')->value('id')]);
        $englishBook = Book::create(['class_id' => $englishVersion->class_id, 'version_id' => $englishVersion->version_id, 'subject_id' => $this->subject->id, 'name' => 'English Book']);

        Chapter::create(['book_id' => $this->bookA->id, 'name' => 'Bangla Chapter (Class A)']);
        Chapter::create(['book_id' => $this->bookB->id, 'name' => 'Bangla Chapter (Class B)']);
        Chapter::create(['book_id' => $englishBook->id, 'name' => 'English Chapter']);

        $actor = $this->actorWithPermissions(['chapters.view'], $this->schoolA->id, $this->schoolA->district_id);
        $banglaId = Version::where('name', 'Bangla')->value('id');

        $response = $this->actingAs($actor, 'sanctum')
            ->getJson("/api/v1/chapters?version_id={$banglaId}")
            ->assertOk();

        $response->assertJsonCount(2, 'data');
        $this->assertSame(
            ['Bangla Chapter (Class A)', 'Bangla Chapter (Class B)'],
            collect($response->json('data'))->pluck('name')->sort()->values()->all(),
        );
    }

    /**
     * Chapters are national content (reached through book, itself
     * national — see the migration that moved books off
     * class_version_id) — a school-scoped actor sees every chapter
     * regardless of which book it belongs to, same as a national_admin
     * would. There is no "own school's chapters" subset left to
     * restrict to.
     */
    public function test_a_school_scoped_actor_sees_every_chapter_regardless_of_book(): void
    {
        $chapterA = Chapter::create(['book_id' => $this->bookA->id, 'name' => 'Chapter A']);
        Chapter::create(['book_id' => $this->bookB->id, 'name' => 'Chapter B']);

        $actor = $this->actorWithPermissions(['chapters.view'], $this->schoolA->id, $this->schoolA->district_id);

        $response = $this->actingAs($actor, 'sanctum')->getJson('/api/v1/chapters')->assertOk();

        $response->assertJsonCount(2, 'data');
        $this->assertContains($chapterA->id, collect($response->json('data'))->pluck('id')->all());
    }

    /**
     * subject_id filters by the chapter's book's subject.
     */
    public function test_index_filters_by_subject_id(): void
    {
        $scienceSubject = Subject::create(['name' => 'Science']);
        $scienceBook = Book::create(['class_id' => $this->versionA->class_id, 'version_id' => $this->versionA->version_id, 'subject_id' => $scienceSubject->id, 'name' => 'Science Book']);

        Chapter::create(['book_id' => $this->bookA->id, 'name' => 'Math Chapter']);
        Chapter::create(['book_id' => $scienceBook->id, 'name' => 'Science Chapter']);

        $actor = $this->actorWithPermissions(['chapters.view'], $this->schoolA->id, $this->schoolA->district_id);

        $response = $this->actingAs($actor, 'sanctum')
            ->getJson("/api/v1/chapters?subject_id={$this->subject->id}")
            ->assertOk();

        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.name', 'Math Chapter');
    }

    /**
     * academic_year_id filters by the chapter's book's academic year.
     */
    public function test_index_filters_by_academic_year_id(): void
    {
        $academicYear = AcademicYear::create([
            'name' => '2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_current' => true,
        ]);
        $bookWithYear = Book::create(['class_id' => $this->versionA->class_id, 'version_id' => $this->versionA->version_id, 'subject_id' => $this->subject->id, 'academic_year_id' => $academicYear->id, 'name' => 'Book With Year']);

        Chapter::create(['book_id' => $this->bookA->id, 'name' => 'No Year Chapter']);
        Chapter::create(['book_id' => $bookWithYear->id, 'name' => 'Year Chapter']);

        $actor = $this->actorWithPermissions(['chapters.view'], $this->schoolA->id, $this->schoolA->district_id);

        $response = $this->actingAs($actor, 'sanctum')
            ->getJson("/api/v1/chapters?academic_year_id={$academicYear->id}")
            ->assertOk();

        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.name', 'Year Chapter');
    }

    /**
     * Any actor holding chapters.update may update any chapter — chapters
     * carry no school at all (reached through book, itself national; see
     * the migration that moved books off class_version_id), so there's no
     * "belongs to a different school" to guard against here anymore.
     */
    public function test_any_actor_with_the_update_permission_can_update_any_chapter(): void
    {
        $chapter = Chapter::create(['book_id' => $this->bookB->id, 'name' => 'School B Chapter']);

        $actor = $this->actorWithPermissions(['chapters.update'], $this->schoolA->id, $this->schoolA->district_id);

        $this->actingAs($actor, 'sanctum')
            ->patchJson("/api/v1/chapters/{$chapter->id}", ['name' => 'Renamed'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed');
    }

    public function test_update_silently_ignores_an_attempt_to_change_book_id(): void
    {
        $chapter = Chapter::create(['book_id' => $this->bookA->id, 'name' => 'Chapter 1']);

        $allowed = $this->actorWithPermissions(['chapters.update'], $this->schoolA->id, $this->schoolA->district_id);

        $this->actingAs($allowed, 'sanctum')
            ->patchJson("/api/v1/chapters/{$chapter->id}", ['book_id' => $this->bookB->id, 'name' => 'Renamed'])
            ->assertOk()
            ->assertJsonPath('data.book_id', $this->bookA->id);

        $this->assertSame($this->bookA->id, $chapter->refresh()->book_id);
    }

    public function test_store_restores_a_soft_deleted_chapter_with_the_same_identity(): void
    {
        $chapter = Chapter::create(['book_id' => $this->bookA->id, 'name' => 'Chapter 1']);
        $chapter->delete();

        $allowed = $this->actorWithPermissions(['chapters.create'], $this->schoolA->id, $this->schoolA->district_id);

        $this->actingAs($allowed, 'sanctum')
            ->postJson('/api/v1/chapters', ['book_id' => $this->bookA->id, 'name' => 'Chapter 1'])
            ->assertCreated()
            ->assertJsonPath('data.id', $chapter->id);
    }
}
