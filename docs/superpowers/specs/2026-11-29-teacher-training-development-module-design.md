# Design: Teacher Training & Development Module

**Status:** Approved, ready for implementation planning

**Source:** User request — a module for Admin/Trainer-authored training
courses scoped to a school level (Primary/Secondary/Higher Secondary/
College), with YouTube or uploaded videos plus PDFs/notes, globally and
automatically assigned to every teacher at the matching level, per-teacher
video-progress gating an MCQ examination, admin-configurable pass marks/
time limits/attempts, and a certificate on completion. All new tables use
a `teacher_training_` prefix.

## Scope of this project

Backend (migrations, models, policies, controllers, two small Support
classes) plus two frontends:

1. Course authoring (`trainer`/`national_admin`): create a course scoped
   to one school level, add YouTube or uploaded videos, attach PDFs/notes
   per video, configure the course's single MCQ exam (questions, pass
   mark, time limit, max attempts), publish.
2. Automatic, ongoing global assignment: publishing a course enrolls
   every current teacher at that level; a teacher created later, or whose
   school's level changes, is automatically enrolled into every already-
   published course for their (new) level.
3. Teacher-facing flow: see assigned courses, watch videos (progress
   tracked per video), take the exam once every video crosses its
   completion threshold, see pass/fail, retake within the configured
   attempt limit, view a certificate once passed.

**Explicitly not in scope** (this is a focused slice of the much larger
`inspiration/AI_Teacher_Training_Proposal_v2.md` platform vision — decided
during brainstorming, not an oversight):

- No AI-generated questions / review-queue workflow (§4.5/§10 of the
  inspiration doc). Trainers write exam questions directly.
- No in-video checkpoint questions, no YouTube time-jump anomaly logging
  (§4.3/§6). Progress is simple watch-position tracking against a
  completion threshold, same mechanism `chapter_videos` already defines.
- No SMS/payment/parent-communication integration — unrelated to this
  module.
- No downloadable PDF certificate file — a persisted certificate *record*
  rendered as a printable page (decided below), not a generated PDF
  artifact. No new PDF-rendering dependency.
- No scheduled availability window (`available_from`/`available_until`)
  on the exam, unlike the LMS `exams` table — not requested; a course is
  simply takeable once published and content is complete.

## Decisions confirmed during brainstorming

- **Prefix is `teacher_training_`, not bare `teacher_`.** The bare prefix
  would collide semantically with the existing, unrelated `teacher_users`/
  `teacher_profiles`/`teacher_leave_applications`/`teacher_attendances`
  HR tables.
- **Authoring is `trainer` + `national_admin` only**, not `school_admin`.
  A course is global/cross-tenant by nature; `school_admin`'s authority is
  normally scoped to one school, so granting course-authoring there would
  be inconsistent with every other global/national-tier table in this
  codebase (`academic_exam_terms`, `holidays`, etc.).
- **No `TenantScope` / `school_id` anywhere in this module.** Every table
  is deliberately global. "Which teachers are eligible" is computed
  explicitly (`TeacherUser::whereHas('school', fn ($q) => $q->where(
  'level', $course->level))`), never via the tenant scope — this is a
  genuine departure from this codebase's usual per-school pattern, not an
  oversight.
- **Course level is a lookup table, `teacher_training_course_levels`**,
  not a bare enum column on the course — matching the user's explicit
  table-list requirement ("Course levels" as its own table). Seeded with
  the same four values as `schools.level` (`primary`, `secondary`,
  `higher_secondary`, `college`) so a course's level and a school's level
  are compared by the same string value.
- **Enrollment is automatic and ongoing, additive-only.** A shared
  `TeacherTrainingEnrollmentService` is the one place the "who's eligible"
  rule lives, invoked on course publish, on teacher creation, and on a
  school's `level` changing. It only ever *adds* missing assignment rows
  — a teacher's school level changing away from a course's level does
  **not** retroactively remove that assignment or any of their progress/
  attempt/certificate history. Once assigned, a teacher's record for that
  course is permanent.
