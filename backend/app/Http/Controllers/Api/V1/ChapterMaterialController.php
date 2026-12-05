<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreChapterMaterialRequest;
use App\Http\Requests\Api\V1\UpdateChapterMaterialRequest;
use App\Http\Resources\Api\V1\ChapterMaterialResource;
use App\Models\Chapter;
use App\Models\ChapterMaterial;
use App\Models\ContentAccessLog;
use App\Models\Section;
use App\Models\StudentProfile;
use App\Models\StudentUser;
use App\Models\Subject;
use App\Models\SubjectTeacherAssignment;
use App\Models\TeacherUser;
use App\Support\TargetStudentProfileResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ChapterMaterialController extends Controller
{
    public function __construct(private readonly TargetStudentProfileResolver $targetStudentProfileResolver) {}

    /**
     * A logged-in student sees ONLY materials that exactly match their
     * own school/district/shift/section/class/class_version — a material
     * with a null section_id (predating per-section scoping, or uploaded
     * by a staff actor) is NOT shown as a "visible to everyone" fallback
     * for a student, since it was never actually verified to belong to
     * their class. A guest, or any non-student actor (teacher/admin
     * browsing the public listing), has no profile to match against, so
     * they see only the unscoped ones instead. This route sits outside
     * auth:sanctum (guests browse it too), so the actor is resolved
     * explicitly from the sanctum guard.
     *
     * A school-scoped actor sees their own school's section-scoped
     * materials plus every staff-uploaded, school-unscoped ("whole
     * chapter") material — those have no school at all (see
     * resolveUploaderScope()), same as the chapter/book they belong to.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $actor = $request->user('sanctum');

        $materials = ChapterMaterial::query()
            ->with('chapter')
            ->when($request->integer('chapter_id'), fn ($query, $id) => $query->where('chapter_id', $id))
            ->when(
                $actor?->school_id,
                fn ($query, $schoolId) => $query->where(fn ($q) => $q->where('school_id', $schoolId)->orWhereNull('school_id')),
            )
            ->when(
                $actor instanceof StudentUser,
                fn ($query) => $this->scopeToProfile($query, $actor->profile),
                fn ($query) => $query->whereNull('section_id'),
            )
            ->orderBy('chapter_id')
            ->orderBy('type')
            ->orderBy('order_index')
            ->get();

        return ChapterMaterialResource::collection($materials);
    }

    /**
     * @param  Builder<ChapterMaterial>  $query
     * @return Builder<ChapterMaterial>
     */
    private function scopeToProfile($query, ?StudentProfile $profile)
    {
        if ($profile === null || $profile->section_id === null) {
            // Nothing can match an unassigned student's scope, so show
            // nothing — not every unscoped material, which would defeat
            // the whole point of this scoping.
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->where('school_id', $profile->school_id)
            ->where('district_id', $profile->district_id)
            ->where('shift_id', $profile->shift_id)
            ->where('section_id', $profile->section_id)
            ->where('class_id', $profile->class_id)
            ->where('class_version_id', $profile->class_version_id);
    }

    public function show(ChapterMaterial $chapter_material): ChapterMaterialResource
    {
        return new ChapterMaterialResource($chapter_material->load('chapter'));
    }

    /**
     * Materials scoped to exactly this student's own school/district/
     * shift/class_version/class/section — e.g. so DashboardPage.tsx can
     * surface "new materials for your class" without the student ever
     * having to open the chapter materials list. All six fields are
     * checked explicitly (not just section_id, even though
     * resolveUploaderScope() above only ever sets them together) so this
     * stays correct even if that invariant is ever broken by a future
     * change or a direct DB edit. A student with no section assigned yet
     * has nothing to match against, so this is always empty for them.
     */
    public function mine(Request $request): AnonymousResourceCollection
    {
        $profile = $this->targetStudentProfileResolver->resolve($request);

        $materials = $this->scopeToProfile(
            // chapter.book.subject eager-loaded (not just chapter) so
            // ClassMaterialsPage.tsx can show/filter by which book/
            // chapter/subject each material belongs to without a second
            // request per material.
            ChapterMaterial::query()->with('chapter.book.subject')->where('status', 'active'),
            $profile,
        )->orderByDesc('created_at')->get();

        return ChapterMaterialResource::collection($materials);
    }

    /**
     * Every (section, subject) this teacher is explicitly assigned to —
     * the Section→Subject picker's data source for the materials upload
     * page. Unlike AcademicExamMarkController::myAssignments(), there is
     * no class-teacher-implied half here: uploading chapter material is
     * authorized by subject assignment only (see
     * ChapterMaterialPolicy::create()).
     */
    public function myAssignments(Request $request): JsonResponse
    {
        $teacher = $request->user();
        abort_unless($teacher instanceof TeacherUser, 403);

        $rows = SubjectTeacherAssignment::forTeacher($teacher->id)
            ->filter(fn (SubjectTeacherAssignment $assignment) => $assignment->section !== null && $assignment->subject !== null)
            ->map(fn (SubjectTeacherAssignment $assignment) => $this->assignmentRow($assignment->section, $assignment->subject))
            ->unique(fn (array $row) => $row['section_id'].'-'.$row['subject_id'])
            ->values();

        return response()->json(['data' => $rows]);
    }

    /**
     * Every material this teacher has personally uploaded, across every
     * chapter/section — feeds the "my uploads" list on the materials
     * page (edit/delete gated the same way the backend already gates
     * them, via ChapterMaterialPolicy::update()/delete()). Filtered by
     * the Auditable-stamped (created_by_type, created_by_id) pair, not
     * the bare uploaded_by_id column, since actors come from several
     * independent tables (users, teacher_users, ...) each with their own
     * auto-increment id sequence, so a bare id match could match a
     * different actor's row entirely.
     */
    public function myUploads(Request $request): AnonymousResourceCollection
    {
        $teacher = $request->user();
        abort_unless($teacher instanceof TeacherUser, 403);

        $materials = ChapterMaterial::where('created_by_type', $teacher::class)
            ->where('created_by_id', $teacher->id)
            ->with('chapter.book.subject')
            ->orderByDesc('created_at')
            ->get();

        return ChapterMaterialResource::collection($materials);
    }

    /**
     * @return array<string, mixed>
     */
    private function assignmentRow(Section $section, Subject $subject): array
    {
        return [
            'section_id' => $section->id,
            'section_name' => $section->bn_name ?? $section->name,
            'subject_id' => $subject->id,
            'subject_name' => $subject->bn_name ?? $subject->name,
            'class_id' => $section->shift?->classVersion?->class_id,
            'class_name' => $section->shift?->classVersion?->schoolClass?->name,
            'version_id' => $section->shift?->classVersion?->version_id,
            'class_version_id' => $section->shift?->class_version_id,
            'class_version' => $section->shift?->classVersion?->name,
            'shift_id' => $section->shift_id,
            'shift' => $section->shift?->name,
            'academic_year_id' => $section->shift?->academic_year_id,
            'academic_year' => $section->shift?->academicYear?->name,
        ];
    }

    public function store(StoreChapterMaterialRequest $request): JsonResponse
    {
        $chapter = Chapter::with('book')->findOrFail($request->integer('chapter_id'));
        $sectionId = $request->integer('section_id') ?: null;

        $this->authorize('create', [ChapterMaterial::class, $chapter, $sectionId]);

        $disk = config('content.pdf_disk');
        $file = $request->file('file');
        $path = $file->storeAs("chapter-materials/{$chapter->id}", Str::uuid().'.'.$this->resolveSafeExtension($file), $disk);

        $material = ChapterMaterial::create([
            'chapter_id' => $chapter->id,
            ...$this->resolveUploaderScope($request->user(), $chapter, $sectionId),
            'type' => $request->input('type'),
            'title' => $request->input('title'),
            'original_filename' => $file->getClientOriginalName(),
            'stored_path' => $path,
            'disk' => $disk,
            'mime_type' => $file->getClientMimeType(),
            'size_bytes' => $file->getSize(),
            'uploaded_by_id' => $request->user()->id,
            'order_index' => $request->input('order_index'),
            'status' => $request->input('status', 'active'),
        ]);

        return (new ChapterMaterialResource($material->load('chapter')))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * [school_id, district_id, shift_id, class_version_id, class_id,
     * section_id] — all null unless the uploader is a TeacherUser who
     * supplied a section_id (already authorized against a matching
     * SubjectTeacherAssignment in ChapterMaterialPolicy::create() before
     * this runs). A school_admin/national_admin upload leaves the
     * material unscoped, same as before this scoping existed.
     *
     * @return array{school_id: ?int, district_id: ?int, shift_id: ?int, class_version_id: ?int, class_id: ?int, section_id: ?int}
     */
    private function resolveUploaderScope(mixed $actor, Chapter $chapter, ?int $sectionId): array
    {
        $empty = ['school_id' => null, 'district_id' => null, 'shift_id' => null, 'class_version_id' => null, 'class_id' => null, 'section_id' => null];

        if (! $actor instanceof TeacherUser || $sectionId === null) {
            return $empty;
        }

        $section = Section::with('shift.classVersion')->findOrFail($sectionId);
        $shift = $section->shift;

        return [
            'school_id' => $section->school_id,
            'district_id' => $section->district_id,
            'shift_id' => $shift?->id,
            'class_version_id' => $shift?->class_version_id,
            'class_id' => $shift?->classVersion?->class_id,
            'section_id' => $section->id,
        ];
    }

    /**
     * Never trust the client-supplied filename's extension for the stored
     * path — it's fully attacker-controlled independent of the file's
     * real content (e.g. a genuinely valid PNG could be uploaded under
     * the filename "shell.php"). Derives the extension from the file's
     * actual content instead. StoreChapterMaterialRequest/
     * UpdateChapterMaterialRequest's `mimes:` rule already validates
     * content against this same allowlist before this runs, so the
     * abort() here is a defensive backstop, not the primary gate.
     */
    private function resolveSafeExtension(UploadedFile $file): string
    {
        $extension = $file->guessExtension();

        abort_unless(in_array($extension, ['pdf', 'jpg', 'jpeg', 'png'], true), 422, 'Unsupported file type.');

        return $extension;
    }

    public function update(UpdateChapterMaterialRequest $request, ChapterMaterial $chapter_material): ChapterMaterialResource
    {
        $this->authorize('update', $chapter_material);

        $data = $request->validated();

        if ($request->hasFile('file')) {
            Storage::disk($chapter_material->disk)->delete($chapter_material->stored_path);

            $file = $request->file('file');
            $path = $file->storeAs("chapter-materials/{$chapter_material->chapter_id}", Str::uuid().'.'.$this->resolveSafeExtension($file), $chapter_material->disk);

            $data['original_filename'] = $file->getClientOriginalName();
            $data['stored_path'] = $path;
            $data['mime_type'] = $file->getClientMimeType();
            $data['size_bytes'] = $file->getSize();
        }

        $chapter_material->update($data);

        return new ChapterMaterialResource($chapter_material->load('chapter'));
    }

    public function destroy(ChapterMaterial $chapter_material): Response
    {
        $this->authorize('delete', $chapter_material);

        Storage::disk($chapter_material->disk)->delete($chapter_material->stored_path);
        $chapter_material->delete();

        return response()->noContent();
    }

    public function downloadLink(Request $request, ChapterMaterial $chapter_material): JsonResponse
    {
        $this->authorize('view', $chapter_material);

        if ($chapter_material->status !== 'active') {
            throw ValidationException::withMessages([
                'material' => ['This material is archived and cannot be downloaded.'],
            ]);
        }

        $expiry = now()->addMinutes(config('content.signed_download_expiry_minutes'));
        $params = ['chapter_material' => $chapter_material->id, 'actor_type' => get_class($request->user()), 'actor' => $request->user()->id];

        return response()->json([
            'download_url' => URL::temporarySignedRoute('chapter-materials.download', $expiry, $params),
            'preview_url' => URL::temporarySignedRoute('chapter-materials.preview', $expiry, $params),
        ]);
    }

    public function download(Request $request, ChapterMaterial $chapter_material): mixed
    {
        abort_unless($chapter_material->status === 'active', 404);

        ContentAccessLog::create([
            'chapter_id' => $chapter_material->chapter_id,
            'chapter_material_id' => $chapter_material->id,
            'user_type' => $request->string('actor_type')->toString() ?: null,
            'user_id' => $request->integer('actor') ?: null,
            'action' => 'downloaded',
        ]);

        return Storage::disk($chapter_material->disk)->download($chapter_material->stored_path, $chapter_material->original_filename);
    }

    public function preview(Request $request, ChapterMaterial $chapter_material): mixed
    {
        abort_unless($chapter_material->status === 'active', 404);

        ContentAccessLog::create([
            'chapter_id' => $chapter_material->chapter_id,
            'chapter_material_id' => $chapter_material->id,
            'user_type' => $request->string('actor_type')->toString() ?: null,
            'user_id' => $request->integer('actor') ?: null,
            'action' => 'previewed',
        ]);

        return Storage::disk($chapter_material->disk)->response($chapter_material->stored_path, $chapter_material->original_filename);
    }
}
