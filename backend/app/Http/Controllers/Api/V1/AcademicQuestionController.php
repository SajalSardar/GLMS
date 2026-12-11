<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAcademicQuestionContentImageRequest;
use App\Http\Requests\Api\V1\StoreAcademicQuestionRequest;
use App\Http\Requests\Api\V1\UpdateAcademicQuestionRequest;
use App\Http\Resources\Api\V1\AcademicQuestionResource;
use App\Models\AcademicQuestion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AcademicQuestionController extends Controller
{
    private const WITH = ['schoolClass', 'subject', 'version', 'chapter'];

    /**
     * The national question bank, filtered by the criteria a teacher uses
     * to find relevant questions for a paper. Only active questions are
     * returned for a view-only caller (a teacher); a caller holding
     * academic_questions.update (national_admin, via the management
     * portal's bank CRUD page) sees inactive questions too, since that
     * page is the only place a deactivated question can be reviewed or
     * reactivated. This is a global bank with no TenantScope, so
     * school_class_id/subject_id/version_id/chapter_id/question_type/marks
     * are the only narrowing available.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', AcademicQuestion::class);

        // Paginated like every other admin-table listing (see
        // ClassVersionController::index()'s own `per_page` convention) —
        // class_class_id/subject_id above are optional dropdown filters
        // that default to "All", so without real pagination this
        // unconditionally returns the entire national bank in one
        // response and the management portal's pagination controls go
        // permanently inert (always "page 1 of 1"), the same bug already
        // fixed on QuestionController::index().
        $questions = AcademicQuestion::query()
            ->with(self::WITH)
            ->when(
                ! $request->user()->hasPermission('academic_questions.update'),
                fn ($query) => $query->where('is_active', true),
            )
            ->when($request->integer('school_class_id'), fn ($query, $id) => $query->where('school_class_id', $id))
            ->when($request->integer('subject_id'), fn ($query, $id) => $query->where('subject_id', $id))
            ->when($request->integer('version_id'), fn ($query, $id) => $query->where('version_id', $id))
            ->when($request->integer('chapter_id'), fn ($query, $id) => $query->where('chapter_id', $id))
            ->when($request->string('question_type')->toString(), fn ($query, $type) => $query->where('question_type', $type))
            ->when($request->filled('marks'), fn ($query) => $query->where('marks', $request->string('marks')->toString()))
            // Matches the management portal's own search box, which
            // previously matched client-side against either the chapter's
            // name or the question text (see AcademicQuestionsPage.tsx).
            ->when($request->string('search')->toString(), fn ($query, $search) => $query->where(
                fn ($q) => $q->where('question_text', 'like', "%{$search}%")
                    ->orWhereHas('chapter', fn ($chapterQuery) => $chapterQuery
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('bn_name', 'like', "%{$search}%"))
            ))
            ->orderBy('chapter_id')
            ->orderBy('id')
            ->paginate($request->integer('per_page', 15));

        return AcademicQuestionResource::collection($questions);
    }

    public function store(StoreAcademicQuestionRequest $request): JsonResponse
    {
        $question = AcademicQuestion::create([
            'school_class_id' => $request->input('school_class_id'),
            'subject_id' => $request->input('subject_id'),
            'version_id' => $request->input('version_id'),
            'chapter_id' => $request->input('chapter_id'),
            'question_type' => $request->input('question_type'),
            'question_text' => $request->input('question_text'),
            'options' => $request->input('options'),
            'marks' => $request->input('marks'),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return (new AcademicQuestionResource($question->load(self::WITH)))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateAcademicQuestionRequest $request, AcademicQuestion $academic_question): AcademicQuestionResource
    {
        $academic_question->update([
            'school_class_id' => $request->input('school_class_id'),
            'subject_id' => $request->input('subject_id'),
            'version_id' => $request->input('version_id'),
            'chapter_id' => $request->input('chapter_id'),
            'question_type' => $request->input('question_type'),
            'question_text' => $request->input('question_text'),
            'options' => $request->input('options'),
            'marks' => $request->input('marks'),
            'is_active' => $request->boolean('is_active', $academic_question->is_active),
        ]);

        return new AcademicQuestionResource($academic_question->load(self::WITH));
    }

    public function destroy(AcademicQuestion $academic_question): JsonResponse
    {
        $this->authorize('delete', $academic_question);

        $academic_question->delete();

        return response()->json(null, 204);
    }

    /**
     * Uploads one image inserted inline into a question's rich text (via
     * the question bank's editor) and returns its public URL for the
     * editor to embed as an <img src="...">. Unlike Question::image_path,
     * this isn't tracked on any model — the image's only record is the
     * URL baked into question_text's HTML once the question is saved, so
     * an image inserted and then removed again before saving is orphaned
     * on disk rather than cleaned up. Acceptable here: these are small
     * compressed images on a public disk, not licensed/billable content.
     */
    public function storeImage(StoreAcademicQuestionContentImageRequest $request): JsonResponse
    {
        $disk = config('content.question_image_disk');
        $file = $request->file('image');
        $path = $file->storeAs('academic-questions/inline', Str::uuid().'.'.$this->imageExtension($file), $disk);

        return response()->json(['url' => Storage::disk($disk)->url($path)], 201);
    }

    /**
     * Derive the stored file extension from the validated MIME type rather
     * than the client-supplied original filename — the original filename
     * is attacker-controlled, so trusting its extension (e.g. "shell.php")
     * could get a non-.jpg/.png file saved on the public disk under an
     * executable extension even though its content passed image
     * validation. The default branch is defensive only: the
     * mimes:jpg,jpeg,png rule on the request already guarantees one of
     * these two MIME types by the time this method runs.
     */
    private function imageExtension(UploadedFile $file): string
    {
        return match ($file->getMimeType()) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            default => abort(422, 'Unsupported image type'),
        };
    }
}