- **One exam per course**, MCQ only, matching "the examination must be
  global... all eligible teachers... participate in the same course and
  examination" — there is exactly one question bank and one set of rules
  (pass mark/time limit/attempts) per course, not per school or per
  teacher.
- **Certificates are a persisted record, not a generated PDF.** A
  `teacher_training_certificates` row (certificate number, score, issue
  date) backs a printable on-screen page — same `window.print()` pattern
  as the student portal's `CertificatePage.tsx`, but reading from the
  persisted record (re-visitable later) instead of router state
  (one-shot, lost on refresh).
- **Course completion is automatic**, not a manual admin step: written
  the moment a teacher's video progress is 100% *and* they have one
  passing exam attempt. This immediately issues the certificate — no
  separate approval gate (unlike the inspiration doc's AI-review-queue
  approval step, which doesn't apply here since there's no AI content).

## Data model

All new tables follow this codebase's existing conventions: `Auditable`
(polymorphic `created_by_id`/`created_by_type`/`updated_by_id`/
`updated_by_type`, no DB-level FK) + `SoftDeletes` on authored/config
tables; plain, non-deletable snapshot/log tables (mirroring
`question_options`/`exam_attempt_questions`/`exam_attempt_answers`) where
the row only ever exists through its parent. No table in this module uses
`TenantScoped`.

### `teacher_training_course_levels` (reference data, national)

```php
Schema::create('teacher_training_course_levels', function (Blueprint $table) {
    $table->id();
    $table->string('code')->unique(); // 'primary' | 'secondary' | 'higher_secondary' | 'college'
    $table->string('name');
    $table->string('bn_name')->nullable();
    $table->unsignedSmallInteger('sort_order')->default(0);
    $table->timestamps();
});
```

`App\Models\TeacherTrainingCourseLevel`: plain model, fillable `code`,
`name`, `bn_name`, `sort_order`. Seeded once with the four values above —
not user-editable in the UI beyond name/translation, since the actual set
of levels must stay aligned with `schools.level`'s own enum.

### `teacher_training_courses`

```php
Schema::create('teacher_training_courses', function (Blueprint $table) {
    $table->id();
    $table->unsignedBigInteger('created_by_id')->nullable();
    $table->string('created_by_type')->nullable();
    $table->unsignedBigInteger('updated_by_id')->nullable();
    $table->string('updated_by_type')->nullable();

    $table->foreignId('teacher_training_course_level_id')->constrained('teacher_training_course_levels')->cascadeOnDelete();
    $table->string('title');
    $table->string('bn_title')->nullable();
    $table->text('description')->nullable();
    $table->text('bn_description')->nullable();
    // 'draft' (authoring, not yet assigned to anyone) | 'published'
    // (assignment has run, visible to teachers) | 'archived' (hidden
    // from new assignment, existing assignees keep access/history).
    $table->string('status')->default('draft');
    $table->timestamp('published_at')->nullable();

    $table->timestamps();
    $table->softDeletes();
});
```

`App\Models\TeacherTrainingCourse`: `Auditable, SoftDeletes`. Fillable:
`teacher_training_course_level_id`, `title`, `bn_title`, `description`,
`bn_description`, `status`, `published_at`. Relations: `level()`,
`videos()` (`HasMany`, `orderBy('order_index')`), `exam()` (`HasOne`),
`assignments()`, `completions()`.

### `teacher_training_videos`

```php
Schema::create('teacher_training_videos', function (Blueprint $table) {
    $table->id();
    $table->unsignedBigInteger('created_by_id')->nullable();
    $table->string('created_by_type')->nullable();
    $table->unsignedBigInteger('updated_by_id')->nullable();
    $table->string('updated_by_type')->nullable();

    $table->foreignId('teacher_training_course_id')->constrained('teacher_training_courses')->cascadeOnDelete();
    $table->string('source_type'); // 'youtube' | 'upload'
    $table->string('youtube_video_id', 11)->nullable();
    $table->string('stored_path')->nullable();
    $table->string('disk')->nullable();
    $table->string('mime_type')->nullable();
    $table->unsignedBigInteger('size_bytes')->nullable();
    $table->string('title');
    $table->string('bn_title')->nullable();
    $table->text('description')->nullable();
    $table->unsignedInteger('duration_seconds')->nullable();
    $table->unsignedTinyInteger('completion_threshold_percent')->default(90);
    $table->unsignedSmallInteger('order_index')->default(0);
    $table->boolean('is_enabled')->default(true);

    $table->timestamps();
    $table->softDeletes();
});
```

