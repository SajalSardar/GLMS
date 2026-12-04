<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\ClassVersion;
use App\Models\ContentAccessLog;
use App\Models\District;
use App\Models\Division;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\StudentUser;
use App\Models\Subject;
use App\Models\Upazila;
use App\Models\Version;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class BookPdfControllerTest extends TestCase
{
    use CreatesAuthorizedActors;
    use RefreshDatabase;

    private Book $book;

    private School $school;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $division = Division::create(['name' => 'Division', 'bn_name' => 'বিভাগ']);
        $district = District::create(['division_id' => $division->id, 'name' => 'District', 'bn_name' => 'জেলা']);
        $upazila = Upazila::create(['district_id' => $district->id, 'name' => 'Upazila', 'bn_name' => 'উপজেলা']);
        $this->school = School::create(['division_id' => $division->id, 'district_id' => $district->id, 'upazila_id' => $upazila->id, 'name' => 'School']);
        $class = SchoolClass::create(['school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'name' => 'Class 6']);
        $version = ClassVersion::create(['class_id' => $class->id, 'school_id' => $this->school->id, 'district_id' => $this->school->district_id, 'version_id' => Version::where('name', 'Bangla')->value('id')]);
        $subject = Subject::create(['name' => 'Mathematics']);

        $this->book = Book::create([
            'class_version_id' => $version->id,
            'subject_id' => $subject->id,
            'school_id' => $version->school_id,
            'district_id' => $version->district_id,
            'name' => 'Mathematics Book',
        ]);
    }

    public function test_upload_requires_books_update_permission(): void
    {
        $denied = $this->actorWithNoPermissions($this->school->id, $this->school->district_id);
        $file = UploadedFile::fake()->create('math.pdf', 100, 'application/pdf');

        $this->actingAs($denied, 'sanctum')
            ->post("/api/v1/books/{$this->book->id}/pdf", ['pdf' => $file])
            ->assertForbidden();
    }

    public function test_upload_stores_the_file_and_updates_metadata(): void
    {
        $allowed = $this->actorWithPermissions(['books.update'], $this->school->id, $this->school->district_id);
        $file = UploadedFile::fake()->create('math.pdf', 100, 'application/pdf');

        $response = $this->actingAs($allowed, 'sanctum')
            ->post("/api/v1/books/{$this->book->id}/pdf", ['pdf' => $file]);

        $response->assertOk()
            ->assertJsonPath('data.pdf_original_filename', 'math.pdf')
            ->assertJsonPath('data.pdf_status', 'active');

        $this->book->refresh();
        $this->assertTrue($this->book->hasAvailablePdf());
        Storage::disk('local')->assertExists($this->book->pdf_stored_path);
    }

    public function test_upload_rejects_a_non_pdf_file(): void
    {
        $allowed = $this->actorWithPermissions(['books.update'], $this->school->id, $this->school->district_id);
        $file = UploadedFile::fake()->create('math.docx', 100, 'application/msword');

        $this->actingAs($allowed, 'sanctum')
            ->post("/api/v1/books/{$this->book->id}/pdf", ['pdf' => $file])
            ->assertUnprocessable();
    }

    public function test_replacing_an_existing_pdf_deletes_the_old_file(): void
    {
        $allowed = $this->actorWithPermissions(['books.update'], $this->school->id, $this->school->district_id);
        $first = UploadedFile::fake()->create('v1.pdf', 100, 'application/pdf');
        $this->actingAs($allowed, 'sanctum')->post("/api/v1/books/{$this->book->id}/pdf", ['pdf' => $first]);
        $this->book->refresh();
        $oldPath = $this->book->pdf_stored_path;

        $second = UploadedFile::fake()->create('v2.pdf', 100, 'application/pdf');
        $this->actingAs($allowed, 'sanctum')->post("/api/v1/books/{$this->book->id}/pdf", ['pdf' => $second]);

        Storage::disk('local')->assertMissing($oldPath);
        $this->book->refresh();
        $this->assertSame('v2.pdf', $this->book->pdf_original_filename);
    }

    public function test_status_endpoint_archives_and_unarchives(): void
    {
        $allowed = $this->actorWithPermissions(['books.update'], $this->school->id, $this->school->district_id);
        $file = UploadedFile::fake()->create('math.pdf', 100, 'application/pdf');
        $this->actingAs($allowed, 'sanctum')->post("/api/v1/books/{$this->book->id}/pdf", ['pdf' => $file]);

        $this->actingAs($allowed, 'sanctum')
            ->patchJson("/api/v1/books/{$this->book->id}/pdf/status", ['status' => 'archived'])
            ->assertOk()
            ->assertJsonPath('data.pdf_status', 'archived');

        $this->book->refresh();
        $this->assertFalse($this->book->hasAvailablePdf());
    }

    public function test_delete_removes_the_file_and_clears_metadata(): void
    {
        $allowed = $this->actorWithPermissions(['books.update', 'books.delete'], $this->school->id, $this->school->district_id);
        $file = UploadedFile::fake()->create('math.pdf', 100, 'application/pdf');
        $this->actingAs($allowed, 'sanctum')->post("/api/v1/books/{$this->book->id}/pdf", ['pdf' => $file]);
        $this->book->refresh();
        $path = $this->book->pdf_stored_path;

        $this->actingAs($allowed, 'sanctum')
            ->deleteJson("/api/v1/books/{$this->book->id}/pdf")
            ->assertNoContent();

        Storage::disk('local')->assertMissing($path);
        $this->book->refresh();
        $this->assertNull($this->book->pdf_stored_path);
        $this->assertFalse($this->book->hasAvailablePdf());
    }

    public function test_download_link_requires_an_available_pdf(): void
    {
        $allowed = $this->actorWithPermissions(['books.view'], $this->school->id, $this->school->district_id);

        $this->actingAs($allowed, 'sanctum')
            ->postJson("/api/v1/books/{$this->book->id}/pdf/download-link")
            ->assertUnprocessable();
    }

    public function test_download_link_returns_a_working_signed_url_that_logs_access(): void
    {
        $allowed = $this->actorWithPermissions(['books.update', 'books.view'], $this->school->id, $this->school->district_id);
        $file = UploadedFile::fake()->create('math.pdf', 100, 'application/pdf');
        $this->actingAs($allowed, 'sanctum')->post("/api/v1/books/{$this->book->id}/pdf", ['pdf' => $file]);

        $response = $this->actingAs($allowed, 'sanctum')
            ->postJson("/api/v1/books/{$this->book->id}/pdf/download-link")
            ->assertOk();

        $url = $response->json('download_url');
        $this->assertNotNull($url);

        $this->get($url)->assertOk();

        $log = ContentAccessLog::where('book_id', $this->book->id)->where('action', 'downloaded')->first();
        $this->assertNotNull($log);
        $this->assertSame(1, ContentAccessLog::where('book_id', $this->book->id)->where('action', 'downloaded')->count());
        $this->assertSame($allowed->id, $log->user_id);
    }

    /**
     * 2026-12-04 product decision: book PDFs are public content, same as
     * the book catalog itself (index/show have never required a login).
     * This replaces an earlier pair of tests that asserted the opposite —
     * at the time, an anonymous caller minting a working signed URL was
     * judged a bug, since the signature this endpoint mints is itself the
     * download credential the streaming routes accept. That judgment was
     * revisited: books are meant to be freely downloadable by anyone, so
     * the endpoint moved back out of the auth:sanctum group to match
     * index/show, same as this test file's own earlier history shows it
     * once did.
     */
    public function test_download_link_returns_a_working_signed_url_for_an_unauthenticated_guest(): void
    {
        $allowed = $this->actorWithPermissions(['books.update'], $this->school->id, $this->school->district_id);
        $file = UploadedFile::fake()->create('math.pdf', 100, 'application/pdf');
        $this->actingAs($allowed, 'sanctum')->post("/api/v1/books/{$this->book->id}/pdf", ['pdf' => $file]);

        // actingAs() caches the user on the 'sanctum' guard instance for
        // the rest of this test, so without forgetting it here the
        // "unauthenticated" request below would still resolve $allowed
        // regardless of headers sent.
        $this->app['auth']->forgetGuards();

        $response = $this->postJson("/api/v1/books/{$this->book->id}/pdf/download-link")
            ->assertOk();

        $url = $response->json('download_url');
        $this->assertNotNull($url);

        $this->get($url)->assertOk();

        $log = ContentAccessLog::where('book_id', $this->book->id)->where('action', 'downloaded')->first();
        $this->assertNotNull($log);
        $this->assertNull($log->user_id);
        $this->assertNull($log->user_type);
    }

    /**
     * The guest-access decision above covers download_url end to end; this
     * confirms preview_url gets the same treatment rather than assuming
     * the two links behave identically just because one controller method
     * mints both.
     */
    public function test_preview_link_returns_a_working_signed_url_for_an_unauthenticated_guest(): void
    {
        $allowed = $this->actorWithPermissions(['books.update'], $this->school->id, $this->school->district_id);
        $file = UploadedFile::fake()->create('math.pdf', 100, 'application/pdf');
        $this->actingAs($allowed, 'sanctum')->post("/api/v1/books/{$this->book->id}/pdf", ['pdf' => $file]);

        $this->app['auth']->forgetGuards();

        $response = $this->postJson("/api/v1/books/{$this->book->id}/pdf/download-link")
            ->assertOk();

        $previewUrl = $response->json('preview_url');
        $this->assertNotNull($previewUrl);

        $this->get($previewUrl)->assertOk();

        $log = ContentAccessLog::where('book_id', $this->book->id)->where('action', 'previewed')->first();
        $this->assertNotNull($log);
        $this->assertNull($log->user_id);
        $this->assertNull($log->user_type);
    }

    /**
     * Guest or not, a book with no PDF attached still 422s rather than
     * minting a link to nothing.
     */
    public function test_download_link_requires_an_available_pdf_for_a_guest_too(): void
    {
        $this->postJson("/api/v1/books/{$this->book->id}/pdf/download-link")
            ->assertUnprocessable();
    }

    /**
     * books.view gated this endpoint while it lived under auth:sanctum;
     * now that it's public like index/show, there is no permission check
     * left to fail — any actor, permissioned or not, succeeds exactly
     * like a guest does.
     */
    public function test_download_link_no_longer_requires_books_view_permission(): void
    {
        $uploader = $this->actorWithPermissions(['books.update'], $this->school->id, $this->school->district_id);
        $file = UploadedFile::fake()->create('math.pdf', 100, 'application/pdf');
        $this->actingAs($uploader, 'sanctum')->post("/api/v1/books/{$this->book->id}/pdf", ['pdf' => $file]);

        $noPermissions = $this->actorWithNoPermissions($this->school->id, $this->school->district_id);

        $this->actingAs($noPermissions, 'sanctum')
            ->postJson("/api/v1/books/{$this->book->id}/pdf/download-link")
            ->assertOk();
    }

    /**
     * Non-regression test for the real-world caller shape: a student
     * holding `books.view` (every seeded role holds it) still gets a
     * working link, and does so via a genuine `Authorization: Bearer`
     * header rather than actingAs(). This is the shape that matters:
     * actingAs() calls Auth::shouldUse('sanctum') itself, so a route
     * missing `auth:sanctum` would still look authorized under it — in a
     * real request the default guard is the session-based `web` one until
     * the auth middleware switches it, and $this->authorize() resolves
     * its actor from the default guard, so it would see a guest.
     *
     * The PDF is attached to the model directly rather than through the
     * upload endpoint simply to keep this test to a single request. It no
     * longer has to be: an earlier actingAs() call used to leave `sanctum`
     * as the default guard (forgetGuards() drops resolved guard instances
     * but not AuthManager's default), and TenantScope's Auth::user() would
     * then re-enter the half-resolved Sanctum guard while it loads the
     * token's StudentUser tokenable — infinite recursion. That was a real
     * bug, not a test artifact, and TenantScope now carries a re-entrancy
     * guard for it; see the regression test below.
     */
    public function test_download_link_succeeds_for_a_student_authenticated_with_a_real_bearer_token(): void
    {
        Storage::disk('local')->put('books/pdf/math.pdf', 'fake-pdf-bytes');
        $this->book->update([
            'pdf_original_filename' => 'math.pdf',
            'pdf_stored_path' => 'books/pdf/math.pdf',
            'pdf_disk' => 'local',
            'pdf_mime_type' => 'application/pdf',
            'pdf_size_bytes' => 14,
            'pdf_status' => 'active',
        ]);

        $student = $this->studentActorWithPermissions(['books.view'], $this->school->id, $this->school->district_id);
        $token = $student->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/v1/books/{$this->book->id}/pdf/download-link")
            ->assertOk();

        $url = $response->json('download_url');
        $this->assertNotNull($url);

        $this->get($url)->assertOk();

        $log = ContentAccessLog::where('book_id', $this->book->id)->where('action', 'downloaded')->first();
        $this->assertNotNull($log);
        $this->assertSame($student->id, $log->user_id);
        $this->assertSame(StudentUser::class, $log->user_type);
    }

    /**
     * Regression test for an infinite recursion in TenantScope.
     *
     * The trigger is a bearer token being resolved while `sanctum` is
     * ALREADY the default guard — i.e. the second or later resolution in a
     * process, not the first. Sanctum then loads the token's `tokenable`
     * row (a TenantScoped StudentUser query), TenantScope::apply() calls
     * Auth::user() to decide how to scope it, and that re-enters the very
     * same half-resolved Sanctum guard, which loads `tokenable` again —
     * unbounded recursion that exhausted PHP's memory limit.
     *
     * forgetGuards() between the two requests is what makes the second
     * resolution real: it drops the resolved guard instance (so the cached
     * user is gone and the token must be parsed again) while leaving
     * AuthManager's default pointing at `sanctum` from the first request's
     * auth middleware.
     */
    public function test_a_bearer_token_resolves_without_recursion_when_sanctum_is_already_the_default_guard(): void
    {
        Storage::disk('local')->put('books/pdf/math.pdf', 'fake-pdf-bytes');
        $this->book->update([
            'pdf_original_filename' => 'math.pdf',
            'pdf_stored_path' => 'books/pdf/math.pdf',
            'pdf_disk' => 'local',
            'pdf_mime_type' => 'application/pdf',
            'pdf_size_bytes' => 14,
            'pdf_status' => 'active',
        ]);

        $student = $this->studentActorWithPermissions(['books.view'], $this->school->id, $this->school->district_id);
        $token = $student->createToken('test')->plainTextToken;

        // First resolution: the auth middleware makes `sanctum` the default guard.
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/v1/books/{$this->book->id}/pdf/download-link")
            ->assertOk();

        $this->app['auth']->forgetGuards();

        // Second resolution, now with `sanctum` already the default guard:
        // this is the call that used to recurse until memory was exhausted.
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/v1/books/{$this->book->id}/pdf/download-link")
            ->assertOk();

        $this->assertSame($student->id, Auth::guard('sanctum')->id());
    }

    /**
     * The re-entrancy guard must not leave tenant scoping switched off:
     * once the actor IS resolved, a TenantScoped query made on their
     * behalf is still restricted to their own school. School is itself
     * TenantScoped, so a school-scoped student may see only their own
     * school row out of the two that exist.
     */
    public function test_tenant_scoping_still_applies_after_a_real_bearer_token_resolution(): void
    {
        School::create([
            'division_id' => $this->school->division_id,
            'district_id' => $this->school->district_id,
            'upazila_id' => $this->school->upazila_id,
            'name' => 'Other School',
        ]);

        $student = $this->studentActorWithPermissions(['books.view'], $this->school->id, $this->school->district_id);
        $token = $student->createToken('test')->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/v1/books/{$this->book->id}/pdf/download-link")
            ->assertUnprocessable();

        $this->app['auth']->forgetGuards();

        // Resolve the token again with `sanctum` already the default guard
        // — the path that used to recurse — then assert the scope is back
        // on and correctly restricted for the now-resolved actor.
        $this->assertSame($student->id, Auth::guard('sanctum')->id());

        $visibleSchools = School::all();

        $this->assertCount(1, $visibleSchools);
        $this->assertSame($this->school->id, $visibleSchools->first()->id);
    }

    /**
     * pdfDownloadLink() carries the same cross-school abort_if guard
     * show() uses (BookController.php) — this is the exact mechanism a
     * background security review flagged as bypassable by an unauthenticated
     * guest. That bypass is accepted (books are public per the 2026-12-04
     * decision), but the guard must still hold for an *authenticated*
     * school-scoped actor, same as show()'s own regression test
     * (BookControllerTest::test_show_404s_a_school_scoped_actor_for_another_schools_book)
     * asserts for that method.
     */
    public function test_download_link_404s_a_school_scoped_actor_for_another_schools_book(): void
    {
        $otherSchool = School::create([
            'division_id' => $this->school->division_id,
            'district_id' => $this->school->district_id,
            'upazila_id' => $this->school->upazila_id,
            'name' => 'Other School',
        ]);
        // SchoolClass names are national, not school-scoped (unlike
        // ClassVersion) — "Class 6" already exists from setUp(), so the
        // other school's version reuses that same row rather than
        // creating a second "Class 6".
        $otherVersion = ClassVersion::create([
            'class_id' => SchoolClass::where('name', 'Class 6')->value('id'),
            'school_id' => $otherSchool->id,
            'district_id' => $otherSchool->district_id,
            'version_id' => Version::where('name', 'Bangla')->value('id'),
        ]);
        $otherBook = Book::create([
            'class_version_id' => $otherVersion->id,
            'subject_id' => Subject::first()->id,
            'school_id' => $otherVersion->school_id,
            'district_id' => $otherVersion->district_id,
            'name' => 'Other School Book',
        ]);
        Storage::disk('local')->put('books/pdf/other.pdf', 'fake-pdf-bytes');
        $otherBook->update([
            'pdf_original_filename' => 'other.pdf',
            'pdf_stored_path' => 'books/pdf/other.pdf',
            'pdf_disk' => 'local',
            'pdf_mime_type' => 'application/pdf',
            'pdf_size_bytes' => 14,
            'pdf_status' => 'active',
        ]);

        $actor = $this->actorWithPermissions(['books.view'], $this->school->id, $this->school->district_id);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/v1/books/{$otherBook->id}/pdf/download-link")
            ->assertNotFound();
    }

    public function test_preview_link_returns_a_working_signed_url_that_logs_access(): void
    {
        $allowed = $this->actorWithPermissions(['books.update', 'books.view'], $this->school->id, $this->school->district_id);
        $file = UploadedFile::fake()->create('math.pdf', 100, 'application/pdf');
        $this->actingAs($allowed, 'sanctum')->post("/api/v1/books/{$this->book->id}/pdf", ['pdf' => $file]);

        $response = $this->actingAs($allowed, 'sanctum')
            ->postJson("/api/v1/books/{$this->book->id}/pdf/download-link")
            ->assertOk();

        $previewUrl = $response->json('preview_url');
        $this->assertNotNull($previewUrl);

        $this->get($previewUrl)->assertOk();

        $log = ContentAccessLog::where('book_id', $this->book->id)->where('action', 'previewed')->first();
        $this->assertNotNull($log);
        $this->assertSame(1, ContentAccessLog::where('book_id', $this->book->id)->where('action', 'previewed')->count());
        $this->assertSame($allowed->id, $log->user_id);
    }

    public function test_download_rejects_an_invalid_signature(): void
    {
        $this->get("/api/v1/books/{$this->book->id}/pdf/download?signature=invalid&expires=9999999999")
            ->assertForbidden();
    }

    public function test_delete_requires_books_delete_permission(): void
    {
        $allowed = $this->actorWithPermissions(['books.update'], $this->school->id, $this->school->district_id);
        $file = UploadedFile::fake()->create('math.pdf', 100, 'application/pdf');
        $this->actingAs($allowed, 'sanctum')->post("/api/v1/books/{$this->book->id}/pdf", ['pdf' => $file]);

        $this->actingAs($allowed, 'sanctum')
            ->deleteJson("/api/v1/books/{$this->book->id}/pdf")
            ->assertForbidden();
    }
}
