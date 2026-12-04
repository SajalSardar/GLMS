<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreBookRequest;
use App\Http\Requests\Api\V1\UpdateBookPdfStatusRequest;
use App\Http\Requests\Api\V1\UpdateBookRequest;
use App\Http\Requests\Api\V1\UploadBookPdfRequest;
use App\Http\Resources\Api\V1\BookResource;
use App\Models\Book;
use App\Models\ClassVersion;
use App\Models\ContentAccessLog;
use App\Models\Subject;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * class_id/version_id are two different filters over the same
     * classVersion relation: class_id narrows to one national class
     * (across however many schools' class_versions rows offer it),
     * version_id narrows to one entry in the national Bangla/English
     * catalog (across however many classes/schools link to it) — neither
     * is a column on books itself, both reach through classVersion.
     * A school-scoped actor's list is narrowed to their own school's books.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        // This route sits outside the auth:sanctum group (it must also
        // serve anonymous and cross-school public-catalog callers), so the
        // user is resolved explicitly from the sanctum guard — same
        // pattern as ChapterVideoController::index()'s existing $actor
        // resolution, now also needed here so a school_admin's own list
        // is narrowed to their own school's books.
        $actor = $request->user('sanctum');

        $books = Book::query()
            ->with(['classVersion.schoolClass', 'subject', 'academicYear'])
            ->when($request->integer('class_version_id'), fn ($query, $id) => $query->where('class_version_id', $id))
            ->when($request->integer('class_id'), fn ($query, $id) => $query->whereHas('classVersion', fn ($q) => $q->where('class_id', $id)))
            ->when($request->integer('version_id'), fn ($query, $id) => $query->whereHas('classVersion', fn ($q) => $q->where('version_id', $id)))
            ->when($request->integer('subject_id'), fn ($query, $id) => $query->where('subject_id', $id))
            ->when($request->integer('academic_year_id'), fn ($query, $id) => $query->where('academic_year_id', $id))
            ->when($actor?->school_id, fn ($query, $schoolId) => $query->whereHas('classVersion', fn ($q) => $q->where('school_id', $schoolId)))
            ->orderBy('class_version_id')
            ->orderBy('subject_id')
            ->orderBy('order_index')
            ->orderBy('name')
            ->get();

        return BookResource::collection($books);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, Book $book): BookResource
    {
        $this->assertNotCrossSchool($request->user('sanctum'), $book);

        return new BookResource($book->load(['classVersion.schoolClass', 'subject', 'academicYear']));
    }

    /**
     * 404s a school-scoped actor (teacher/school_admin) reaching for a
     * book that belongs to a different school. A guest or a national/
     * district-level actor (no school_id of their own) always passes —
     * see pdfDownloadLink()'s own comment for why that's not a security
     * boundary there specifically.
     */
    private function assertNotCrossSchool(?Authenticatable $actor, Book $book): void
    {
        abort_if($actor?->school_id && $book->classVersion?->school_id !== $actor->school_id, 404);
    }

    /**
     * Store a newly created resource in storage.
     *
     * A soft-deleted book with the same (class_version_id, subject_id,
     * name) is restored and updated in place, rather than attempting a
     * second insert that would collide with the still-present unique
     * index on a trashed row.
     */
    public function store(StoreBookRequest $request): JsonResponse
    {
        $this->authorize('create', Book::class);

        $classVersion = ClassVersion::findOrFail($request->integer('class_version_id'));
        Subject::findOrFail($request->integer('subject_id'));

        $data = $request->validated();

        $book = Book::onlyTrashed()
            ->where('class_version_id', $data['class_version_id'])
            ->where('subject_id', $data['subject_id'])
            ->where('name', $data['name'])
            ->first();

        if ($book) {
            $book->restore();
            $book->update($data);
        } else {
            $book = Book::create($data);
        }

        return (new BookResource($book->load(['classVersion.schoolClass', 'subject', 'academicYear'])))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateBookRequest $request, Book $book): BookResource
    {
        $this->authorize('update', $book);

        $book->update($request->validated());

        return new BookResource($book->load(['classVersion.schoolClass', 'subject', 'academicYear']));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Book $book): Response
    {
        $this->authorize('delete', $book);

        if ($book->chapters()->exists()) {
            throw ValidationException::withMessages([
                'book' => ['This book still has chapters and cannot be deleted.'],
            ]);
        }

        $book->delete();

        return response()->noContent();
    }

    public function uploadPdf(UploadBookPdfRequest $request, Book $book): BookResource
    {
        $this->authorize('update', $book);

        $disk = config('content.pdf_disk');
        $file = $request->file('pdf');

        if ($book->pdf_stored_path) {
            Storage::disk($book->pdf_disk ?? $disk)->delete($book->pdf_stored_path);
        }

        $path = $file->storeAs("books/{$book->id}/pdf", Str::uuid().'.pdf', $disk);

        $book->update([
            'pdf_original_filename' => $file->getClientOriginalName(),
            'pdf_stored_path' => $path,
            'pdf_disk' => $disk,
            'pdf_mime_type' => $file->getClientMimeType(),
            'pdf_size_bytes' => $file->getSize(),
            'pdf_uploaded_by_id' => $request->user()->id,
            'pdf_uploaded_at' => now(),
            'pdf_status' => 'active',
        ]);

        return new BookResource($book);
    }

    public function updatePdfStatus(UpdateBookPdfStatusRequest $request, Book $book): BookResource
    {
        $this->authorize('update', $book);

        $book->update(['pdf_status' => $request->validated()['status']]);

        return new BookResource($book);
    }

    public function deletePdf(Book $book): Response
    {
        $this->authorize('delete', $book);

        if ($book->pdf_stored_path) {
            Storage::disk($book->pdf_disk)->delete($book->pdf_stored_path);
        }

        $book->update([
            'pdf_original_filename' => null,
            'pdf_stored_path' => null,
            'pdf_disk' => null,
            'pdf_mime_type' => null,
            'pdf_size_bytes' => null,
            'pdf_uploaded_by_id' => null,
            'pdf_uploaded_at' => null,
            'pdf_status' => null,
        ]);

        return response()->noContent();
    }

    /**
     * Mint a short-lived signed download/preview URL for this book's PDF.
     *
     * Public, same as index()/show() above (2026-12-04 product decision):
     * book PDFs are open content, not gated behind login. This route sits
     * outside the auth:sanctum group for that reason, and this method
     * never calls authorize() — see the inline comment on the cross-school
     * abort_if below for what guard, if any, still applies.
     *
     * This policy has flipped more than once; if you're about to gate it
     * again, update this docblock in the same commit so it doesn't go
     * stale like the version it replaced.
     */
    public function pdfDownloadLink(Request $request, Book $book): JsonResponse
    {
        // Public like show() above: a guest gets the same signed link a
        // logged-in actor would. assertNotCrossSchool() is NOT a security
        // boundary against a determined caller here — every class_versions
        // row has a non-nullable school_id (see its migration), so there is
        // no "unscoped" book to carve out, and simply omitting the
        // Authorization header bypasses it entirely. It only guards the
        // legitimate, honest frontend client: a logged-in teacher/
        // school_admin whose own UI would never construct a cross-school
        // book URL doesn't accidentally get one to work if it happens
        // anyway. Same guard as show() uses, same limitation it already has.
        $actor = $request->user('sanctum');
        $this->assertNotCrossSchool($actor, $book);

        if (! $book->hasAvailablePdf()) {
            throw ValidationException::withMessages([
                'pdf' => ['This book has no available PDF to download.'],
            ]);
        }

        $expiry = now()->addMinutes(config('content.signed_download_expiry_minutes'));

        $params = array_filter([
            'book' => $book->id,
            'actor_type' => $actor ? get_class($actor) : null,
            'actor' => $actor?->id,
        ], fn ($value) => $value !== null);

        return response()->json([
            'download_url' => URL::temporarySignedRoute('books.pdf.download', $expiry, $params),
            'preview_url' => URL::temporarySignedRoute('books.pdf.preview', $expiry, $params),
        ]);
    }

    public function downloadPdf(Request $request, Book $book): mixed
    {
        if (! $book->hasAvailablePdf()) {
            abort(404);
        }

        ContentAccessLog::create([
            'book_id' => $book->id,
            'user_type' => $request->string('actor_type')->toString() ?: null,
            'user_id' => $request->integer('actor') ?: null,
            'action' => 'downloaded',
        ]);

        return Storage::disk($book->pdf_disk)->download($book->pdf_stored_path, $book->pdf_original_filename);
    }

    public function previewPdf(Request $request, Book $book): mixed
    {
        if (! $book->hasAvailablePdf()) {
            abort(404);
        }

        ContentAccessLog::create([
            'book_id' => $book->id,
            'user_type' => $request->string('actor_type')->toString() ?: null,
            'user_id' => $request->integer('actor') ?: null,
            'action' => 'previewed',
        ]);

        return Storage::disk($book->pdf_disk)->response($book->pdf_stored_path, $book->pdf_original_filename);
    }
}