`App\Models\TeacherTrainingVideo`: `Auditable, SoftDeletes`. Fillable:
every column above except audit columns. Validation (`StoreRequest`,
following the `chapter_materials` `type` precedent of request-layer
`Rule::in` rather than a DB enum or PHP enum class — this codebase has no
`app/Enums/*` anywhere): `source_type` in `['youtube', 'upload']`, and
exactly one of (`youtube_video_id`) or (`stored_path`/`disk`/`mime_type`/
`size_bytes`) populated depending on `source_type`. Uploaded video files
use a new `config('content.video_disk')` key — materials (below) reuse
the existing `config('content.pdf_disk')` since they're the same asset
type `chapter_materials` already handles.

### `teacher_training_materials`

```php
Schema::create('teacher_training_materials', function (Blueprint $table) {
    $table->id();
    $table->unsignedBigInteger('created_by_id')->nullable();
    $table->string('created_by_type')->nullable();
    $table->unsignedBigInteger('updated_by_id')->nullable();
    $table->string('updated_by_type')->nullable();

    $table->foreignId('teacher_training_video_id')->constrained('teacher_training_videos')->cascadeOnDelete();
    $table->string('type'); // 'pdf' | 'note'
    $table->string('title')->nullable();
    $table->string('original_filename');
    $table->string('stored_path');
    $table->string('disk');
    $table->string('mime_type');
    $table->unsignedBigInteger('size_bytes');
    $table->unsignedSmallInteger('order_index')->default(0);

    $table->timestamps();
    $table->softDeletes();
});
```

`App\Models\TeacherTrainingMaterial`: `Auditable, SoftDeletes`. No
separate `uploaded_by_id` column — `Auditable`'s own `created_by_id`/
`created_by_type` already records who uploaded it; `chapter_materials`
carries both only because its `uploaded_by_id` column predates that
table's `Auditable` adoption, not because both are actually needed.

### `teacher_training_assignments`

```php
Schema::create('teacher_training_assignments', function (Blueprint $table) {
    $table->id();
    $table->foreignId('teacher_training_course_id')->constrained('teacher_training_courses')->cascadeOnDelete();
    $table->foreignId('teacher_user_id')->constrained('teacher_users')->cascadeOnDelete();
    $table->timestamp('assigned_at');
    $table->timestamps();

    $table->unique(['teacher_training_course_id', 'teacher_user_id']);
});
```

`App\Models\TeacherTrainingAssignment`: plain model (no `Auditable`/
`SoftDeletes` — an append-only enrollment fact, written exclusively by
`TeacherTrainingEnrollmentService`, never edited or removed; mirrors
`student_class_promotions`'s own "audit log, not an editable record"
shape).

### `teacher_training_video_progress`

```php
Schema::create('teacher_training_video_progress', function (Blueprint $table) {
    $table->id();
    $table->foreignId('teacher_training_video_id')->constrained('teacher_training_videos')->cascadeOnDelete();
    $table->foreignId('teacher_user_id')->constrained('teacher_users')->cascadeOnDelete();
    $table->string('status')->default('not_started'); // not_started | in_progress | completed
    $table->unsignedInteger('max_position_seconds')->default(0);
    $table->timestamp('started_at')->nullable();
    $table->timestamp('completed_at')->nullable();
    $table->timestamps();

    $table->unique(['teacher_training_video_id', 'teacher_user_id']);
});
```

