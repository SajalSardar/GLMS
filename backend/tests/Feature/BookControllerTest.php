<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Book;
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

class BookControllerTest extends TestCase
{
    use CreatesAuthorizedActors;
    use RefreshDatabase;

    private ClassVersion $versionA;

    private ClassVersion $versionB;

    private Subject $subject;

    private AcademicYear $academicYear;

    private School $schoolA;

    private School $schoolB;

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

        $this->academicYear = AcademicYear::create([
            'name' => '2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_current' => true,
        ]);

        $classA = SchoolClass::create(['name' => 'Class 6']);
        $classB = SchoolClass::create(['name' => 'Class 6 B']);

        // Still two distinct, real ClassVersion rows (Shifts/Sections/etc.
        // still need that per-school concept) — just no longer what a
        // book is reached through. Kept only as a convenient source of a
        // real class_id/version_id pair for each of two different classes.
        $this->versionA = ClassVersion::create(['class_id' => $classA->id, 'school_id' => $this->schoolA->id, 'district_id' => $this->schoolA->district_id, 'version_id' => Version::where('name', 'Bangla')->value('id')]);
        $this->versionB = ClassVersion::create(['class_id' => $classB->id, 'school_id' => $this->schoolB->id, 'district_id' => $this->schoolB->district_id, 'version_id' => Version::where('name', 'Bangla')->value('id')]);
    }

    /**
     * @return array<string, mixed>
     */
    private function bookPayload(array $overrides = []): array
    {
        return array_merge([
            'class_id' => $this->versionA->class_id,
            'version_id' => $this->versionA->version_id,
            'subject_id' => $this->subject->id,
            'academic_year_id' => $this->academicYear->id,
            'name' => 'New Book',
        ], $overrides);
    }

    public function test_store_and_update_are_authorized(): void
    {
        $book = Book::create([
            'class_id' => $this->versionA->class_id,
            'version_id' => $this->versionA->version_id,
            'subject_id' => $this->subject->id,
            'name' => 'Existing Book',
        ]);
        $payload = $this->bookPayload();

        $denied = $this->actorWithNoPermissions($this->schoolA->id, $this->schoolA->district_id);
        $this->actingAs($denied, 'sanctum')->postJson('/api/v1/books', $payload)->assertForbidden();
        $this->actingAs($denied, 'sanctum')->patchJson("/api/v1/books/{$book->id}", [])->assertForbidden();

        $allowed = $this->actorWithPermissions(['books.create', 'books.update'], $this->schoolA->id, $this->schoolA->district_id);
        $this->actingAs($allowed, 'sanctum')->postJson('/api/v1/books', $payload)
            ->assertCreated()
            ->assertJsonPath('data.created_by_type', get_class($allowed))
            ->assertJsonPath('data.created_by_id', $allowed->id);
        $this->actingAs($allowed, 'sanctum')->patchJson("/api/v1/books/{$book->id}", [])
            ->assertOk()
            ->assertJsonPath('data.updated_by_type', get_class($allowed))
            ->assertJsonPath('data.updated_by_id', $allowed->id);
    }

    public function test_multiple_books_allowed_per_class_version_and_subject(): void
    {
        $allowed = $this->actorWithPermissions(['books.create'], $this->schoolA->id, $this->schoolA->district_id);

        $this->actingAs($allowed, 'sanctum')
            ->postJson('/api/v1/books', $this->bookPayload(['name' => 'Mathematics']))
            ->assertCreated();

        $this->actingAs($allowed, 'sanctum')
            ->postJson('/api/v1/books', $this->bookPayload(['name' => 'Mathematics Practice Book']))
            ->assertCreated();

        $this->assertSame(
            2,
            Book::where('class_id', $this->versionA->class_id)->where('version_id', $this->versionA->version_id)->where('subject_id', $this->subject->id)->count(),
        );
    }

    /**
     * Any actor holding books.update may update any book — books carry no
     * school at all (see the migration that moved them off
     * class_version_id), so there's no "belongs to a different school" to
     * guard against here anymore.
     */
    public function test_any_actor_with_the_update_permission_can_update_any_book(): void
    {
        $book = Book::create([
            'class_id' => $this->versionB->class_id,
            'version_id' => $this->versionB->version_id,
            'subject_id' => $this->subject->id,
            'name' => 'Book B',
        ]);

        $actor = $this->actorWithPermissions(['books.update'], $this->schoolA->id, $this->schoolA->district_id);

        $this->actingAs($actor, 'sanctum')
            ->patchJson("/api/v1/books/{$book->id}", ['name' => 'Renamed'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed');
    }

    public function test_store_restores_a_soft_deleted_book_with_the_same_identity(): void
    {
        $book = Book::create([
            'class_id' => $this->versionA->class_id,
            'version_id' => $this->versionA->version_id,
            'subject_id' => $this->subject->id,
            'name' => 'Mathematics',
        ]);
        $book->delete();

        $allowed = $this->actorWithPermissions(['books.create'], $this->schoolA->id, $this->schoolA->district_id);

        $this->actingAs($allowed, 'sanctum')
            ->postJson('/api/v1/books', $this->bookPayload(['name' => 'Mathematics']))
            ->assertCreated()
            ->assertJsonPath('data.id', $book->id);
    }

    /**
     * The management Books page can't show which class a book belongs to
     * (or filter by it) unless the response actually carries the class —
     * index()/show() must eager-load the class/version relations.
     */
    public function test_index_includes_the_books_class_name(): void
    {
        Book::create(['class_id' => $this->versionA->class_id, 'version_id' => $this->versionA->version_id, 'subject_id' => $this->subject->id, 'name' => 'Mathematics']);

        $allowed = $this->actorWithPermissions(['books.view'], $this->schoolA->id, $this->schoolA->district_id);

        $response = $this->actingAs($allowed, 'sanctum')->getJson('/api/v1/books')->assertOk();

        $response->assertJsonPath('data.0.class.name', 'Class 6');
    }

    public function test_index_filters_by_class_id(): void
    {
        Book::create(['class_id' => $this->versionA->class_id, 'version_id' => $this->versionA->version_id, 'subject_id' => $this->subject->id, 'name' => 'Class A Book']);
        Book::create(['class_id' => $this->versionB->class_id, 'version_id' => $this->versionB->version_id, 'subject_id' => $this->subject->id, 'name' => 'Class B Book']);

        $allowed = $this->actorWithPermissions(['books.view'], $this->schoolA->id, $this->schoolA->district_id);

        $response = $this->actingAs($allowed, 'sanctum')
            ->getJson("/api/v1/books?class_id={$this->versionA->class_id}")
            ->assertOk();

        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.name', 'Class A Book');
    }

    /**
     * version_id filters by the national versions catalog (Bangla/
     * English) directly — a plain column on books itself now, not reached
     * through any relation.
     */
    public function test_index_filters_by_the_national_version_id(): void
    {
        $englishVersionId = Version::where('name', 'English')->value('id');

        Book::create(['class_id' => $this->versionA->class_id, 'version_id' => $this->versionA->version_id, 'subject_id' => $this->subject->id, 'name' => 'Bangla Book (Class A)']);
        Book::create(['class_id' => $this->versionB->class_id, 'version_id' => $this->versionB->version_id, 'subject_id' => $this->subject->id, 'name' => 'Bangla Book (Class B)']);
        Book::create(['class_id' => $this->versionB->class_id, 'version_id' => $englishVersionId, 'subject_id' => $this->subject->id, 'name' => 'English Book']);

        $allowed = $this->actorWithPermissions(['books.view'], $this->schoolA->id, $this->schoolA->district_id);
        $banglaId = Version::where('name', 'Bangla')->value('id');

        $response = $this->actingAs($allowed, 'sanctum')
            ->getJson("/api/v1/books?version_id={$banglaId}")
            ->assertOk();

        $response->assertJsonCount(2, 'data');
        $this->assertSame(
            ['Bangla Book (Class A)', 'Bangla Book (Class B)'],
            collect($response->json('data'))->pluck('name')->sort()->values()->all(),
        );
    }

    /**
     * Books are national content — a school-scoped actor (teacher/
     * school_admin) sees every book regardless of which class/version it
     * was authored under, same as a national_admin would. There is no
     * "own school's books" subset left to restrict to.
     */
    public function test_a_school_scoped_actor_sees_every_book_regardless_of_class(): void
    {
        Book::create(['class_id' => $this->versionA->class_id, 'version_id' => $this->versionA->version_id, 'subject_id' => $this->subject->id, 'name' => 'Book A']);
        Book::create(['class_id' => $this->versionB->class_id, 'version_id' => $this->versionB->version_id, 'subject_id' => $this->subject->id, 'name' => 'Book B']);

        $actor = $this->actorWithPermissions(['books.view'], $this->schoolA->id, $this->schoolA->district_id);

        $response = $this->actingAs($actor, 'sanctum')
            ->getJson('/api/v1/books')
            ->assertOk();

        $response->assertJsonCount(2, 'data');
    }

    public function test_destroy_is_blocked_while_the_book_still_has_chapters(): void
    {
        $book = Book::create([
            'class_id' => $this->versionA->class_id,
            'version_id' => $this->versionA->version_id,
            'subject_id' => $this->subject->id,
            'name' => 'Mathematics',
        ]);
        $book->chapters()->create(['name' => 'Chapter 1']);

        $actor = $this->actorWithPermissions(['books.delete'], $this->schoolA->id, $this->schoolA->district_id);

        $this->actingAs($actor, 'sanctum')
            ->deleteJson("/api/v1/books/{$book->id}")
            ->assertUnprocessable();
    }
}