`App\Models\TeacherTrainingVideoProgress`: plain model, same shape as the
dropped `chapter_video_progress` table's final schema, scoped to
`teacher_users` directly rather than polymorphic `user_type`/`user_id`
(this module has exactly one actor type — teachers — so the polymorphism
that table ended its life with doesn't apply here).

### `teacher_training_exams` (1:1 with a course)

```php
Schema::create('teacher_training_exams', function (Blueprint $table) {
    $table->id();
    $table->unsignedBigInteger('created_by_id')->nullable();
    $table->string('created_by_type')->nullable();
    $table->unsignedBigInteger('updated_by_id')->nullable();
    $table->string('updated_by_type')->nullable();

    $table->foreignId('teacher_training_course_id')->unique()->constrained('teacher_training_courses')->cascadeOnDelete();
    $table->unsignedTinyInteger('pass_mark_percent')->default(60);
    $table->unsignedSmallInteger('time_limit_minutes')->nullable();
    $table->unsignedTinyInteger('max_attempts')->nullable(); // null = unlimited
    $table->string('status')->default('draft'); // draft | published

    $table->timestamps();
    $table->softDeletes();
});
```

`App\Models\TeacherTrainingExam`: `Auditable, SoftDeletes`.

```php
/**
 * Mirrors Exam::isPubliclyTakeable() minus the availability window
 * (not requested for this module) — adds the course-content-complete
 * gate and the attempt-count gate, which Exam leaves to its controller.
 */
public function isTakeableBy(TeacherUser $teacher): bool
{
    if ($this->status !== 'published') {
        return false;
    }

    if (! $this->course->isContentCompleteFor($teacher)) {
        return false;
    }

    if ($this->max_attempts !== null
        && $this->attempts()->where('teacher_user_id', $teacher->id)->count() >= $this->max_attempts) {
        return false;
    }

    return true;
}
```

`TeacherTrainingCourse::isContentCompleteFor(TeacherUser $teacher): bool`
checks every enabled video on the course has a
`teacher_training_video_progress` row with `status = 'completed'` for
that teacher.

### `teacher_training_exam_questions`

```php
Schema::create('teacher_training_exam_questions', function (Blueprint $table) {
    $table->id();
    $table->unsignedBigInteger('created_by_id')->nullable();
    $table->string('created_by_type')->nullable();
    $table->unsignedBigInteger('updated_by_id')->nullable();
    $table->string('updated_by_type')->nullable();

    $table->foreignId('teacher_training_exam_id')->constrained('teacher_training_exams')->cascadeOnDelete();
    $table->text('question_text');
    $table->text('bn_question_text')->nullable();
    $table->unsignedSmallInteger('marks')->default(1);
    $table->unsignedSmallInteger('order_index')->default(0);

    $table->timestamps();
    $table->softDeletes();
});
```

`App\Models\TeacherTrainingExamQuestion`: `Auditable, SoftDeletes` — same
shape as `Question`, minus `chapter_id`/`image_path`/`difficulty`
(no randomization or difficulty tagging in this module's scope) plus
`options()` (`HasMany`, `orderBy('order_index')`).

### `teacher_training_exam_options`

```php
Schema::create('teacher_training_exam_options', function (Blueprint $table) {
    $table->id();
    $table->foreignId('teacher_training_exam_question_id')->constrained('teacher_training_exam_questions')->cascadeOnDelete();
    $table->string('option_text');
    $table->string('bn_option_text')->nullable();
    $table->boolean('is_correct')->default(false);
    $table->unsignedSmallInteger('order_index')->default(0);
    $table->timestamps();
});
```

`App\Models\TeacherTrainingExamOption`: plain model, same as
`QuestionOption` — always reached through its parent question.

### `teacher_training_exam_attempts`

```php
Schema::create('teacher_training_exam_attempts', function (Blueprint $table) {
    $table->id();
    $table->foreignId('teacher_training_exam_id')->constrained('teacher_training_exams')->cascadeOnDelete();
    $table->foreignId('teacher_user_id')->constrained('teacher_users')->cascadeOnDelete();
    $table->unsignedTinyInteger('attempt_number');
    $table->string('status')->default('in_progress'); // in_progress | submitted
    $table->dateTime('started_at');
    $table->dateTime('submitted_at')->nullable();
    $table->unsignedSmallInteger('score')->nullable();
    $table->unsignedSmallInteger('total_possible_marks')->nullable();
    $table->boolean('passed')->nullable();
    $table->timestamps();
    $table->softDeletes();

    $table->unique(['teacher_training_exam_id', 'teacher_user_id', 'attempt_number']);
});
```

`App\Models\TeacherTrainingExamAttempt`: `SoftDeletes` only (matches
`ExamAttempt`'s own choice — no `Auditable`, since the actor-of-record is
already the `teacher_user_id` column itself).
`finalizeIfExpired()`/`finalize()` are a direct port of `ExamAttempt`'s
own methods (same time-limit-vs-`started_at` check, same transactional
scoring loop), reading `TeacherTrainingExamGrading::isCorrect()` in place
of `ExamGrading::isCorrect()` and writing `passed` against
`exam->pass_mark_percent` instead of `passing_score_percent`. Relations:
`exam()` (`BelongsTo TeacherTrainingExam`), `teacher()` (`BelongsTo
TeacherUser`, FK `teacher_user_id`), `attemptQuestions()`, `answers()` —
same names as `ExamAttempt` except `user()` → `teacher()`, since this
model has exactly one actor type.

### `teacher_training_exam_attempt_questions`

```php
Schema::create('teacher_training_exam_attempt_questions', function (Blueprint $table) {
    $table->id();
    $table->foreignId('teacher_training_exam_attempt_id')->constrained('teacher_training_exam_attempts')->cascadeOnDelete();
    $table->foreignId('teacher_training_exam_question_id')->constrained('teacher_training_exam_questions')->cascadeOnDelete();
    $table->unsignedSmallInteger('order_index')->default(0);
    $table->unsignedSmallInteger('marks');
    $table->timestamps();

    $table->unique(['teacher_training_exam_attempt_id', 'teacher_training_exam_question_id'], 'tt_attempt_question_unique');
});
```

Snapshot taken at attempt-start (every active question, in order — no
randomization in this module), same shape as `exam_attempt_questions`.

### `teacher_training_exam_attempt_answers`

```php
Schema::create('teacher_training_exam_attempt_answers', function (Blueprint $table) {
    $table->id();
    $table->foreignId('teacher_training_exam_attempt_id')->constrained('teacher_training_exam_attempts')->cascadeOnDelete();
    $table->foreignId('teacher_training_exam_question_id')->constrained('teacher_training_exam_questions')->cascadeOnDelete();
    $table->json('selected_option_ids')->nullable();
    $table->boolean('is_correct')->nullable();
    $table->unsignedSmallInteger('marks_awarded')->nullable();
    $table->timestamps();

    $table->unique(['teacher_training_exam_attempt_id', 'teacher_training_exam_question_id'], 'tt_attempt_answer_unique');
});
```

Same shape/semantics as `exam_attempt_answers` — no row means
"unanswered"; `is_correct`/`marks_awarded` stay null until finalization.

`App\Support\TeacherTrainingExamGrading` (new, small, deliberately **not**
shared with `App\Support\ExamGrading` — this codebase already keeps the
Academic Exam Results and LMS exam engines fully separate, so a third
independent exam engine here is consistent, not a missed abstraction):

```php
class TeacherTrainingExamGrading
{
    public static function isCorrect(TeacherTrainingExamQuestion $question, array $selectedOptionIds): bool
    {
        $correctIds = $question->options->where('is_correct', true)->pluck('id')->sort()->values()->all();
        $selectedIds = collect($selectedOptionIds)->sort()->values()->all();

        return $correctIds === $selectedIds;
    }
}
```

### `teacher_training_course_completions`

```php
Schema::create('teacher_training_course_completions', function (Blueprint $table) {
    $table->id();
    $table->foreignId('teacher_training_course_id')->constrained('teacher_training_courses')->cascadeOnDelete();
    $table->foreignId('teacher_user_id')->constrained('teacher_users')->cascadeOnDelete();
    $table->foreignId('teacher_training_exam_attempt_id')->constrained('teacher_training_exam_attempts')->cascadeOnDelete();
    $table->timestamp('completed_at');
    $table->timestamps();

    $table->unique(['teacher_training_course_id', 'teacher_user_id']);
});
```

Plain model, append-only fact, written once by
`TeacherTrainingCourseCompletionService` (below) — never updated.

### `teacher_training_certificates`

```php
Schema::create('teacher_training_certificates', function (Blueprint $table) {
    $table->id();
    $table->foreignId('teacher_training_course_completion_id')->unique()->constrained('teacher_training_course_completions')->cascadeOnDelete();
    $table->foreignId('teacher_user_id')->constrained('teacher_users')->cascadeOnDelete();
    $table->foreignId('teacher_training_course_id')->constrained('teacher_training_courses')->cascadeOnDelete();
    $table->string('certificate_number')->unique();
    $table->unsignedTinyInteger('score_percent');
    $table->timestamp('issued_at');
    $table->timestamps();
});
```

Plain model. `certificate_number` is generated as
`sprintf('TTC-%06d', $completion->id)` — deterministic from the
completion row's own id, no separate sequence table needed.

## Computation / Support classes

**`App\Services\TeacherTrainingEnrollmentService`** — the single place
the eligibility rule lives:

```php
public function syncForCourse(TeacherTrainingCourse $course): void; // on publish
public function syncForTeacher(TeacherUser $teacher): void;         // on teacher create, on school.level change
```

Both resolve `TeacherUser::whereHas('school', fn ($q) => $q->where(
'level', $course->level->code))`, then `firstOrCreate` a
`teacher_training_assignments` row per (course, teacher) pair —
additive-only, as decided above. `syncForCourse` runs against every
currently-matching teacher; `syncForTeacher` runs against every currently
*published* course whose level matches the teacher's (new) school level.
Invoked from `TeacherUser`'s `created` model event and `School`'s
`updated` event (only when `level` is dirty), plus directly from
`TeacherTrainingCourseController::publish()`.

**`App\Services\TeacherTrainingCourseCompletionService`** — called after
every `TeacherTrainingExamAttempt::finalize()`:

```php
public function evaluate(TeacherTrainingExamAttempt $attempt): void
{
    if (! $attempt->passed) {
        return;
    }

    $course = $attempt->exam->course;
    $teacher = $attempt->teacher;

    if (! $course->isContentCompleteFor($teacher)) {
        return;
    }

    $completion = TeacherTrainingCourseCompletion::firstOrCreate(
        ['teacher_training_course_id' => $course->id, 'teacher_user_id' => $teacher->id],
        ['teacher_training_exam_attempt_id' => $attempt->id, 'completed_at' => now()]
    );

    if ($completion->wasRecentlyCreated) {
        TeacherTrainingCertificate::create([
            'teacher_training_course_completion_id' => $completion->id,
            'teacher_user_id' => $teacher->id,
            'teacher_training_course_id' => $course->id,
            'certificate_number' => sprintf('TTC-%06d', $completion->id),
            'score_percent' => $attempt->score && $attempt->total_possible_marks
                ? (int) round($attempt->score / $attempt->total_possible_marks * 100)
                : 0,
            'issued_at' => now(),
        ]);
    }
}
```

The unique index on `(course_id, teacher_user_id)` makes `firstOrCreate`
safe against a teacher passing a retake after already completing —
nothing re-issues a second certificate for the same course.

## Workflows → endpoints

```
Management (trainer / national_admin):
GET/POST   /api/v1/teacher-training/courses
GET/PUT/DELETE .../courses/{course}
POST       .../courses/{course}/publish

POST       .../courses/{course}/videos                (youtube or upload — multipart when upload)
PUT/DELETE .../videos/{video}
POST       .../videos/{video}/materials               (pdf/note upload)
DELETE     .../materials/{material}

GET/POST   .../courses/{course}/exam                   (create/configure the 1:1 exam)
PUT        .../exams/{exam}                             (pass_mark_percent/time_limit_minutes/max_attempts)
POST       .../exams/{exam}/publish
POST/PUT/DELETE .../exams/{exam}/questions[/{question}]

GET        .../courses/{course}/progress               (roster: every assigned teacher, video-progress %, attempt/pass status)

Teacher:
GET        /api/v1/teacher-training/my-courses          (assigned courses + overall progress/status)
GET        .../courses/{course}/mine                     (videos + own progress + exam unlock state)
POST       .../videos/{video}/progress                   (update position/status; marks completed once threshold crossed)

GET        .../courses/{course}/exam/mine                (exam meta, isTakeableBy(), attempts used)
POST       .../exams/{exam}/attempts                     (start — 403 if !isTakeableBy())
POST       .../attempts/{attempt}/answers                (save one answer)
POST       .../attempts/{attempt}/submit                 (finalize -> triggers CourseCompletionService)

GET        /api/v1/teacher-training/certificates/mine
GET        .../certificates/{certificate}                (printable; teacher owns it, or trainer/national_admin)
```

## Permissions & policies

New permissions (`PermissionSeeder`), `.view`/`.create`/`.update`/
`.delete` convention:

- `teacher_training_courses.*`, `teacher_training_exams.*` — mutate:
  `trainer` and `national_admin` only (`RolePermissionSeeder`). `.view`
  granted to the same two roles (there's no third-party "read-only"
  viewer of course authoring in this module's scope).
- Teacher-side endpoints are **not** gated by the permission system at
  all — they're gated by ownership, via
  `TeacherTrainingCoursePolicy::viewMine(TeacherUser $teacher,
  TeacherTrainingCourse $course)`: true only if a
  `teacher_training_assignments` row exists for that pair. Same shape for
  `TeacherTrainingExamAttemptPolicy` (an attempt belongs to the
  authenticated teacher) and `TeacherTrainingCertificatePolicy` (a
  certificate belongs to the authenticated teacher, or is visible to
  `trainer`/`national_admin` for oversight).

## Frontend

**Management** (`trainer`/`national_admin`-gated, new top-level nav
item **Teacher Training**): **Courses** list → course detail with three
tabs — **Videos** (add YouTube/upload, reorder, attach PDFs/notes per
video), **Exam** (pass mark/time limit/max attempts form + question
builder, reusing the existing Question-Builder-style list+modal pattern
already built for the teacher portal's `QuestionBuilderPage`), **Progress**
(roster table: every assigned teacher, per-video completion, attempt
count, pass/fail). A **Publish** button on the course detail page (and a
separate one on the Exam tab) flips `status` and, for the course, triggers
`TeacherTrainingEnrollmentService::syncForCourse()`.

**Teacher** (`frontend/apps/teacher`, new sidebar item **Training**):
**My Courses** list (assigned courses with a progress ring/percentage) →
course detail (video list with watch-progress bars, PDFs/notes listed
under each video, an **Exam** tab that's visibly locked with a "complete
all videos" message until unlocked) → exam runner (timed, one question
per screen or a single scrollable form — same shape as the student
portal's `ExamRunnerPage`, new component since the data shape/gating
differs) → result screen (pass/fail, score) → **Certificate** (printable
page once passed, listed permanently under a **My Certificates** page).

## Testing

Backend feature tests, one file per controller area:
`TeacherTrainingCourseControllerTest` (CRUD, publish, trainer/
national_admin-only, 403 for everyone else), `TeacherTrainingVideoControllerTest`
(both source types, materials attach/detach), `TeacherTrainingEnrollmentServiceTest`
(sync on publish, sync on teacher creation, sync on school level change,
additive-only — re-running sync never removes an existing assignment,
and a teacher whose level changes away keeps prior courses/history
untouched), `TeacherTrainingVideoProgressControllerTest` (progress update,
completion flips at the configured threshold, exam stays locked until
every video is complete), `TeacherTrainingExamControllerTest` (config +
question CRUD, trainer/national_admin-only), `TeacherTrainingExamAttemptControllerTest`
(locked until content complete, `max_attempts` enforcement, time-limit
expiry auto-finalizes via `finalizeIfExpired()`, scoring via
`TeacherTrainingExamGrading`), `TeacherTrainingCourseCompletionTest`
(completion + certificate written on first pass with complete content;
a later retake-after-already-passing never issues a second certificate).
A dedicated `TeacherTrainingExamGradingTest` (unit-level), matching the
precedent of `ExamGrading` getting its own direct test.
