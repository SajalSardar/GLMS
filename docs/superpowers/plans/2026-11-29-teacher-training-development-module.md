# Teacher Training & Development Module Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build the Teacher Training & Development module — level-scoped training courses with video/PDF content, automatic global teacher assignment, progress-gated MCQ exams, and certificates — backend + management portal + teacher portal.

**Architecture:** 11 new `teacher_training_` tables with no `TenantScope` (deliberately global/cross-tenant), two Support/Service classes (`TeacherTrainingEnrollmentService`, `TeacherTrainingCourseCompletionService`) owning the only two pieces of cross-cutting logic (who's eligible, when a course completes), REST-ish flat routes mirroring the existing LMS exam engine (`ExamController`/`ExamAttemptController`), and two new frontend surfaces: an authoring UI in `frontend/apps/management` and a learner UI in `frontend/apps/teacher`.

**Tech Stack:** Laravel 11/12 (PHP 8.5), MySQL, Sanctum auth, PHPUnit feature tests; React + TypeScript (Vite) frontends, `@ttla/api-client` shared package, `@ttla/ui` `AppShell`/`SidebarItem`.

**Spec:** `docs/superpowers/specs/2026-11-29-teacher-training-development-module-design.md`

## Global Constraints

- Table prefix: `teacher_training_` on every new table (never bare `teacher_`).
- No `TenantScope`/`school_id` on any new table or model in this module — eligibility is computed explicitly against `schools.level`, never via the tenant global scope.
- Course authoring (create/update/publish courses, videos, materials, exam config/questions) is permitted to `trainer` and `national_admin` only.
- Enrollment is automatic, ongoing, and additive-only: `TeacherTrainingEnrollmentService` only ever creates missing `teacher_training_assignments` rows; it never deletes one, regardless of later school-level changes.
- Exactly one exam per course, MCQ only, no randomization, no availability window.
- Certificates are a persisted DB record rendered as a printable page — no PDF-generation dependency.
- Every new PHP file is created via `php artisan make:...` (migration/model/controller/policy/request/test) per this repo's Laravel Boost conventions, and `vendor/bin/pint --dirty --format agent` is run after every task that touches PHP files.
- Follow this codebase's existing conventions precisely: `Auditable` (polymorphic `created_by_id`/`created_by_type`/`updated_by_id`/`updated_by_type`) + `SoftDeletes` on authored/config tables; plain non-deletable models for append-only snapshot/log tables; FormRequest `authorize()` as the primary enforcement point, duplicated by a `$this->authorize(...)` call in the controller; flat routes with the parent id as a body field (not path-nested), except for genuine instance-actions (e.g. `/teacher-training-exams/{exam}/attempts`), which do nest by instance — matching `/exams/{exam}/attempts`.
- No model factories for the new child tables (this codebase has factories only for the four login-table actor models) — feature tests construct rows with plain `::create([...])`, matching `ChapterVideoControllerTest`'s own convention.
- Feature tests: `extends Tests\TestCase`, `use RefreshDatabase; use CreatesAuthorizedActors;`, authenticate via `$this->actingAs($actor, 'sanctum')`.

---

## Phase 1 — Backend data model & services

### Task 1: Course levels (reference data)

**Files:**
- Create: `backend/database/migrations/2026_11_29_100000_create_teacher_training_course_levels_table.php`
- Create: `backend/app/Models/TeacherTrainingCourseLevel.php`
- Create: `backend/database/seeders/TeacherTrainingCourseLevelSeeder.php`
- Modify: `backend/database/seeders/DatabaseSeeder.php` (call the new seeder)
- Create: `backend/app/Http/Controllers/Api/V1/TeacherTrainingCourseLevelController.php`
- Modify: `backend/routes/api.php` (add one `GET` route inside the `auth:sanctum` group)
- Test: `backend/tests/Feature/TeacherTrainingCourseLevelControllerTest.php`

**Interfaces:**
- Produces: `TeacherTrainingCourseLevel` model (`id`, `code`, `name`, `bn_name`, `sort_order`), used as the FK target for `teacher_training_courses.teacher_training_course_level_id` in Task 2.

- [ ] **Step 1: Create the migration**

```bash
php artisan make:migration create_teacher_training_course_levels_table --no-interaction
```

Edit the generated file (rename to the path above if Laravel picks a different timestamp) to:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_training_course_levels', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('bn_name')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_training_course_levels');
    }
};
```

- [ ] **Step 2: Create the model**

```bash
php artisan make:model TeacherTrainingCourseLevel --no-interaction
```

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TeacherTrainingCourseLevel extends Model
{
    protected $fillable = ['code', 'name', 'bn_name', 'sort_order'];
}
```

- [ ] **Step 3: Create the seeder and wire it into `DatabaseSeeder`**

```bash
php artisan make:seeder TeacherTrainingCourseLevelSeeder --no-interaction
```

```php
<?php

namespace Database\Seeders;

use App\Models\TeacherTrainingCourseLevel;
use Illuminate\Database\Seeder;

class TeacherTrainingCourseLevelSeeder extends Seeder
{
    public function run(): void
    {
        $levels = [
            ['code' => 'primary', 'name' => 'Primary', 'bn_name' => 'প্রাথমিক', 'sort_order' => 1],
            ['code' => 'secondary', 'name' => 'Secondary', 'bn_name' => 'মাধ্যমিক', 'sort_order' => 2],
            ['code' => 'higher_secondary', 'name' => 'Higher Secondary', 'bn_name' => 'উচ্চ মাধ্যমিক', 'sort_order' => 3],
            ['code' => 'college', 'name' => 'College', 'bn_name' => 'কলেজ', 'sort_order' => 4],
        ];

        foreach ($levels as $level) {
            TeacherTrainingCourseLevel::updateOrCreate(['code' => $level['code']], $level);
        }
    }
}
```

In `backend/database/seeders/DatabaseSeeder.php`, add `$this->call(TeacherTrainingCourseLevelSeeder::class);` alongside the other `$this->call(...)` lines (same file/pattern as `RoleSeeder`/`PermissionSeeder`).

- [ ] **Step 4: Create the controller and route**

```bash
php artisan make:controller Api/V1/TeacherTrainingCourseLevelController --no-interaction
```

```php
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\TeacherTrainingCourseLevel;
use Illuminate\Http\JsonResponse;

class TeacherTrainingCourseLevelController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => TeacherTrainingCourseLevel::orderBy('sort_order')->get(),
        ]);
    }
}
```

In `backend/routes/api.php`, inside the existing `Route::middleware('auth:sanctum')->group(function () { ... })` block, add:

```php
Route::get('/teacher-training/course-levels', [TeacherTrainingCourseLevelController::class, 'index']);
```

(Add `use App\Http\Controllers\Api\V1\TeacherTrainingCourseLevelController;` to the top `use` block if controllers there aren't fully-qualified inline — check the file's existing style for other `Api\V1` controllers and match it.)

- [ ] **Step 5: Write the failing test**

```bash
php artisan make:test --phpunit TeacherTrainingCourseLevelControllerTest --no-interaction
```

```php
<?php

namespace Tests\Feature;

use App\Models\TeacherTrainingCourseLevel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class TeacherTrainingCourseLevelControllerTest extends TestCase
{
    use CreatesAuthorizedActors;
    use RefreshDatabase;

    public function test_index_lists_seeded_levels_in_sort_order(): void
    {
        TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary', 'sort_order' => 2]);
        TeacherTrainingCourseLevel::create(['code' => 'primary', 'name' => 'Primary', 'sort_order' => 1]);

        $actor = $this->actorWithNoPermissions();

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/v1/teacher-training/course-levels')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'primary')
            ->assertJsonPath('data.1.code', 'secondary');
    }

    public function test_index_requires_authentication(): void
    {
        $this->getJson('/api/v1/teacher-training/course-levels')->assertUnauthorized();
    }
}
```

- [ ] **Step 6: Run the test to verify it fails**

Run: `php artisan test --filter=TeacherTrainingCourseLevelControllerTest --compact`
Expected: FAIL (table/route/controller don't exist yet) — confirms the test actually exercises new code once Steps 1–4 land; if running this after Steps 1–4 are already in place, instead run `php artisan migrate --env=testing` is unnecessary (RefreshDatabase handles it) and the test should already pass — in that case treat Step 6 as the "run it once with no prior passing state" sanity check and proceed straight to Step 7.

- [ ] **Step 7: Run migrations and the test to verify it passes**

Run: `php artisan test --filter=TeacherTrainingCourseLevelControllerTest --compact`
Expected: PASS

- [ ] **Step 8: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add -A
git commit -m "Add teacher_training_course_levels reference table and index endpoint"
```

---

### Task 2: Courses

**Files:**
- Create: `backend/database/migrations/2026_11_29_100100_create_teacher_training_courses_table.php`
- Create: `backend/app/Models/TeacherTrainingCourse.php`
- Test: `backend/tests/Unit/TeacherTrainingCourseTest.php`

**Interfaces:**
- Consumes: `TeacherTrainingCourseLevel` (Task 1).
- Produces: `TeacherTrainingCourse` model (`id`, `teacher_training_course_level_id`, `title`, `bn_title`, `description`, `bn_description`, `status`, `published_at`), relation `level(): BelongsTo`. Later tasks add `videos()`, `exam()`, `assignments()`, `completions()`, and `isContentCompleteFor()` directly onto this class — this task creates the class, later tasks extend it in place (same file).

- [ ] **Step 1: Write the failing test**

```bash
php artisan make:test --phpunit TeacherTrainingCourseTest --unit --no-interaction
```

```php
<?php

namespace Tests\Unit;

use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTrainingCourseTest extends TestCase
{
    use RefreshDatabase;

    public function test_course_belongs_to_a_level_and_defaults_to_draft(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);

        $course = TeacherTrainingCourse::create([
            'teacher_training_course_level_id' => $level->id,
            'title' => 'Classroom Management Basics',
        ]);

        $this->assertSame('draft', $course->status);
        $this->assertSame($level->id, $course->level->id);
    }

    public function test_course_records_the_authenticated_creator(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $actor = User::factory()->create();
        $this->actingAs($actor, 'sanctum');

        $course = TeacherTrainingCourse::create([
            'teacher_training_course_level_id' => $level->id,
            'title' => 'Classroom Management Basics',
        ]);

        $this->assertSame($actor->id, $course->created_by_id);
        $this->assertSame(User::class, $course->created_by_type);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=TeacherTrainingCourseTest --compact`
Expected: FAIL with a "table teacher_training_courses doesn't exist" / class-not-found error.

- [ ] **Step 3: Create the migration and model**

```bash
php artisan make:migration create_teacher_training_courses_table --no-interaction
php artisan make:model TeacherTrainingCourse --no-interaction
```

Migration body:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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
            $table->string('status')->default('draft');
            $table->timestamp('published_at')->nullable();

            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_training_courses');
    }
};
```

Model body:

```php
<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class TeacherTrainingCourse extends Model
{
    use Auditable, SoftDeletes;

    protected $attributes = [
        'status' => 'draft',
    ];

    protected $fillable = [
        'teacher_training_course_level_id', 'title', 'bn_title', 'description',
        'bn_description', 'status', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
        ];
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingCourseLevel::class, 'teacher_training_course_level_id');
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=TeacherTrainingCourseTest --compact`
Expected: PASS

- [ ] **Step 5: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add -A
git commit -m "Add teacher_training_courses table and model"
```

---

### Task 3: Videos

**Files:**
- Create: `backend/database/migrations/2026_11_29_100200_create_teacher_training_videos_table.php`
- Create: `backend/app/Models/TeacherTrainingVideo.php`
- Modify: `backend/app/Models/TeacherTrainingCourse.php` (add `videos()` relation)
- Modify: `backend/config/content.php` (add `video_disk` and `max_video_size_kb` keys, mirroring `pdf_disk`/`max_pdf_size_kb`)
- Test: `backend/tests/Unit/TeacherTrainingVideoTest.php`

**Interfaces:**
- Consumes: `TeacherTrainingCourse` (Task 2).
- Produces: `TeacherTrainingVideo` model (`id`, `teacher_training_course_id`, `source_type`, `youtube_video_id`, `stored_path`, `disk`, `mime_type`, `size_bytes`, `title`, `bn_title`, `description`, `duration_seconds`, `completion_threshold_percent`, `order_index`, `is_enabled`), relation `course(): BelongsTo`. `TeacherTrainingCourse::videos(): HasMany` ordered by `order_index`.

- [ ] **Step 1: Write the failing test**

```bash
php artisan make:test --phpunit TeacherTrainingVideoTest --unit --no-interaction
```

```php
<?php

namespace Tests\Unit;

use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingVideo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTrainingVideoTest extends TestCase
{
    use RefreshDatabase;

    private TeacherTrainingCourse $course;

    protected function setUp(): void
    {
        parent::setUp();
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $this->course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
    }

    public function test_youtube_video_belongs_to_course_and_defaults(): void
    {
        $video = TeacherTrainingVideo::create([
            'teacher_training_course_id' => $this->course->id,
            'source_type' => 'youtube',
            'youtube_video_id' => 'dQw4w9WgXcQ',
            'title' => 'Intro',
        ]);

        $this->assertSame($this->course->id, $video->course->id);
        $this->assertSame(90, $video->completion_threshold_percent);
        $this->assertTrue($video->is_enabled);
    }

    public function test_course_lists_videos_ordered_by_order_index(): void
    {
        TeacherTrainingVideo::create(['teacher_training_course_id' => $this->course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'a', 'title' => 'Second', 'order_index' => 2]);
        TeacherTrainingVideo::create(['teacher_training_course_id' => $this->course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'b', 'title' => 'First', 'order_index' => 1]);

        $this->assertSame(['First', 'Second'], $this->course->videos->pluck('title')->all());
    }

    public function test_uploaded_video_stores_file_columns(): void
    {
        $video = TeacherTrainingVideo::create([
            'teacher_training_course_id' => $this->course->id,
            'source_type' => 'upload',
            'stored_path' => 'teacher-training-videos/1/abc.mp4',
            'disk' => 'local',
            'mime_type' => 'video/mp4',
            'size_bytes' => 123456,
            'title' => 'Uploaded lesson',
        ]);

        $this->assertSame('upload', $video->source_type);
        $this->assertSame(123456, $video->size_bytes);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=TeacherTrainingVideoTest --compact`
Expected: FAIL (table/class don't exist).

- [ ] **Step 3: Create the migration and model, wire the `videos()` relation, add config keys**

```bash
php artisan make:migration create_teacher_training_videos_table --no-interaction
php artisan make:model TeacherTrainingVideo --no-interaction
```

Migration body:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_training_videos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('created_by_id')->nullable();
            $table->string('created_by_type')->nullable();
            $table->unsignedBigInteger('updated_by_id')->nullable();
            $table->string('updated_by_type')->nullable();

            $table->foreignId('teacher_training_course_id')->constrained('teacher_training_courses')->cascadeOnDelete();
            $table->string('source_type');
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
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_training_videos');
    }
};
```

Model body:

```php
<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class TeacherTrainingVideo extends Model
{
    use Auditable, SoftDeletes;

    protected $attributes = [
        'completion_threshold_percent' => 90,
        'order_index' => 0,
        'is_enabled' => true,
    ];

    protected $fillable = [
        'teacher_training_course_id', 'source_type', 'youtube_video_id', 'stored_path',
        'disk', 'mime_type', 'size_bytes', 'title', 'bn_title', 'description',
        'duration_seconds', 'completion_threshold_percent', 'order_index', 'is_enabled',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingCourse::class, 'teacher_training_course_id');
    }
}
```

In `backend/app/Models/TeacherTrainingCourse.php`, add (with the `HasMany` import):

```php
public function videos(): \Illuminate\Database\Eloquent\Relations\HasMany
{
    return $this->hasMany(TeacherTrainingVideo::class, 'teacher_training_course_id')->orderBy('order_index');
}
```

In `backend/config/content.php`, add alongside the existing `pdf_disk`/`max_pdf_size_kb` keys:

```php
'video_disk' => env('CONTENT_VIDEO_DISK', 'local'),
'max_video_size_kb' => (int) env('MAX_VIDEO_SIZE_KB', 512000),
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=TeacherTrainingVideoTest --compact`
Expected: PASS

- [ ] **Step 5: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add -A
git commit -m "Add teacher_training_videos table, model, and course videos() relation"
```

---

### Task 4: Materials

**Files:**
- Create: `backend/database/migrations/2026_11_29_100300_create_teacher_training_materials_table.php`
- Create: `backend/app/Models/TeacherTrainingMaterial.php`
- Modify: `backend/app/Models/TeacherTrainingVideo.php` (add `materials()` relation)
- Test: `backend/tests/Unit/TeacherTrainingMaterialTest.php`

**Interfaces:**
- Consumes: `TeacherTrainingVideo` (Task 3).
- Produces: `TeacherTrainingMaterial` model (`id`, `teacher_training_video_id`, `type`, `title`, `original_filename`, `stored_path`, `disk`, `mime_type`, `size_bytes`, `order_index`), relation `video(): BelongsTo`. `TeacherTrainingVideo::materials(): HasMany` ordered by `order_index`.

- [ ] **Step 1: Write the failing test**

```bash
php artisan make:test --phpunit TeacherTrainingMaterialTest --unit --no-interaction
```

```php
<?php

namespace Tests\Unit;

use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingMaterial;
use App\Models\TeacherTrainingVideo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTrainingMaterialTest extends TestCase
{
    use RefreshDatabase;

    public function test_material_belongs_to_video_and_video_lists_materials(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $video = TeacherTrainingVideo::create(['teacher_training_course_id' => $course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'a', 'title' => 'Intro']);

        $material = TeacherTrainingMaterial::create([
            'teacher_training_video_id' => $video->id,
            'type' => 'pdf',
            'title' => 'Handout',
            'original_filename' => 'handout.pdf',
            'stored_path' => 'teacher-training-materials/1/abc.pdf',
            'disk' => 'local',
            'mime_type' => 'application/pdf',
            'size_bytes' => 2048,
        ]);

        $this->assertSame($video->id, $material->video->id);
        $this->assertSame('Handout', $video->materials->first()->title);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=TeacherTrainingMaterialTest --compact`
Expected: FAIL.

- [ ] **Step 3: Create migration, model, and relation**

```bash
php artisan make:migration create_teacher_training_materials_table --no-interaction
php artisan make:model TeacherTrainingMaterial --no-interaction
```

Migration body:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_training_materials', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('created_by_id')->nullable();
            $table->string('created_by_type')->nullable();
            $table->unsignedBigInteger('updated_by_id')->nullable();
            $table->string('updated_by_type')->nullable();

            $table->foreignId('teacher_training_video_id')->constrained('teacher_training_videos')->cascadeOnDelete();
            $table->string('type');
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
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_training_materials');
    }
};
```

Model body:

```php
<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class TeacherTrainingMaterial extends Model
{
    use Auditable, SoftDeletes;

    protected $attributes = [
        'order_index' => 0,
    ];

    protected $fillable = [
        'teacher_training_video_id', 'type', 'title', 'original_filename',
        'stored_path', 'disk', 'mime_type', 'size_bytes', 'order_index',
    ];

    public function video(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingVideo::class, 'teacher_training_video_id');
    }
}
```

In `backend/app/Models/TeacherTrainingVideo.php`, add:

```php
public function materials(): \Illuminate\Database\Eloquent\Relations\HasMany
{
    return $this->hasMany(TeacherTrainingMaterial::class, 'teacher_training_video_id')->orderBy('order_index');
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=TeacherTrainingMaterialTest --compact`
Expected: PASS

- [ ] **Step 5: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add -A
git commit -m "Add teacher_training_materials table, model, and video materials() relation"
```

---

### Task 5: Assignments + enrollment service

**Files:**
- Create: `backend/database/migrations/2026_11_29_100400_create_teacher_training_assignments_table.php`
- Create: `backend/app/Models/TeacherTrainingAssignment.php`
- Create: `backend/app/Services/TeacherTrainingEnrollmentService.php`
- Modify: `backend/app/Models/TeacherTrainingCourse.php` (add `assignments()` relation)
- Modify: `backend/app/Models/TeacherUser.php` (add `created` model event calling the service)
- Modify: `backend/app/Models/School.php` (add `updated` model event calling the service when `level` changed)
- Test: `backend/tests/Feature/TeacherTrainingEnrollmentServiceTest.php`

**Interfaces:**
- Consumes: `TeacherTrainingCourse` (Task 2), `TeacherUser`, `School`.
- Produces: `TeacherTrainingAssignment` model (`id`, `teacher_training_course_id`, `teacher_user_id`, `assigned_at`). `TeacherTrainingEnrollmentService::syncForCourse(TeacherTrainingCourse $course): void` and `::syncForTeacher(TeacherUser $teacher): void` — both used directly by Task 12's `publish()` action and by the model-event wiring here.

- [ ] **Step 1: Write the failing test**

```bash
php artisan make:test --phpunit TeacherTrainingEnrollmentServiceTest --no-interaction
```

```php
<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\School;
use App\Models\TeacherTrainingAssignment;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherUser;
use App\Services\TeacherTrainingEnrollmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTrainingEnrollmentServiceTest extends TestCase
{
    use RefreshDatabase;

    private function makeSchool(string $level): School
    {
        return School::create(['name' => 'School '.$level, 'level' => $level]);
    }

    private function makeTeacher(School $school): TeacherUser
    {
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);

        return TeacherUser::factory()->create(['role_id' => $role->id, 'school_id' => $school->id]);
    }

    public function test_sync_for_course_enrolls_every_teacher_at_the_matching_level_only(): void
    {
        $secondaryLevel = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        TeacherTrainingCourseLevel::create(['code' => 'primary', 'name' => 'Primary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $secondaryLevel->id, 'title' => 'Course', 'status' => 'published']);

        $secondaryTeacher = $this->makeTeacher($this->makeSchool('secondary'));
        $primaryTeacher = $this->makeTeacher($this->makeSchool('primary'));

        app(TeacherTrainingEnrollmentService::class)->syncForCourse($course);

        $this->assertDatabaseHas('teacher_training_assignments', [
            'teacher_training_course_id' => $course->id,
            'teacher_user_id' => $secondaryTeacher->id,
        ]);
        $this->assertDatabaseMissing('teacher_training_assignments', [
            'teacher_training_course_id' => $course->id,
            'teacher_user_id' => $primaryTeacher->id,
        ]);
    }

    public function test_sync_for_course_is_additive_and_idempotent(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course', 'status' => 'published']);
        $teacher = $this->makeTeacher($this->makeSchool('secondary'));

        $service = app(TeacherTrainingEnrollmentService::class);
        $service->syncForCourse($course);
        $service->syncForCourse($course);

        $this->assertSame(1, TeacherTrainingAssignment::where('teacher_training_course_id', $course->id)
            ->where('teacher_user_id', $teacher->id)->count());
    }

    public function test_sync_for_teacher_enrolls_into_every_published_course_at_their_level(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $publishedCourse = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Published', 'status' => 'published']);
        $draftCourse = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Draft', 'status' => 'draft']);
        $teacher = $this->makeTeacher($this->makeSchool('secondary'));

        app(TeacherTrainingEnrollmentService::class)->syncForTeacher($teacher);

        $this->assertDatabaseHas('teacher_training_assignments', [
            'teacher_training_course_id' => $publishedCourse->id,
            'teacher_user_id' => $teacher->id,
        ]);
        $this->assertDatabaseMissing('teacher_training_assignments', [
            'teacher_training_course_id' => $draftCourse->id,
            'teacher_user_id' => $teacher->id,
        ]);
    }

    public function test_assignment_is_never_removed_when_teacher_school_level_changes(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course', 'status' => 'published']);
        $school = $this->makeSchool('secondary');
        $teacher = $this->makeTeacher($school);

        app(TeacherTrainingEnrollmentService::class)->syncForCourse($course);
        $school->update(['level' => 'primary']);
        app(TeacherTrainingEnrollmentService::class)->syncForTeacher($teacher->refresh());

        $this->assertDatabaseHas('teacher_training_assignments', [
            'teacher_training_course_id' => $course->id,
            'teacher_user_id' => $teacher->id,
        ]);
    }

    public function test_creating_a_teacher_triggers_automatic_enrollment(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course', 'status' => 'published']);
        $school = $this->makeSchool('secondary');

        $teacher = $this->makeTeacher($school);

        $this->assertDatabaseHas('teacher_training_assignments', [
            'teacher_training_course_id' => $course->id,
            'teacher_user_id' => $teacher->id,
        ]);
    }

    public function test_changing_a_schools_level_triggers_automatic_enrollment_for_its_teachers(): void
    {
        $primaryLevel = TeacherTrainingCourseLevel::create(['code' => 'primary', 'name' => 'Primary']);
        $secondaryLevel = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $secondaryCourse = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $secondaryLevel->id, 'title' => 'Secondary course', 'status' => 'published']);
        TeacherTrainingCourseLevel::class;

        $school = $this->makeSchool('primary');
        $teacher = $this->makeTeacher($school);

        $this->assertDatabaseMissing('teacher_training_assignments', [
            'teacher_training_course_id' => $secondaryCourse->id,
            'teacher_user_id' => $teacher->id,
        ]);

        $school->update(['level' => 'secondary']);

        $this->assertDatabaseHas('teacher_training_assignments', [
            'teacher_training_course_id' => $secondaryCourse->id,
            'teacher_user_id' => $teacher->id,
        ]);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=TeacherTrainingEnrollmentServiceTest --compact`
Expected: FAIL (table/service/event wiring don't exist).

- [ ] **Step 3: Create the migration, model, service, and relation**

```bash
php artisan make:migration create_teacher_training_assignments_table --no-interaction
php artisan make:model TeacherTrainingAssignment --no-interaction
```

Migration body:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_training_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_training_course_id')->constrained('teacher_training_courses')->cascadeOnDelete();
            $table->foreignId('teacher_user_id')->constrained('teacher_users')->cascadeOnDelete();
            $table->timestamp('assigned_at');
            $table->timestamps();

            $table->unique(['teacher_training_course_id', 'teacher_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_training_assignments');
    }
};
```

Model body:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherTrainingAssignment extends Model
{
    protected $fillable = ['teacher_training_course_id', 'teacher_user_id', 'assigned_at'];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingCourse::class, 'teacher_training_course_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(TeacherUser::class, 'teacher_user_id');
    }
}
```

Create `backend/app/Services/TeacherTrainingEnrollmentService.php` (create the `Services` directory if it doesn't already exist):

```php
<?php

namespace App\Services;

use App\Models\TeacherTrainingAssignment;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherUser;

/**
 * The single place "which teachers are eligible for which published
 * course" is decided. Additive-only: a teacher's school level changing
 * away from a course's level never removes an existing assignment or
 * any history built on top of it.
 */
class TeacherTrainingEnrollmentService
{
    public function syncForCourse(TeacherTrainingCourse $course): void
    {
        if ($course->status !== 'published') {
            return;
        }

        $teacherIds = TeacherUser::query()
            ->whereHas('school', fn ($query) => $query->where('level', $course->level->code))
            ->pluck('id');

        foreach ($teacherIds as $teacherId) {
            TeacherTrainingAssignment::firstOrCreate(
                ['teacher_training_course_id' => $course->id, 'teacher_user_id' => $teacherId],
                ['assigned_at' => now()]
            );
        }
    }

    public function syncForTeacher(TeacherUser $teacher): void
    {
        $teacher->loadMissing('school');

        if (! $teacher->school) {
            return;
        }

        $courseIds = TeacherTrainingCourse::query()
            ->where('status', 'published')
            ->whereHas('level', fn ($query) => $query->where('code', $teacher->school->level))
            ->pluck('id');

        foreach ($courseIds as $courseId) {
            TeacherTrainingAssignment::firstOrCreate(
                ['teacher_training_course_id' => $courseId, 'teacher_user_id' => $teacher->id],
                ['assigned_at' => now()]
            );
        }
    }
}
```

In `backend/app/Models/TeacherTrainingCourse.php`, add:

```php
public function assignments(): \Illuminate\Database\Eloquent\Relations\HasMany
{
    return $this->hasMany(TeacherTrainingAssignment::class, 'teacher_training_course_id');
}
```

In `backend/app/Models/TeacherUser.php`, add a boot hook (find the existing `protected static function boot` or add one; if `TeacherUser` has no boot method yet, add this):

```php
protected static function booted(): void
{
    static::created(function (TeacherUser $teacher) {
        app(\App\Services\TeacherTrainingEnrollmentService::class)->syncForTeacher($teacher);
    });
}
```

In `backend/app/Models/School.php`, add (or extend an existing `booted()`):

```php
protected static function booted(): void
{
    static::updated(function (School $school) {
        if ($school->wasChanged('level')) {
            \App\Models\TeacherUser::where('school_id', $school->id)
                ->each(fn (\App\Models\TeacherUser $teacher) => app(\App\Services\TeacherTrainingEnrollmentService::class)->syncForTeacher($teacher));
        }
    });
}
```

(If `School.php` already defines a `booted()` method, merge this `static::updated(...)` call into it rather than adding a second method.)

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=TeacherTrainingEnrollmentServiceTest --compact`
Expected: PASS

- [ ] **Step 5: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add -A
git commit -m "Add teacher_training_assignments table and automatic enrollment service"
```

---

### Task 6: Video progress + course content-completeness check

**Files:**
- Create: `backend/database/migrations/2026_11_29_100500_create_teacher_training_video_progress_table.php`
- Create: `backend/app/Models/TeacherTrainingVideoProgress.php`
- Modify: `backend/app/Models/TeacherTrainingCourse.php` (add `isContentCompleteFor(TeacherUser $teacher): bool`)
- Test: `backend/tests/Unit/TeacherTrainingCourseContentCompletionTest.php`

**Interfaces:**
- Consumes: `TeacherTrainingVideo` (Task 3), `TeacherTrainingCourse` (Task 2).
- Produces: `TeacherTrainingVideoProgress` model (`id`, `teacher_training_video_id`, `teacher_user_id`, `status`, `max_position_seconds`, `started_at`, `completed_at`). `TeacherTrainingCourse::isContentCompleteFor(TeacherUser $teacher): bool` — used by Task 7's `isTakeableBy()` and Task 10's completion service.

- [ ] **Step 1: Write the failing test**

```bash
php artisan make:test --phpunit TeacherTrainingCourseContentCompletionTest --unit --no-interaction
```

```php
<?php

namespace Tests\Unit;

use App\Models\Role;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingVideo;
use App\Models\TeacherTrainingVideoProgress;
use App\Models\TeacherUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTrainingCourseContentCompletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_course_is_not_complete_until_every_enabled_video_is_completed_for_the_teacher(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $videoOne = TeacherTrainingVideo::create(['teacher_training_course_id' => $course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'a', 'title' => 'One']);
        $videoTwo = TeacherTrainingVideo::create(['teacher_training_course_id' => $course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'b', 'title' => 'Two']);
        $disabledVideo = TeacherTrainingVideo::create(['teacher_training_course_id' => $course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'c', 'title' => 'Disabled', 'is_enabled' => false]);

        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);

        $this->assertFalse($course->isContentCompleteFor($teacher));

        TeacherTrainingVideoProgress::create(['teacher_training_video_id' => $videoOne->id, 'teacher_user_id' => $teacher->id, 'status' => 'completed', 'completed_at' => now()]);
        $this->assertFalse($course->isContentCompleteFor($teacher));

        TeacherTrainingVideoProgress::create(['teacher_training_video_id' => $videoTwo->id, 'teacher_user_id' => $teacher->id, 'status' => 'completed', 'completed_at' => now()]);
        $this->assertTrue($course->isContentCompleteFor($teacher));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=TeacherTrainingCourseContentCompletionTest --compact`
Expected: FAIL.

- [ ] **Step 3: Create the migration, model, and `isContentCompleteFor()`**

```bash
php artisan make:migration create_teacher_training_video_progress_table --no-interaction
php artisan make:model TeacherTrainingVideoProgress --no-interaction
```

Migration body:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_training_video_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_training_video_id')->constrained('teacher_training_videos')->cascadeOnDelete();
            $table->foreignId('teacher_user_id')->constrained('teacher_users')->cascadeOnDelete();
            $table->string('status')->default('not_started');
            $table->unsignedInteger('max_position_seconds')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['teacher_training_video_id', 'teacher_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_training_video_progress');
    }
};
```

Model body:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherTrainingVideoProgress extends Model
{
    protected $attributes = [
        'status' => 'not_started',
        'max_position_seconds' => 0,
    ];

    protected $fillable = [
        'teacher_training_video_id', 'teacher_user_id', 'status',
        'max_position_seconds', 'started_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingVideo::class, 'teacher_training_video_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(TeacherUser::class, 'teacher_user_id');
    }
}
```

In `backend/app/Models/TeacherTrainingCourse.php`, add:

```php
public function isContentCompleteFor(TeacherUser $teacher): bool
{
    $enabledVideoIds = $this->videos()->where('is_enabled', true)->pluck('id');

    if ($enabledVideoIds->isEmpty()) {
        return true;
    }

    $completedCount = TeacherTrainingVideoProgress::query()
        ->where('teacher_user_id', $teacher->id)
        ->whereIn('teacher_training_video_id', $enabledVideoIds)
        ->where('status', 'completed')
        ->count();

    return $completedCount === $enabledVideoIds->count();
}
```

(Add `use App\Models\TeacherTrainingVideoProgress;` to the top of the file if the class isn't already imported there.)

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=TeacherTrainingCourseContentCompletionTest --compact`
Expected: PASS

- [ ] **Step 5: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add -A
git commit -m "Add teacher_training_video_progress table and course content-completeness check"
```

---

### Task 7: Exam config

**Files:**
- Create: `backend/database/migrations/2026_11_29_100600_create_teacher_training_exams_table.php`
- Create: `backend/app/Models/TeacherTrainingExam.php`
- Modify: `backend/app/Models/TeacherTrainingCourse.php` (add `exam()` relation)
- Test: `backend/tests/Unit/TeacherTrainingExamTest.php`

**Interfaces:**
- Consumes: `TeacherTrainingCourse` (Task 2), `TeacherTrainingCourse::isContentCompleteFor()` (Task 6).
- Produces: `TeacherTrainingExam` model (`id`, `teacher_training_course_id`, `pass_mark_percent`, `time_limit_minutes`, `max_attempts`, `status`), `isTakeableBy(TeacherUser $teacher): bool` — used by Task 20's attempt-start endpoint.

- [ ] **Step 1: Write the failing test**

```bash
php artisan make:test --phpunit TeacherTrainingExamTest --unit --no-interaction
```

```php
<?php

namespace Tests\Unit;

use App\Models\Role;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingExam;
use App\Models\TeacherTrainingExamAttempt;
use App\Models\TeacherUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTrainingExamTest extends TestCase
{
    use RefreshDatabase;

    private function makeCourseAndExam(array $examAttributes = []): array
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $exam = TeacherTrainingExam::create(array_merge([
            'teacher_training_course_id' => $course->id,
            'pass_mark_percent' => 60,
            'status' => 'published',
        ], $examAttributes));

        return [$course, $exam];
    }

    public function test_exam_is_not_takeable_when_not_published(): void
    {
        [$course, $exam] = $this->makeCourseAndExam(['status' => 'draft']);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);

        $this->assertFalse($exam->isTakeableBy($teacher));
    }

    public function test_exam_is_not_takeable_until_course_content_is_complete(): void
    {
        [$course, $exam] = $this->makeCourseAndExam();
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);

        // No videos on the course at all -> content is trivially complete.
        $this->assertTrue($exam->isTakeableBy($teacher));
    }

    public function test_exam_is_not_takeable_once_max_attempts_reached(): void
    {
        [$course, $exam] = $this->makeCourseAndExam(['max_attempts' => 1]);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);

        TeacherTrainingExamAttempt::create([
            'teacher_training_exam_id' => $exam->id,
            'teacher_user_id' => $teacher->id,
            'attempt_number' => 1,
            'status' => 'submitted',
            'started_at' => now(),
            'submitted_at' => now(),
        ]);

        $this->assertFalse($exam->isTakeableBy($teacher));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=TeacherTrainingExamTest --compact`
Expected: FAIL — note this test also references `TeacherTrainingExamAttempt`, which Task 9 creates; for this task, stub just enough to compile: create the `teacher_training_exams` table/model/relation now, and expect the `max_attempts` test to keep failing (table doesn't exist yet) until Task 9 lands. Run only the first two test methods in isolation to validate this task in order:

Run: `php artisan test --filter=test_exam_is_not_takeable_when_not_published --compact`
Run: `php artisan test --filter=test_exam_is_not_takeable_until_course_content_is_complete --compact`
Expected: both FAIL before Step 3, PASS after.

- [ ] **Step 3: Create the migration, model, relation, and `isTakeableBy()`**

```bash
php artisan make:migration create_teacher_training_exams_table --no-interaction
php artisan make:model TeacherTrainingExam --no-interaction
```

Migration body:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_training_exams', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('created_by_id')->nullable();
            $table->string('created_by_type')->nullable();
            $table->unsignedBigInteger('updated_by_id')->nullable();
            $table->string('updated_by_type')->nullable();

            $table->foreignId('teacher_training_course_id')->unique()->constrained('teacher_training_courses')->cascadeOnDelete();
            $table->unsignedTinyInteger('pass_mark_percent')->default(60);
            $table->unsignedSmallInteger('time_limit_minutes')->nullable();
            $table->unsignedTinyInteger('max_attempts')->nullable();
            $table->string('status')->default('draft');

            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_training_exams');
    }
};
```

Model body (the `attempts()` relation below forward-references `TeacherTrainingExamAttempt`, created in Task 9 — this is fine since PHP resolves the class name lazily at call time, not at class-definition time):

```php
<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TeacherTrainingExam extends Model
{
    use Auditable, SoftDeletes;

    protected $attributes = [
        'pass_mark_percent' => 60,
        'status' => 'draft',
    ];

    protected $fillable = [
        'teacher_training_course_id', 'pass_mark_percent', 'time_limit_minutes',
        'max_attempts', 'status',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingCourse::class, 'teacher_training_course_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(TeacherTrainingExamAttempt::class, 'teacher_training_exam_id');
    }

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
}
```

In `backend/app/Models/TeacherTrainingCourse.php`, add:

```php
public function exam(): \Illuminate\Database\Eloquent\Relations\HasOne
{
    return $this->hasOne(TeacherTrainingExam::class, 'teacher_training_course_id');
}
```

- [ ] **Step 4: Run the first two test methods to verify they pass**

Run: `php artisan test --filter=TeacherTrainingExamTest --compact`
Expected: `test_exam_is_not_takeable_when_not_published` and `test_exam_is_not_takeable_until_course_content_is_complete` PASS; `test_exam_is_not_takeable_once_max_attempts_reached` still FAILS (expected — `TeacherTrainingExamAttempt` doesn't exist until Task 9). This is an accepted, temporary red test within this task; Task 9 turns it green.

- [ ] **Step 5: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add -A
git commit -m "Add teacher_training_exams table, model, and isTakeableBy() gate"
```

---

### Task 8: Exam questions + options

**Files:**
- Create: `backend/database/migrations/2026_11_29_100700_create_teacher_training_exam_questions_table.php`
- Create: `backend/database/migrations/2026_11_29_100800_create_teacher_training_exam_options_table.php`
- Create: `backend/app/Models/TeacherTrainingExamQuestion.php`
- Create: `backend/app/Models/TeacherTrainingExamOption.php`
- Modify: `backend/app/Models/TeacherTrainingExam.php` (add `questions()` relation)
- Test: `backend/tests/Unit/TeacherTrainingExamQuestionTest.php`

**Interfaces:**
- Consumes: `TeacherTrainingExam` (Task 7).
- Produces: `TeacherTrainingExamQuestion` (`id`, `teacher_training_exam_id`, `question_text`, `bn_question_text`, `marks`, `order_index`), relation `options(): HasMany` ordered by `order_index`. `TeacherTrainingExamOption` (`id`, `teacher_training_exam_question_id`, `option_text`, `bn_option_text`, `is_correct`, `order_index`).

- [ ] **Step 1: Write the failing test**

```bash
php artisan make:test --phpunit TeacherTrainingExamQuestionTest --unit --no-interaction
```

```php
<?php

namespace Tests\Unit;

use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingExam;
use App\Models\TeacherTrainingExamOption;
use App\Models\TeacherTrainingExamQuestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTrainingExamQuestionTest extends TestCase
{
    use RefreshDatabase;

    public function test_question_belongs_to_exam_and_lists_its_options_in_order(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id]);

        $question = TeacherTrainingExamQuestion::create([
            'teacher_training_exam_id' => $exam->id,
            'question_text' => 'What is 2+2?',
            'marks' => 1,
        ]);
        TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $question->id, 'option_text' => '4', 'is_correct' => true, 'order_index' => 2]);
        TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $question->id, 'option_text' => '3', 'is_correct' => false, 'order_index' => 1]);

        $this->assertSame($exam->id, $question->exam->id);
        $this->assertSame(['3', '4'], $question->options->pluck('option_text')->all());
        $this->assertTrue($exam->questions->first()->options->firstWhere('is_correct', true)->option_text === '4');
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=TeacherTrainingExamQuestionTest --compact`
Expected: FAIL.

- [ ] **Step 3: Create migrations, models, and the `questions()` relation**

```bash
php artisan make:migration create_teacher_training_exam_questions_table --no-interaction
php artisan make:migration create_teacher_training_exam_options_table --no-interaction
php artisan make:model TeacherTrainingExamQuestion --no-interaction
php artisan make:model TeacherTrainingExamOption --no-interaction
```

`teacher_training_exam_questions` migration body:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_training_exam_questions');
    }
};
```

`teacher_training_exam_options` migration body:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_training_exam_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_training_exam_question_id')->constrained('teacher_training_exam_questions')->cascadeOnDelete();
            $table->string('option_text');
            $table->string('bn_option_text')->nullable();
            $table->boolean('is_correct')->default(false);
            $table->unsignedSmallInteger('order_index')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_training_exam_options');
    }
};
```

`TeacherTrainingExamQuestion` model:

```php
<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TeacherTrainingExamQuestion extends Model
{
    use Auditable, SoftDeletes;

    protected $attributes = [
        'marks' => 1,
        'order_index' => 0,
    ];

    protected $fillable = [
        'teacher_training_exam_id', 'question_text', 'bn_question_text', 'marks', 'order_index',
    ];

    public function exam(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingExam::class, 'teacher_training_exam_id');
    }

    public function options(): HasMany
    {
        return $this->hasMany(TeacherTrainingExamOption::class, 'teacher_training_exam_question_id')->orderBy('order_index');
    }
}
```

`TeacherTrainingExamOption` model:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherTrainingExamOption extends Model
{
    protected $attributes = [
        'is_correct' => false,
        'order_index' => 0,
    ];

    protected $fillable = [
        'teacher_training_exam_question_id', 'option_text', 'bn_option_text', 'is_correct', 'order_index',
    ];

    protected function casts(): array
    {
        return [
            'is_correct' => 'boolean',
        ];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingExamQuestion::class, 'teacher_training_exam_question_id');
    }
}
```

In `backend/app/Models/TeacherTrainingExam.php`, add:

```php
public function questions(): HasMany
{
    return $this->hasMany(TeacherTrainingExamQuestion::class, 'teacher_training_exam_id')->orderBy('order_index');
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=TeacherTrainingExamQuestionTest --compact`
Expected: PASS

- [ ] **Step 5: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add -A
git commit -m "Add teacher_training_exam_questions and teacher_training_exam_options tables/models"
```

---

### Task 9: Exam attempts, grading, and finalize()

**Files:**
- Create: `backend/database/migrations/2026_11_29_100900_create_teacher_training_exam_attempts_table.php`
- Create: `backend/database/migrations/2026_11_29_101000_create_teacher_training_exam_attempt_questions_table.php`
- Create: `backend/database/migrations/2026_11_29_101100_create_teacher_training_exam_attempt_answers_table.php`
- Create: `backend/app/Models/TeacherTrainingExamAttempt.php`
- Create: `backend/app/Models/TeacherTrainingExamAttemptQuestion.php`
- Create: `backend/app/Models/TeacherTrainingExamAttemptAnswer.php`
- Create: `backend/app/Support/TeacherTrainingExamGrading.php`
- Test: `backend/tests/Unit/TeacherTrainingExamGradingTest.php`
- Test: `backend/tests/Unit/TeacherTrainingExamAttemptTest.php`

**Interfaces:**
- Consumes: `TeacherTrainingExam`/`TeacherTrainingExamQuestion`/`TeacherTrainingExamOption` (Tasks 7–8).
- Produces: `TeacherTrainingExamAttempt` model with `exam(): BelongsTo`, `teacher(): BelongsTo`, `attemptQuestions(): HasMany`, `answers(): HasMany`, `finalize(?Carbon $at = null): void`, `finalizeIfExpired(): bool` — used by Task 20's `submit()`/`start()` actions and Task 10's completion service. `TeacherTrainingExamGrading::isCorrect(TeacherTrainingExamQuestion $question, array $selectedOptionIds): bool`.

- [ ] **Step 1: Write the failing grading test**

```bash
php artisan make:test --phpunit TeacherTrainingExamGradingTest --unit --no-interaction
```

```php
<?php

namespace Tests\Unit;

use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingExam;
use App\Models\TeacherTrainingExamOption;
use App\Models\TeacherTrainingExamQuestion;
use App\Support\TeacherTrainingExamGrading;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTrainingExamGradingTest extends TestCase
{
    use RefreshDatabase;

    private function makeQuestion(): TeacherTrainingExamQuestion
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id]);

        return TeacherTrainingExamQuestion::create(['teacher_training_exam_id' => $exam->id, 'question_text' => 'Q']);
    }

    public function test_is_correct_when_selection_exactly_matches_correct_options(): void
    {
        $question = $this->makeQuestion();
        $correct = TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $question->id, 'option_text' => 'A', 'is_correct' => true]);
        TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $question->id, 'option_text' => 'B', 'is_correct' => false]);

        $this->assertTrue(TeacherTrainingExamGrading::isCorrect($question->fresh('options'), [$correct->id]));
    }

    public function test_is_incorrect_when_selection_includes_a_wrong_option(): void
    {
        $question = $this->makeQuestion();
        $correct = TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $question->id, 'option_text' => 'A', 'is_correct' => true]);
        $wrong = TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $question->id, 'option_text' => 'B', 'is_correct' => false]);

        $this->assertFalse(TeacherTrainingExamGrading::isCorrect($question->fresh('options'), [$correct->id, $wrong->id]));
    }

    public function test_is_incorrect_when_nothing_selected(): void
    {
        $question = $this->makeQuestion();
        TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $question->id, 'option_text' => 'A', 'is_correct' => true]);

        $this->assertFalse(TeacherTrainingExamGrading::isCorrect($question->fresh('options'), []));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=TeacherTrainingExamGradingTest --compact`
Expected: FAIL (class doesn't exist).

- [ ] **Step 3: Create `TeacherTrainingExamGrading`**

```bash
mkdir -p app/Support
```

```php
<?php

namespace App\Support;

use App\Models\TeacherTrainingExamQuestion;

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

- [ ] **Step 4: Run grading test to verify it passes**

Run: `php artisan test --filter=TeacherTrainingExamGradingTest --compact`
Expected: PASS

- [ ] **Step 5: Write the failing attempt-lifecycle test**

```bash
php artisan make:test --phpunit TeacherTrainingExamAttemptTest --unit --no-interaction
```

```php
<?php

namespace Tests\Unit;

use App\Models\Role;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingExam;
use App\Models\TeacherTrainingExamAttempt;
use App\Models\TeacherTrainingExamAttemptAnswer;
use App\Models\TeacherTrainingExamAttemptQuestion;
use App\Models\TeacherTrainingExamOption;
use App\Models\TeacherTrainingExamQuestion;
use App\Models\TeacherUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTrainingExamAttemptTest extends TestCase
{
    use RefreshDatabase;

    public function test_finalize_scores_the_attempt_and_sets_passed(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id, 'pass_mark_percent' => 50]);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);

        $questionOne = TeacherTrainingExamQuestion::create(['teacher_training_exam_id' => $exam->id, 'question_text' => 'Q1', 'marks' => 1]);
        $correctOne = TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $questionOne->id, 'option_text' => 'Right', 'is_correct' => true]);
        $questionTwo = TeacherTrainingExamQuestion::create(['teacher_training_exam_id' => $exam->id, 'question_text' => 'Q2', 'marks' => 1]);
        TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $questionTwo->id, 'option_text' => 'Right', 'is_correct' => true]);
        $wrongTwo = TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $questionTwo->id, 'option_text' => 'Wrong', 'is_correct' => false]);

        $attempt = TeacherTrainingExamAttempt::create([
            'teacher_training_exam_id' => $exam->id,
            'teacher_user_id' => $teacher->id,
            'attempt_number' => 1,
            'started_at' => now(),
        ]);
        TeacherTrainingExamAttemptQuestion::create(['teacher_training_exam_attempt_id' => $attempt->id, 'teacher_training_exam_question_id' => $questionOne->id, 'marks' => 1]);
        TeacherTrainingExamAttemptQuestion::create(['teacher_training_exam_attempt_id' => $attempt->id, 'teacher_training_exam_question_id' => $questionTwo->id, 'marks' => 1]);
        TeacherTrainingExamAttemptAnswer::create(['teacher_training_exam_attempt_id' => $attempt->id, 'teacher_training_exam_question_id' => $questionOne->id, 'selected_option_ids' => [$correctOne->id]]);
        TeacherTrainingExamAttemptAnswer::create(['teacher_training_exam_attempt_id' => $attempt->id, 'teacher_training_exam_question_id' => $questionTwo->id, 'selected_option_ids' => [$wrongTwo->id]]);

        $attempt->finalize();
        $attempt->refresh();

        $this->assertSame('submitted', $attempt->status);
        $this->assertSame(1, $attempt->score);
        $this->assertSame(2, $attempt->total_possible_marks);
        $this->assertTrue($attempt->passed);
    }

    public function test_finalize_if_expired_finalizes_only_past_the_time_limit(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id, 'time_limit_minutes' => 10]);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);

        $attempt = TeacherTrainingExamAttempt::create([
            'teacher_training_exam_id' => $exam->id,
            'teacher_user_id' => $teacher->id,
            'attempt_number' => 1,
            'started_at' => now()->subMinutes(5),
        ]);
        $this->assertFalse($attempt->finalizeIfExpired());

        $attempt->update(['started_at' => now()->subMinutes(11)]);
        $this->assertTrue($attempt->finalizeIfExpired());
        $this->assertSame('submitted', $attempt->refresh()->status);
    }
}
```

- [ ] **Step 6: Run test to verify it fails**

Run: `php artisan test --filter=TeacherTrainingExamAttemptTest --compact`
Expected: FAIL (tables/classes don't exist).

- [ ] **Step 7: Create the three migrations and three models**

```bash
php artisan make:migration create_teacher_training_exam_attempts_table --no-interaction
php artisan make:migration create_teacher_training_exam_attempt_questions_table --no-interaction
php artisan make:migration create_teacher_training_exam_attempt_answers_table --no-interaction
php artisan make:model TeacherTrainingExamAttempt --no-interaction
php artisan make:model TeacherTrainingExamAttemptQuestion --no-interaction
php artisan make:model TeacherTrainingExamAttemptAnswer --no-interaction
```

`teacher_training_exam_attempts` migration body:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_training_exam_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_training_exam_id')->constrained('teacher_training_exams')->cascadeOnDelete();
            $table->foreignId('teacher_user_id')->constrained('teacher_users')->cascadeOnDelete();
            $table->unsignedTinyInteger('attempt_number');
            $table->string('status')->default('in_progress');
            $table->dateTime('started_at');
            $table->dateTime('submitted_at')->nullable();
            $table->unsignedSmallInteger('score')->nullable();
            $table->unsignedSmallInteger('total_possible_marks')->nullable();
            $table->boolean('passed')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['teacher_training_exam_id', 'teacher_user_id', 'attempt_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_training_exam_attempts');
    }
};
```

`teacher_training_exam_attempt_questions` migration body:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_training_exam_attempt_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_training_exam_attempt_id')->constrained('teacher_training_exam_attempts')->cascadeOnDelete();
            $table->foreignId('teacher_training_exam_question_id')->constrained('teacher_training_exam_questions')->cascadeOnDelete();
            $table->unsignedSmallInteger('order_index')->default(0);
            $table->unsignedSmallInteger('marks');
            $table->timestamps();

            $table->unique(['teacher_training_exam_attempt_id', 'teacher_training_exam_question_id'], 'tt_attempt_question_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_training_exam_attempt_questions');
    }
};
```

`teacher_training_exam_attempt_answers` migration body:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_training_exam_attempt_answers');
    }
};
```

`TeacherTrainingExamAttempt` model:

```php
<?php

namespace App\Models;

use App\Support\TeacherTrainingExamGrading;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class TeacherTrainingExamAttempt extends Model
{
    use SoftDeletes;

    protected $attributes = [
        'status' => 'in_progress',
    ];

    protected $fillable = [
        'teacher_training_exam_id', 'teacher_user_id', 'attempt_number', 'status',
        'started_at', 'submitted_at', 'score', 'total_possible_marks', 'passed',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
            'passed' => 'boolean',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingExam::class, 'teacher_training_exam_id')->withTrashed();
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(TeacherUser::class, 'teacher_user_id');
    }

    public function attemptQuestions(): HasMany
    {
        return $this->hasMany(TeacherTrainingExamAttemptQuestion::class, 'teacher_training_exam_attempt_id')->orderBy('order_index');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(TeacherTrainingExamAttemptAnswer::class, 'teacher_training_exam_attempt_id');
    }

    public function finalizeIfExpired(): bool
    {
        if ($this->status !== 'in_progress') {
            return false;
        }

        $exam = $this->exam;

        if (! $exam->time_limit_minutes) {
            return false;
        }

        $deadline = $this->started_at->copy()->addMinutes($exam->time_limit_minutes);

        if (now()->lessThan($deadline)) {
            return false;
        }

        $this->finalize($deadline);

        return true;
    }

    public function finalize(?Carbon $at = null): void
    {
        $this->loadMissing(['attemptQuestions.question.options', 'answers']);

        DB::transaction(function () use ($at) {
            $score = 0;
            $total = 0;

            foreach ($this->attemptQuestions as $attemptQuestion) {
                $total += $attemptQuestion->marks;

                $answer = $this->answers->firstWhere('teacher_training_exam_question_id', $attemptQuestion->teacher_training_exam_question_id);
                $isCorrect = $answer !== null && TeacherTrainingExamGrading::isCorrect($attemptQuestion->question, $answer->selected_option_ids ?? []);
                $marksAwarded = $isCorrect ? $attemptQuestion->marks : 0;

                if ($answer !== null) {
                    $answer->update(['is_correct' => $isCorrect, 'marks_awarded' => $marksAwarded]);
                } else {
                    TeacherTrainingExamAttemptAnswer::create([
                        'teacher_training_exam_attempt_id' => $this->id,
                        'teacher_training_exam_question_id' => $attemptQuestion->teacher_training_exam_question_id,
                        'selected_option_ids' => [],
                        'is_correct' => false,
                        'marks_awarded' => 0,
                    ]);
                }

                $score += $marksAwarded;
            }

            $passed = $total > 0
                ? (($score / $total) * 100) >= $this->exam->pass_mark_percent
                : null;

            $this->update([
                'status' => 'submitted',
                'submitted_at' => $at ?? now(),
                'score' => $score,
                'total_possible_marks' => $total,
                'passed' => $passed,
            ]);
        });
    }
}
```

`TeacherTrainingExamAttemptQuestion` model:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherTrainingExamAttemptQuestion extends Model
{
    protected $attributes = [
        'order_index' => 0,
    ];

    protected $fillable = [
        'teacher_training_exam_attempt_id', 'teacher_training_exam_question_id', 'order_index', 'marks',
    ];

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingExamAttempt::class, 'teacher_training_exam_attempt_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingExamQuestion::class, 'teacher_training_exam_question_id')->withTrashed();
    }
}
```

`TeacherTrainingExamAttemptAnswer` model:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherTrainingExamAttemptAnswer extends Model
{
    protected $fillable = [
        'teacher_training_exam_attempt_id', 'teacher_training_exam_question_id',
        'selected_option_ids', 'is_correct', 'marks_awarded',
    ];

    protected function casts(): array
    {
        return [
            'selected_option_ids' => 'array',
            'is_correct' => 'boolean',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingExamAttempt::class, 'teacher_training_exam_attempt_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingExamQuestion::class, 'teacher_training_exam_question_id');
    }
}
```

- [ ] **Step 8: Run both this task's test and Task 7's previously-red test to verify they pass**

Run: `php artisan test --filter=TeacherTrainingExamAttemptTest --compact`
Run: `php artisan test --filter=TeacherTrainingExamTest --compact`
Expected: both fully PASS (Task 7's `test_exam_is_not_takeable_once_max_attempts_reached` turns green now that `TeacherTrainingExamAttempt` exists).

- [ ] **Step 9: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add -A
git commit -m "Add teacher_training_exam_attempts tables, finalize()/finalizeIfExpired(), and grading support class"
```

---

### Task 10: Completions + certificates

**Files:**
- Create: `backend/database/migrations/2026_11_29_101200_create_teacher_training_course_completions_table.php`
- Create: `backend/database/migrations/2026_11_29_101300_create_teacher_training_certificates_table.php`
- Create: `backend/app/Models/TeacherTrainingCourseCompletion.php`
- Create: `backend/app/Models/TeacherTrainingCertificate.php`
- Create: `backend/app/Services/TeacherTrainingCourseCompletionService.php`
- Test: `backend/tests/Feature/TeacherTrainingCourseCompletionServiceTest.php`

**Interfaces:**
- Consumes: `TeacherTrainingExamAttempt::finalize()` (Task 9), `TeacherTrainingCourse::isContentCompleteFor()` (Task 6).
- Produces: `TeacherTrainingCourseCompletionService::evaluate(TeacherTrainingExamAttempt $attempt): void` — called by Task 20's `submit()` action right after `finalize()`.

- [ ] **Step 1: Write the failing test**

```bash
php artisan make:test --phpunit TeacherTrainingCourseCompletionServiceTest --no-interaction
```

```php
<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\TeacherTrainingCertificate;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseCompletion;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingExam;
use App\Models\TeacherTrainingExamAttempt;
use App\Models\TeacherTrainingExamOption;
use App\Models\TeacherTrainingExamQuestion;
use App\Models\TeacherTrainingVideo;
use App\Models\TeacherTrainingVideoProgress;
use App\Models\TeacherUser;
use App\Services\TeacherTrainingCourseCompletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTrainingCourseCompletionServiceTest extends TestCase
{
    use RefreshDatabase;

    private function passingAttempt(TeacherTrainingExam $exam, TeacherUser $teacher): TeacherTrainingExamAttempt
    {
        $question = TeacherTrainingExamQuestion::create(['teacher_training_exam_id' => $exam->id, 'question_text' => 'Q', 'marks' => 1]);
        $correct = TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $question->id, 'option_text' => 'A', 'is_correct' => true]);

        $attempt = TeacherTrainingExamAttempt::create([
            'teacher_training_exam_id' => $exam->id,
            'teacher_user_id' => $teacher->id,
            'attempt_number' => 1,
            'started_at' => now(),
        ]);
        \App\Models\TeacherTrainingExamAttemptQuestion::create(['teacher_training_exam_attempt_id' => $attempt->id, 'teacher_training_exam_question_id' => $question->id, 'marks' => 1]);
        \App\Models\TeacherTrainingExamAttemptAnswer::create(['teacher_training_exam_attempt_id' => $attempt->id, 'teacher_training_exam_question_id' => $question->id, 'selected_option_ids' => [$correct->id]]);
        $attempt->finalize();

        return $attempt->refresh();
    }

    public function test_evaluate_writes_completion_and_certificate_when_passed_and_content_complete(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $video = TeacherTrainingVideo::create(['teacher_training_course_id' => $course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'a', 'title' => 'One']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id, 'pass_mark_percent' => 50]);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);

        TeacherTrainingVideoProgress::create(['teacher_training_video_id' => $video->id, 'teacher_user_id' => $teacher->id, 'status' => 'completed', 'completed_at' => now()]);
        $attempt = $this->passingAttempt($exam, $teacher);

        app(TeacherTrainingCourseCompletionService::class)->evaluate($attempt);

        $this->assertDatabaseHas('teacher_training_course_completions', [
            'teacher_training_course_id' => $course->id,
            'teacher_user_id' => $teacher->id,
        ]);
        $certificate = TeacherTrainingCertificate::where('teacher_user_id', $teacher->id)->first();
        $this->assertNotNull($certificate);
        $this->assertSame(100, $certificate->score_percent);
    }

    public function test_evaluate_does_nothing_when_content_is_incomplete(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        TeacherTrainingVideo::create(['teacher_training_course_id' => $course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'a', 'title' => 'One']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id, 'pass_mark_percent' => 50]);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);

        $attempt = $this->passingAttempt($exam, $teacher);

        app(TeacherTrainingCourseCompletionService::class)->evaluate($attempt);

        $this->assertDatabaseMissing('teacher_training_course_completions', [
            'teacher_training_course_id' => $course->id,
            'teacher_user_id' => $teacher->id,
        ]);
    }

    public function test_a_second_passing_attempt_never_issues_a_second_certificate(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id, 'pass_mark_percent' => 50]);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);

        $service = app(TeacherTrainingCourseCompletionService::class);
        $firstAttempt = $this->passingAttempt($exam, $teacher);
        $service->evaluate($firstAttempt);
        $secondAttempt = $this->passingAttempt($exam, $teacher);
        $secondAttempt->update(['attempt_number' => 2]);
        $service->evaluate($secondAttempt);

        $this->assertSame(1, TeacherTrainingCourseCompletion::where('teacher_training_course_id', $course->id)->where('teacher_user_id', $teacher->id)->count());
        $this->assertSame(1, TeacherTrainingCertificate::where('teacher_user_id', $teacher->id)->count());
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=TeacherTrainingCourseCompletionServiceTest --compact`
Expected: FAIL.

- [ ] **Step 3: Create migrations, models, and the service**

```bash
php artisan make:migration create_teacher_training_course_completions_table --no-interaction
php artisan make:migration create_teacher_training_certificates_table --no-interaction
php artisan make:model TeacherTrainingCourseCompletion --no-interaction
php artisan make:model TeacherTrainingCertificate --no-interaction
```

`teacher_training_course_completions` migration body:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_training_course_completions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_training_course_id')->constrained('teacher_training_courses')->cascadeOnDelete();
            $table->foreignId('teacher_user_id')->constrained('teacher_users')->cascadeOnDelete();
            $table->foreignId('teacher_training_exam_attempt_id')->constrained('teacher_training_exam_attempts')->cascadeOnDelete();
            $table->timestamp('completed_at');
            $table->timestamps();

            $table->unique(['teacher_training_course_id', 'teacher_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_training_course_completions');
    }
};
```

`teacher_training_certificates` migration body:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_training_certificates');
    }
};
```

`TeacherTrainingCourseCompletion` model:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherTrainingCourseCompletion extends Model
{
    protected $fillable = [
        'teacher_training_course_id', 'teacher_user_id', 'teacher_training_exam_attempt_id', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'completed_at' => 'datetime',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingCourse::class, 'teacher_training_course_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(TeacherUser::class, 'teacher_user_id');
    }
}
```

`TeacherTrainingCertificate` model:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherTrainingCertificate extends Model
{
    protected $fillable = [
        'teacher_training_course_completion_id', 'teacher_user_id', 'teacher_training_course_id',
        'certificate_number', 'score_percent', 'issued_at',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
        ];
    }

    public function completion(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingCourseCompletion::class, 'teacher_training_course_completion_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(TeacherUser::class, 'teacher_user_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(TeacherTrainingCourse::class, 'teacher_training_course_id');
    }
}
```

`TeacherTrainingCourseCompletionService`:

```php
<?php

namespace App\Services;

use App\Models\TeacherTrainingCertificate;
use App\Models\TeacherTrainingCourseCompletion;
use App\Models\TeacherTrainingExamAttempt;

class TeacherTrainingCourseCompletionService
{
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

        if (! $completion->wasRecentlyCreated) {
            return;
        }

        $scorePercent = ($attempt->score !== null && $attempt->total_possible_marks)
            ? (int) round($attempt->score / $attempt->total_possible_marks * 100)
            : 0;

        TeacherTrainingCertificate::create([
            'teacher_training_course_completion_id' => $completion->id,
            'teacher_user_id' => $teacher->id,
            'teacher_training_course_id' => $course->id,
            'certificate_number' => sprintf('TTC-%06d', $completion->id),
            'score_percent' => $scorePercent,
            'issued_at' => now(),
        ]);
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=TeacherTrainingCourseCompletionServiceTest --compact`
Expected: PASS

- [ ] **Step 5: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add -A
git commit -m "Add teacher_training_course_completions/certificates and the completion service"
```

---

## Phase 2 — Permissions

### Task 11: Seed permissions and grant them to trainer/national_admin

**Files:**
- Modify: `backend/database/seeders/PermissionSeeder.php`
- Modify: `backend/database/seeders/RolePermissionSeeder.php`
- Test: `backend/tests/Feature/TeacherTrainingPermissionSeederTest.php`

**Interfaces:**
- Produces: permission names consumed by every Policy in Tasks 12–16: `teacher_training_courses.view/create/update/delete/publish`, `teacher_training_videos.view/create/update/delete`, `teacher_training_materials.view/create/delete`, `teacher_training_exams.view/create/update/delete/publish`.

- [ ] **Step 1: Write the failing test**

```bash
php artisan make:test --phpunit TeacherTrainingPermissionSeederTest --no-interaction
```

```php
<?php

namespace Tests\Feature;

use App\Models\Role;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTrainingPermissionSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_trainer_and_national_admin_get_the_new_permissions(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $trainer = Role::where('name', 'trainer')->first();
        $nationalAdmin = Role::where('name', 'national_admin')->first();

        $this->assertTrue($trainer->hasPermission('teacher_training_courses.create'));
        $this->assertTrue($trainer->hasPermission('teacher_training_courses.publish'));
        $this->assertTrue($trainer->hasPermission('teacher_training_exams.publish'));
        $this->assertFalse($trainer->hasPermission('teacher_training_courses.delete'));

        $this->assertTrue($nationalAdmin->hasPermission('teacher_training_courses.delete'));
        $this->assertTrue($nationalAdmin->hasPermission('teacher_training_exams.delete'));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=TeacherTrainingPermissionSeederTest --compact`
Expected: FAIL (permissions don't exist yet, so `hasPermission` returns false for everything asserted true).

- [ ] **Step 3: Add the permission definitions and role grants**

In `backend/database/seeders/PermissionSeeder.php`, add before the final `];` of the `$permissions` array (same file whose tail currently ends with the `teacher_attendances.*` entries):

```php
            ['name' => 'teacher_training_courses.view', 'label' => 'View teacher training courses'],
            ['name' => 'teacher_training_courses.create', 'label' => 'Create teacher training courses'],
            ['name' => 'teacher_training_courses.update', 'label' => 'Update teacher training courses'],
            ['name' => 'teacher_training_courses.delete', 'label' => 'Delete teacher training courses'],
            ['name' => 'teacher_training_courses.publish', 'label' => 'Publish a teacher training course'],

            ['name' => 'teacher_training_videos.view', 'label' => 'View teacher training videos'],
            ['name' => 'teacher_training_videos.create', 'label' => 'Add a teacher training video'],
            ['name' => 'teacher_training_videos.update', 'label' => 'Update a teacher training video'],
            ['name' => 'teacher_training_videos.delete', 'label' => 'Delete a teacher training video'],

            ['name' => 'teacher_training_materials.view', 'label' => 'View teacher training materials'],
            ['name' => 'teacher_training_materials.create', 'label' => 'Attach a teacher training material'],
            ['name' => 'teacher_training_materials.delete', 'label' => 'Delete a teacher training material'],

            ['name' => 'teacher_training_exams.view', 'label' => 'View teacher training exams'],
            ['name' => 'teacher_training_exams.create', 'label' => 'Create a teacher training exam'],
            ['name' => 'teacher_training_exams.update', 'label' => 'Update a teacher training exam'],
            ['name' => 'teacher_training_exams.delete', 'label' => 'Delete a teacher training exam'],
            ['name' => 'teacher_training_exams.publish', 'label' => 'Publish a teacher training exam'],
```

In `backend/database/seeders/RolePermissionSeeder.php`, add the following names into the existing `'trainer' => [...]` array (insert right before its closing `],` at line 126, alongside the other `exams.*`/`chapter_videos.*` entries already there):

```php
                'teacher_training_courses.view', 'teacher_training_courses.create', 'teacher_training_courses.update', 'teacher_training_courses.publish',
                'teacher_training_videos.view', 'teacher_training_videos.create', 'teacher_training_videos.update', 'teacher_training_videos.delete',
                'teacher_training_materials.view', 'teacher_training_materials.create', 'teacher_training_materials.delete',
                'teacher_training_exams.view', 'teacher_training_exams.create', 'teacher_training_exams.update', 'teacher_training_exams.publish',
```

`national_admin` needs no edit — it's seeded as `Permission::pluck('name')->all()` (line 26), so it automatically receives every permission added above, including `.delete`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=TeacherTrainingPermissionSeederTest --compact`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add -A
git commit -m "Seed teacher_training_* permissions and grant them to trainer/national_admin"
```

---

## Phase 3 — Management API (course authoring)

**Note on API Resources:** the LMS exam engine (`ExamController`) returns Eloquent API Resource classes. This module follows that convention everywhere a response shapes a single model instance, but keeps each Resource a thin pass-through (`$this->resource->toArray()` plus explicitly listed relations) — there is no role-based field hiding needed anywhere in this module (unlike, say, a public vs. authenticated exam view), so a thin Resource is the right amount of structure, not a shortcut.

### Task 12: Course CRUD, publish, and progress roster

**Files:**
- Create: `backend/app/Policies/TeacherTrainingCoursePolicy.php`
- Create: `backend/app/Http/Requests/Api/V1/StoreTeacherTrainingCourseRequest.php`
- Create: `backend/app/Http/Requests/Api/V1/UpdateTeacherTrainingCourseRequest.php`
- Create: `backend/app/Http/Resources/TeacherTrainingCourseResource.php`
- Create: `backend/app/Http/Controllers/Api/V1/TeacherTrainingCourseController.php`
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/TeacherTrainingCourseControllerTest.php`

**Interfaces:**
- Consumes: `TeacherTrainingCourse`, `TeacherTrainingCourseLevel` (Tasks 1–2), `TeacherTrainingEnrollmentService::syncForCourse()` (Task 5), `TeacherTrainingAssignment`/`TeacherTrainingVideoProgress`/`TeacherTrainingExamAttempt` for the progress roster.
- Produces: routes `GET/POST /teacher-training-courses`, `GET/PUT/DELETE /teacher-training-courses/{teacher_training_course}`, `POST /teacher-training-courses/{teacher_training_course}/publish`, `GET /teacher-training-courses/{teacher_training_course}/progress` — consumed by the management frontend (Tasks 23–27).

- [ ] **Step 1: Write the failing test**

```bash
php artisan make:test --phpunit TeacherTrainingCourseControllerTest --no-interaction
```

```php
<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\School;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class TeacherTrainingCourseControllerTest extends TestCase
{
    use CreatesAuthorizedActors;
    use RefreshDatabase;

    private TeacherTrainingCourseLevel $level;

    protected function setUp(): void
    {
        parent::setUp();
        $this->level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
    }

    public function test_store_requires_the_create_permission(): void
    {
        $denied = $this->actorWithNoPermissions();
        $this->actingAs($denied, 'sanctum')
            ->postJson('/api/v1/teacher-training-courses', ['teacher_training_course_level_id' => $this->level->id, 'title' => 'Course'])
            ->assertForbidden();
    }

    public function test_store_creates_a_draft_course(): void
    {
        $trainer = $this->actorWithPermissions(['teacher_training_courses.create']);

        $this->actingAs($trainer, 'sanctum')
            ->postJson('/api/v1/teacher-training-courses', ['teacher_training_course_level_id' => $this->level->id, 'title' => 'Classroom Management'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.title', 'Classroom Management');
    }

    public function test_publish_requires_the_publish_permission_and_enrolls_matching_teachers(): void
    {
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $this->level->id, 'title' => 'Course']);
        $school = School::create(['name' => 'Secondary School', 'level' => 'secondary']);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id, 'school_id' => $school->id]);

        $denied = $this->actorWithNoPermissions();
        $this->actingAs($denied, 'sanctum')->postJson("/api/v1/teacher-training-courses/{$course->id}/publish")->assertForbidden();

        $trainer = $this->actorWithPermissions(['teacher_training_courses.publish']);
        $this->actingAs($trainer, 'sanctum')
            ->postJson("/api/v1/teacher-training-courses/{$course->id}/publish")
            ->assertOk()
            ->assertJsonPath('data.status', 'published');

        $this->assertDatabaseHas('teacher_training_assignments', [
            'teacher_training_course_id' => $course->id,
            'teacher_user_id' => $teacher->id,
        ]);
    }

    public function test_progress_roster_lists_every_assigned_teacher(): void
    {
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $this->level->id, 'title' => 'Course', 'status' => 'published']);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);
        \App\Models\TeacherTrainingAssignment::create(['teacher_training_course_id' => $course->id, 'teacher_user_id' => $teacher->id, 'assigned_at' => now()]);

        $viewer = $this->actorWithPermissions(['teacher_training_courses.view']);

        $this->actingAs($viewer, 'sanctum')
            ->getJson("/api/v1/teacher-training-courses/{$course->id}/progress")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.teacher_user_id', $teacher->id)
            ->assertJsonPath('data.0.video_progress_percent', 0)
            ->assertJsonPath('data.0.passed', false);
    }

    public function test_index_and_show_require_the_view_permission(): void
    {
        $denied = $this->actorWithNoPermissions();
        $this->actingAs($denied, 'sanctum')->getJson('/api/v1/teacher-training-courses')->assertForbidden();

        $viewer = $this->actorWithPermissions(['teacher_training_courses.view']);
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/teacher-training-courses')->assertOk();
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=TeacherTrainingCourseControllerTest --compact`
Expected: FAIL (controller/routes/policy don't exist).

- [ ] **Step 3: Create the Policy**

```bash
php artisan make:policy TeacherTrainingCoursePolicy --model=TeacherTrainingCourse --no-interaction
```

```php
<?php

namespace App\Policies;

use App\Models\TeacherTrainingCourse;
use Illuminate\Contracts\Auth\Authenticatable;

class TeacherTrainingCoursePolicy
{
    public function viewAny(Authenticatable $user): bool
    {
        return $user->hasPermission('teacher_training_courses.view');
    }

    public function view(Authenticatable $user, TeacherTrainingCourse $course): bool
    {
        return $user->hasPermission('teacher_training_courses.view');
    }

    public function create(Authenticatable $user): bool
    {
        return $user->hasPermission('teacher_training_courses.create');
    }

    public function update(Authenticatable $user, TeacherTrainingCourse $course): bool
    {
        return $user->hasPermission('teacher_training_courses.update');
    }

    public function delete(Authenticatable $user, TeacherTrainingCourse $course): bool
    {
        return $user->hasPermission('teacher_training_courses.delete');
    }

    public function publish(Authenticatable $user, TeacherTrainingCourse $course): bool
    {
        return $user->hasPermission('teacher_training_courses.publish');
    }
}
```

(`TeacherTrainingCourse` → `TeacherTrainingCoursePolicy` follows Laravel's auto-discovery convention, so no `Gate::policy()` registration is needed in `AppServiceProvider`.)

- [ ] **Step 4: Create the FormRequests**

```bash
php artisan make:request Api/V1/StoreTeacherTrainingCourseRequest --no-interaction
php artisan make:request Api/V1/UpdateTeacherTrainingCourseRequest --no-interaction
```

```php
<?php

namespace App\Http\Requests\Api\V1;

use App\Models\TeacherTrainingCourse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTeacherTrainingCourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', TeacherTrainingCourse::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'teacher_training_course_level_id' => ['required', 'integer', Rule::exists('teacher_training_course_levels', 'id')],
            'title' => ['required', 'string', 'max:255'],
            'bn_title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'bn_description' => ['nullable', 'string'],
        ];
    }
}
```

```php
<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTeacherTrainingCourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('teacher_training_course')) ?? false;
    }

    public function rules(): array
    {
        return [
            'teacher_training_course_level_id' => ['sometimes', 'integer', Rule::exists('teacher_training_course_levels', 'id')],
            'title' => ['sometimes', 'string', 'max:255'],
            'bn_title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'bn_description' => ['nullable', 'string'],
        ];
    }
}
```

- [ ] **Step 5: Create the Resource**

```bash
php artisan make:resource TeacherTrainingCourseResource --no-interaction
```

```php
<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeacherTrainingCourseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'teacher_training_course_level_id' => $this->teacher_training_course_level_id,
            'level' => $this->whenLoaded('level'),
            'title' => $this->title,
            'bn_title' => $this->bn_title,
            'description' => $this->description,
            'bn_description' => $this->bn_description,
            'status' => $this->status,
            'published_at' => $this->published_at,
            'created_by_id' => $this->created_by_id,
            'created_by_type' => $this->created_by_type,
            'updated_by_id' => $this->updated_by_id,
            'updated_by_type' => $this->updated_by_type,
        ];
    }
}
```

- [ ] **Step 6: Create the controller**

```bash
php artisan make:controller Api/V1/TeacherTrainingCourseController --no-interaction
```

```php
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreTeacherTrainingCourseRequest;
use App\Http\Requests\Api\V1\UpdateTeacherTrainingCourseRequest;
use App\Http\Resources\TeacherTrainingCourseResource;
use App\Models\TeacherTrainingAssignment;
use App\Models\TeacherTrainingCourse;
use App\Services\TeacherTrainingEnrollmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class TeacherTrainingCourseController extends Controller
{
    public function index(): JsonResponse
    {
        $this->authorize('viewAny', TeacherTrainingCourse::class);

        $courses = TeacherTrainingCourse::with('level')->latest()->get();

        return response()->json(['data' => TeacherTrainingCourseResource::collection($courses)]);
    }

    public function store(StoreTeacherTrainingCourseRequest $request): JsonResponse
    {
        $this->authorize('create', TeacherTrainingCourse::class);

        $course = TeacherTrainingCourse::create($request->validated());

        return response()->json(['data' => new TeacherTrainingCourseResource($course->load('level'))], 201);
    }

    public function show(TeacherTrainingCourse $teacher_training_course): JsonResponse
    {
        $this->authorize('view', $teacher_training_course);

        return response()->json(['data' => new TeacherTrainingCourseResource($teacher_training_course->load('level'))]);
    }

    public function update(UpdateTeacherTrainingCourseRequest $request, TeacherTrainingCourse $teacher_training_course): JsonResponse
    {
        $this->authorize('update', $teacher_training_course);

        $teacher_training_course->update($request->validated());

        return response()->json(['data' => new TeacherTrainingCourseResource($teacher_training_course->load('level'))]);
    }

    public function destroy(TeacherTrainingCourse $teacher_training_course): Response
    {
        $this->authorize('delete', $teacher_training_course);

        $teacher_training_course->delete();

        return response()->noContent();
    }

    public function publish(TeacherTrainingCourse $teacher_training_course): JsonResponse
    {
        $this->authorize('publish', $teacher_training_course);

        $teacher_training_course->update(['status' => 'published', 'published_at' => now()]);
        app(TeacherTrainingEnrollmentService::class)->syncForCourse($teacher_training_course);

        return response()->json(['data' => new TeacherTrainingCourseResource($teacher_training_course->load('level'))]);
    }

    public function progress(TeacherTrainingCourse $teacher_training_course): JsonResponse
    {
        $this->authorize('view', $teacher_training_course);

        $enabledVideoCount = $teacher_training_course->videos()->where('is_enabled', true)->count();

        $rows = TeacherTrainingAssignment::where('teacher_training_course_id', $teacher_training_course->id)
            ->with('teacher')
            ->get()
            ->map(function (TeacherTrainingAssignment $assignment) use ($teacher_training_course, $enabledVideoCount) {
                $completedVideos = \App\Models\TeacherTrainingVideoProgress::where('teacher_user_id', $assignment->teacher_user_id)
                    ->whereIn('teacher_training_video_id', $teacher_training_course->videos()->where('is_enabled', true)->pluck('id'))
                    ->where('status', 'completed')
                    ->count();

                $latestAttempt = $teacher_training_course->exam
                    ? $teacher_training_course->exam->attempts()
                        ->where('teacher_user_id', $assignment->teacher_user_id)
                        ->where('status', 'submitted')
                        ->latest('submitted_at')
                        ->first()
                    : null;

                return [
                    'teacher_user_id' => $assignment->teacher_user_id,
                    'teacher_name' => $assignment->teacher?->name,
                    'video_progress_percent' => $enabledVideoCount > 0 ? (int) round($completedVideos / $enabledVideoCount * 100) : 100,
                    'attempt_count' => $teacher_training_course->exam
                        ? $teacher_training_course->exam->attempts()->where('teacher_user_id', $assignment->teacher_user_id)->count()
                        : 0,
                    'passed' => (bool) $latestAttempt?->passed,
                ];
            });

        return response()->json(['data' => $rows]);
    }
}
```

- [ ] **Step 7: Register routes**

In `backend/routes/api.php`, inside the `Route::middleware('auth:sanctum')->group(...)` block, add (alongside the existing `use App\Http\Controllers\Api\V1\...;` imports at the top of the file):

```php
Route::apiResource('teacher-training-courses', TeacherTrainingCourseController::class);
Route::post('/teacher-training-courses/{teacher_training_course}/publish', [TeacherTrainingCourseController::class, 'publish']);
Route::get('/teacher-training-courses/{teacher_training_course}/progress', [TeacherTrainingCourseController::class, 'progress']);
```

- [ ] **Step 8: Run test to verify it passes**

Run: `php artisan test --filter=TeacherTrainingCourseControllerTest --compact`
Expected: PASS

- [ ] **Step 9: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add -A
git commit -m "Add teacher training course CRUD, publish, and progress-roster endpoints"
```

---

### Task 13: Video authoring (YouTube or uploaded file)

**Files:**
- Create: `backend/app/Policies/TeacherTrainingVideoPolicy.php`
- Create: `backend/app/Http/Requests/Api/V1/StoreTeacherTrainingVideoRequest.php`
- Create: `backend/app/Http/Requests/Api/V1/UpdateTeacherTrainingVideoRequest.php`
- Create: `backend/app/Http/Resources/TeacherTrainingVideoResource.php`
- Create: `backend/app/Http/Controllers/Api/V1/TeacherTrainingVideoController.php`
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/TeacherTrainingVideoControllerTest.php`

**Interfaces:**
- Consumes: `TeacherTrainingVideo`/`TeacherTrainingCourse` (Tasks 2–3), `config('content.video_disk')`/`config('content.max_video_size_kb')` (Task 3).
- Produces: routes `POST /teacher-training-videos`, `PUT/DELETE /teacher-training-videos/{teacher_training_video}` — consumed by the management frontend's Videos tab (Task 25).

- [ ] **Step 1: Write the failing test**

```bash
php artisan make:test --phpunit TeacherTrainingVideoControllerTest --no-interaction
```

```php
<?php

namespace Tests\Feature;

use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class TeacherTrainingVideoControllerTest extends TestCase
{
    use CreatesAuthorizedActors;
    use RefreshDatabase;

    private TeacherTrainingCourse $course;

    protected function setUp(): void
    {
        parent::setUp();
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $this->course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
    }

    public function test_store_requires_the_create_permission(): void
    {
        $denied = $this->actorWithNoPermissions();
        $this->actingAs($denied, 'sanctum')
            ->postJson('/api/v1/teacher-training-videos', [
                'teacher_training_course_id' => $this->course->id,
                'source_type' => 'youtube',
                'youtube_video_id' => 'dQw4w9WgXcQ',
                'title' => 'Intro',
            ])
            ->assertForbidden();
    }

    public function test_store_a_youtube_video(): void
    {
        $trainer = $this->actorWithPermissions(['teacher_training_videos.create']);

        $this->actingAs($trainer, 'sanctum')
            ->postJson('/api/v1/teacher-training-videos', [
                'teacher_training_course_id' => $this->course->id,
                'source_type' => 'youtube',
                'youtube_video_id' => 'dQw4w9WgXcQ',
                'title' => 'Intro',
            ])
            ->assertCreated()
            ->assertJsonPath('data.source_type', 'youtube')
            ->assertJsonPath('data.youtube_video_id', 'dQw4w9WgXcQ');
    }

    public function test_store_an_uploaded_video_file(): void
    {
        Storage::fake('local');
        $trainer = $this->actorWithPermissions(['teacher_training_videos.create']);
        $file = UploadedFile::fake()->create('lesson.mp4', 1000, 'video/mp4');

        $this->actingAs($trainer, 'sanctum')
            ->post('/api/v1/teacher-training-videos', [
                'teacher_training_course_id' => $this->course->id,
                'source_type' => 'upload',
                'title' => 'Uploaded lesson',
                'file' => $file,
            ])
            ->assertCreated()
            ->assertJsonPath('data.source_type', 'upload')
            ->assertJsonPath('data.mime_type', 'video/mp4');

        Storage::disk('local')->assertExists("teacher-training-videos/{$this->course->id}");
    }

    public function test_store_rejects_youtube_without_a_video_id(): void
    {
        $trainer = $this->actorWithPermissions(['teacher_training_videos.create']);

        $this->actingAs($trainer, 'sanctum')
            ->postJson('/api/v1/teacher-training-videos', [
                'teacher_training_course_id' => $this->course->id,
                'source_type' => 'youtube',
                'title' => 'Intro',
            ])
            ->assertUnprocessable();
    }

    public function test_destroy_requires_the_delete_permission(): void
    {
        $video = \App\Models\TeacherTrainingVideo::create([
            'teacher_training_course_id' => $this->course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'a', 'title' => 'Intro',
        ]);
        $denied = $this->actorWithNoPermissions();
        $this->actingAs($denied, 'sanctum')->deleteJson("/api/v1/teacher-training-videos/{$video->id}")->assertForbidden();

        $trainer = $this->actorWithPermissions(['teacher_training_videos.delete']);
        $this->actingAs($trainer, 'sanctum')->deleteJson("/api/v1/teacher-training-videos/{$video->id}")->assertNoContent();
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=TeacherTrainingVideoControllerTest --compact`
Expected: FAIL.

- [ ] **Step 3: Create the Policy, FormRequests, and Resource**

```bash
php artisan make:policy TeacherTrainingVideoPolicy --model=TeacherTrainingVideo --no-interaction
php artisan make:request Api/V1/StoreTeacherTrainingVideoRequest --no-interaction
php artisan make:request Api/V1/UpdateTeacherTrainingVideoRequest --no-interaction
php artisan make:resource TeacherTrainingVideoResource --no-interaction
```

```php
<?php

namespace App\Policies;

use App\Models\TeacherTrainingVideo;
use Illuminate\Contracts\Auth\Authenticatable;

class TeacherTrainingVideoPolicy
{
    public function create(Authenticatable $user): bool
    {
        return $user->hasPermission('teacher_training_videos.create');
    }

    public function update(Authenticatable $user, TeacherTrainingVideo $video): bool
    {
        return $user->hasPermission('teacher_training_videos.update');
    }

    public function delete(Authenticatable $user, TeacherTrainingVideo $video): bool
    {
        return $user->hasPermission('teacher_training_videos.delete');
    }
}
```

```php
<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTeacherTrainingVideoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', \App\Models\TeacherTrainingVideo::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'teacher_training_course_id' => ['required', 'integer', Rule::exists('teacher_training_courses', 'id')->withoutTrashed()],
            'source_type' => ['required', 'string', Rule::in(['youtube', 'upload'])],
            'youtube_video_id' => ['required_if:source_type,youtube', 'nullable', 'string', 'max:11'],
            'file' => ['required_if:source_type,upload', 'nullable', 'file', 'mimes:mp4,mov,webm', 'max:'.config('content.max_video_size_kb')],
            'title' => ['required', 'string', 'max:255'],
            'bn_title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'duration_seconds' => ['nullable', 'integer', 'min:0'],
            'completion_threshold_percent' => ['nullable', 'integer', 'min:1', 'max:100'],
            'order_index' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
```

```php
<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTeacherTrainingVideoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('teacher_training_video')) ?? false;
    }

    public function rules(): array
    {
        return [
            'file' => ['sometimes', 'file', 'mimes:mp4,mov,webm', 'max:'.config('content.max_video_size_kb')],
            'title' => ['sometimes', 'string', 'max:255'],
            'bn_title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'duration_seconds' => ['nullable', 'integer', 'min:0'],
            'completion_threshold_percent' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'order_index' => ['sometimes', 'integer', 'min:0'],
            'is_enabled' => ['sometimes', 'boolean'],
        ];
    }
}
```

```php
<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeacherTrainingVideoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'teacher_training_course_id' => $this->teacher_training_course_id,
            'source_type' => $this->source_type,
            'youtube_video_id' => $this->youtube_video_id,
            'mime_type' => $this->mime_type,
            'size_bytes' => $this->size_bytes,
            'title' => $this->title,
            'bn_title' => $this->bn_title,
            'description' => $this->description,
            'duration_seconds' => $this->duration_seconds,
            'completion_threshold_percent' => $this->completion_threshold_percent,
            'order_index' => $this->order_index,
            'is_enabled' => $this->is_enabled,
            'materials' => $this->whenLoaded('materials'),
        ];
    }
}
```

- [ ] **Step 4: Create the controller**

```bash
php artisan make:controller Api/V1/TeacherTrainingVideoController --no-interaction
```

```php
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreTeacherTrainingVideoRequest;
use App\Http\Requests\Api\V1\UpdateTeacherTrainingVideoRequest;
use App\Http\Resources\TeacherTrainingVideoResource;
use App\Models\TeacherTrainingVideo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TeacherTrainingVideoController extends Controller
{
    public function store(StoreTeacherTrainingVideoRequest $request): JsonResponse
    {
        $this->authorize('create', TeacherTrainingVideo::class);

        $data = $request->validated();

        if ($data['source_type'] === 'upload') {
            $file = $request->file('file');
            $disk = config('content.video_disk');
            $path = $file->storeAs(
                "teacher-training-videos/{$data['teacher_training_course_id']}",
                Str::uuid().'.'.$file->guessExtension(),
                $disk
            );

            $data['stored_path'] = $path;
            $data['disk'] = $disk;
            $data['mime_type'] = $file->getClientMimeType();
            $data['size_bytes'] = $file->getSize();
        }

        unset($data['file']);

        $video = TeacherTrainingVideo::create($data);

        return response()->json(['data' => new TeacherTrainingVideoResource($video)], 201);
    }

    public function update(UpdateTeacherTrainingVideoRequest $request, TeacherTrainingVideo $teacher_training_video): JsonResponse
    {
        $this->authorize('update', $teacher_training_video);

        $data = $request->validated();

        if ($request->hasFile('file')) {
            if ($teacher_training_video->disk && $teacher_training_video->stored_path) {
                Storage::disk($teacher_training_video->disk)->delete($teacher_training_video->stored_path);
            }

            $file = $request->file('file');
            $disk = config('content.video_disk');
            $path = $file->storeAs(
                "teacher-training-videos/{$teacher_training_video->teacher_training_course_id}",
                Str::uuid().'.'.$file->guessExtension(),
                $disk
            );

            $data['stored_path'] = $path;
            $data['disk'] = $disk;
            $data['mime_type'] = $file->getClientMimeType();
            $data['size_bytes'] = $file->getSize();
        }

        unset($data['file']);

        $teacher_training_video->update($data);

        return response()->json(['data' => new TeacherTrainingVideoResource($teacher_training_video)]);
    }

    public function destroy(TeacherTrainingVideo $teacher_training_video): Response
    {
        $this->authorize('delete', $teacher_training_video);

        if ($teacher_training_video->disk && $teacher_training_video->stored_path) {
            Storage::disk($teacher_training_video->disk)->delete($teacher_training_video->stored_path);
        }

        $teacher_training_video->delete();

        return response()->noContent();
    }
}
```

- [ ] **Step 5: Register routes**

In `backend/routes/api.php`, inside the `auth:sanctum` group:

```php
Route::apiResource('teacher-training-videos', TeacherTrainingVideoController::class)->only(['store', 'update', 'destroy']);
```

- [ ] **Step 6: Run test to verify it passes**

Run: `php artisan test --filter=TeacherTrainingVideoControllerTest --compact`
Expected: PASS

- [ ] **Step 7: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add -A
git commit -m "Add teacher training video authoring endpoints (YouTube or uploaded file)"
```

---

### Task 14: Materials (PDFs/notes attached to a video)

**Files:**
- Create: `backend/app/Policies/TeacherTrainingMaterialPolicy.php`
- Create: `backend/app/Http/Requests/Api/V1/StoreTeacherTrainingMaterialRequest.php`
- Create: `backend/app/Http/Resources/TeacherTrainingMaterialResource.php`
- Create: `backend/app/Http/Controllers/Api/V1/TeacherTrainingMaterialController.php`
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/TeacherTrainingMaterialControllerTest.php`

**Interfaces:**
- Consumes: `TeacherTrainingMaterial`/`TeacherTrainingVideo` (Task 4), `config('content.pdf_disk')`/`config('content.max_pdf_size_kb')` (already exist).
- Produces: routes `POST /teacher-training-materials`, `DELETE /teacher-training-materials/{teacher_training_material}` — consumed by the management frontend's Videos tab (Task 25).

- [ ] **Step 1: Write the failing test**

```bash
php artisan make:test --phpunit TeacherTrainingMaterialControllerTest --no-interaction
```

```php
<?php

namespace Tests\Feature;

use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingMaterial;
use App\Models\TeacherTrainingVideo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class TeacherTrainingMaterialControllerTest extends TestCase
{
    use CreatesAuthorizedActors;
    use RefreshDatabase;

    private TeacherTrainingVideo $video;

    protected function setUp(): void
    {
        parent::setUp();
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $this->video = TeacherTrainingVideo::create(['teacher_training_course_id' => $course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'a', 'title' => 'Intro']);
    }

    public function test_store_requires_the_create_permission(): void
    {
        Storage::fake('local');
        $denied = $this->actorWithNoPermissions();
        $file = UploadedFile::fake()->create('handout.pdf', 100, 'application/pdf');

        $this->actingAs($denied, 'sanctum')
            ->post('/api/v1/teacher-training-materials', [
                'teacher_training_video_id' => $this->video->id, 'type' => 'pdf', 'title' => 'Handout', 'file' => $file,
            ])
            ->assertForbidden();
    }

    public function test_store_uploads_a_pdf_material(): void
    {
        Storage::fake('local');
        $trainer = $this->actorWithPermissions(['teacher_training_materials.create']);
        $file = UploadedFile::fake()->create('handout.pdf', 100, 'application/pdf');

        $this->actingAs($trainer, 'sanctum')
            ->post('/api/v1/teacher-training-materials', [
                'teacher_training_video_id' => $this->video->id, 'type' => 'pdf', 'title' => 'Handout', 'file' => $file,
            ])
            ->assertCreated()
            ->assertJsonPath('data.type', 'pdf')
            ->assertJsonPath('data.title', 'Handout')
            ->assertJsonPath('data.original_filename', 'handout.pdf');
    }

    public function test_destroy_requires_the_delete_permission_and_removes_the_stored_file(): void
    {
        Storage::fake('local');
        $material = TeacherTrainingMaterial::create([
            'teacher_training_video_id' => $this->video->id, 'type' => 'pdf', 'title' => 'Handout',
            'original_filename' => 'handout.pdf', 'stored_path' => 'teacher-training-materials/1/x.pdf',
            'disk' => 'local', 'mime_type' => 'application/pdf', 'size_bytes' => 10,
        ]);
        Storage::disk('local')->put('teacher-training-materials/1/x.pdf', 'content');

        $denied = $this->actorWithNoPermissions();
        $this->actingAs($denied, 'sanctum')->deleteJson("/api/v1/teacher-training-materials/{$material->id}")->assertForbidden();

        $trainer = $this->actorWithPermissions(['teacher_training_materials.delete']);
        $this->actingAs($trainer, 'sanctum')->deleteJson("/api/v1/teacher-training-materials/{$material->id}")->assertNoContent();
        Storage::disk('local')->assertMissing('teacher-training-materials/1/x.pdf');
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=TeacherTrainingMaterialControllerTest --compact`
Expected: FAIL.

- [ ] **Step 3: Create the Policy, FormRequest, and Resource**

```bash
php artisan make:policy TeacherTrainingMaterialPolicy --model=TeacherTrainingMaterial --no-interaction
php artisan make:request Api/V1/StoreTeacherTrainingMaterialRequest --no-interaction
php artisan make:resource TeacherTrainingMaterialResource --no-interaction
```

```php
<?php

namespace App\Policies;

use App\Models\TeacherTrainingMaterial;
use Illuminate\Contracts\Auth\Authenticatable;

class TeacherTrainingMaterialPolicy
{
    public function create(Authenticatable $user): bool
    {
        return $user->hasPermission('teacher_training_materials.create');
    }

    public function delete(Authenticatable $user, TeacherTrainingMaterial $material): bool
    {
        return $user->hasPermission('teacher_training_materials.delete');
    }
}
```

```php
<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTeacherTrainingMaterialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', \App\Models\TeacherTrainingMaterial::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'teacher_training_video_id' => ['required', 'integer', Rule::exists('teacher_training_videos', 'id')->withoutTrashed()],
            'type' => ['required', 'string', Rule::in(['pdf', 'note'])],
            'title' => ['nullable', 'string', 'max:255'],
            'file' => ['required', 'file', 'mimes:pdf', 'max:'.config('content.max_pdf_size_kb')],
            'order_index' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
```

```php
<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeacherTrainingMaterialResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'teacher_training_video_id' => $this->teacher_training_video_id,
            'type' => $this->type,
            'title' => $this->title,
            'original_filename' => $this->original_filename,
            'mime_type' => $this->mime_type,
            'size_bytes' => $this->size_bytes,
            'order_index' => $this->order_index,
        ];
    }
}
```

- [ ] **Step 4: Create the controller**

```bash
php artisan make:controller Api/V1/TeacherTrainingMaterialController --no-interaction
```

```php
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreTeacherTrainingMaterialRequest;
use App\Http\Resources\TeacherTrainingMaterialResource;
use App\Models\TeacherTrainingMaterial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TeacherTrainingMaterialController extends Controller
{
    public function store(StoreTeacherTrainingMaterialRequest $request): JsonResponse
    {
        $this->authorize('create', TeacherTrainingMaterial::class);

        $file = $request->file('file');
        $disk = config('content.pdf_disk');
        $path = $file->storeAs(
            "teacher-training-materials/{$request->integer('teacher_training_video_id')}",
            Str::uuid().'.'.$file->guessExtension(),
            $disk
        );

        $material = TeacherTrainingMaterial::create([
            'teacher_training_video_id' => $request->integer('teacher_training_video_id'),
            'type' => $request->input('type'),
            'title' => $request->input('title'),
            'original_filename' => $file->getClientOriginalName(),
            'stored_path' => $path,
            'disk' => $disk,
            'mime_type' => $file->getClientMimeType(),
            'size_bytes' => $file->getSize(),
            'order_index' => $request->input('order_index', 0),
        ]);

        return response()->json(['data' => new TeacherTrainingMaterialResource($material)], 201);
    }

    public function destroy(TeacherTrainingMaterial $teacher_training_material): Response
    {
        $this->authorize('delete', $teacher_training_material);

        Storage::disk($teacher_training_material->disk)->delete($teacher_training_material->stored_path);
        $teacher_training_material->delete();

        return response()->noContent();
    }
}
```

- [ ] **Step 5: Register routes**

In `backend/routes/api.php`, inside the `auth:sanctum` group:

```php
Route::post('/teacher-training-materials', [TeacherTrainingMaterialController::class, 'store']);
Route::delete('/teacher-training-materials/{teacher_training_material}', [TeacherTrainingMaterialController::class, 'destroy']);
```

- [ ] **Step 6: Run test to verify it passes**

Run: `php artisan test --filter=TeacherTrainingMaterialControllerTest --compact`
Expected: PASS

- [ ] **Step 7: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add -A
git commit -m "Add teacher training material (PDF/note) upload and delete endpoints"
```

---

### Task 15: Exam configuration (show/update/publish, nested under a course)

**Files:**
- Create: `backend/app/Policies/TeacherTrainingExamPolicy.php`
- Create: `backend/app/Http/Requests/Api/V1/UpdateTeacherTrainingExamRequest.php`
- Create: `backend/app/Http/Resources/TeacherTrainingExamResource.php`
- Create: `backend/app/Http/Controllers/Api/V1/TeacherTrainingExamController.php`
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/TeacherTrainingExamControllerTest.php`

**Interfaces:**
- Consumes: `TeacherTrainingExam`/`TeacherTrainingCourse` (Tasks 2, 7).
- Produces: routes `GET/PUT /teacher-training-courses/{teacher_training_course}/exam`, `POST .../exam/publish` — consumed by the management frontend's Exam tab (Task 26). The `update` action is an upsert (`updateOrCreate`) since there's no separate "create the exam" step — a course's exam config starts out not existing and is created on first save.

- [ ] **Step 1: Write the failing test**

```bash
php artisan make:test --phpunit TeacherTrainingExamControllerTest --no-interaction
```

```php
<?php

namespace Tests\Feature;

use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingExam;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class TeacherTrainingExamControllerTest extends TestCase
{
    use CreatesAuthorizedActors;
    use RefreshDatabase;

    private TeacherTrainingCourse $course;

    protected function setUp(): void
    {
        parent::setUp();
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $this->course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
    }

    public function test_show_returns_null_data_when_no_exam_configured_yet(): void
    {
        $viewer = $this->actorWithPermissions(['teacher_training_exams.view']);
        $this->actingAs($viewer, 'sanctum')
            ->getJson("/api/v1/teacher-training-courses/{$this->course->id}/exam")
            ->assertOk()
            ->assertJsonPath('data', null);
    }

    public function test_update_requires_the_update_permission_and_creates_on_first_save(): void
    {
        $denied = $this->actorWithNoPermissions();
        $this->actingAs($denied, 'sanctum')
            ->putJson("/api/v1/teacher-training-courses/{$this->course->id}/exam", ['pass_mark_percent' => 70])
            ->assertForbidden();

        $trainer = $this->actorWithPermissions(['teacher_training_exams.update']);
        $this->actingAs($trainer, 'sanctum')
            ->putJson("/api/v1/teacher-training-courses/{$this->course->id}/exam", ['pass_mark_percent' => 70, 'time_limit_minutes' => 20, 'max_attempts' => 3])
            ->assertOk()
            ->assertJsonPath('data.pass_mark_percent', 70)
            ->assertJsonPath('data.max_attempts', 3);

        $this->assertDatabaseCount('teacher_training_exams', 1);
    }

    public function test_publish_requires_the_publish_permission(): void
    {
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $this->course->id]);

        $denied = $this->actorWithNoPermissions();
        $this->actingAs($denied, 'sanctum')
            ->postJson("/api/v1/teacher-training-courses/{$this->course->id}/exam/publish")
            ->assertForbidden();

        $trainer = $this->actorWithPermissions(['teacher_training_exams.publish']);
        $this->actingAs($trainer, 'sanctum')
            ->postJson("/api/v1/teacher-training-courses/{$this->course->id}/exam/publish")
            ->assertOk()
            ->assertJsonPath('data.status', 'published');
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=TeacherTrainingExamControllerTest --compact`
Expected: FAIL.

- [ ] **Step 3: Create the Policy, FormRequest, and Resource**

```bash
php artisan make:policy TeacherTrainingExamPolicy --model=TeacherTrainingExam --no-interaction
php artisan make:request Api/V1/UpdateTeacherTrainingExamRequest --no-interaction
php artisan make:resource TeacherTrainingExamResource --no-interaction
```

```php
<?php

namespace App\Policies;

use Illuminate\Contracts\Auth\Authenticatable;

class TeacherTrainingExamPolicy
{
    // No model instance is passed to any of these — a course's exam may
    // not exist yet (update() upserts it), so these abilities are always
    // checked class-string style: can('update', TeacherTrainingExam::class).
    public function view(Authenticatable $user): bool
    {
        return $user->hasPermission('teacher_training_exams.view');
    }

    public function update(Authenticatable $user): bool
    {
        return $user->hasPermission('teacher_training_exams.update');
    }

    public function publish(Authenticatable $user): bool
    {
        return $user->hasPermission('teacher_training_exams.publish');
    }
}
```

```php
<?php

namespace App\Http\Requests\Api\V1;

use App\Models\TeacherTrainingExam;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTeacherTrainingExamRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', TeacherTrainingExam::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'pass_mark_percent' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'time_limit_minutes' => ['nullable', 'integer', 'min:1'],
            'max_attempts' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
```

```php
<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeacherTrainingExamResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'teacher_training_course_id' => $this->teacher_training_course_id,
            'pass_mark_percent' => $this->pass_mark_percent,
            'time_limit_minutes' => $this->time_limit_minutes,
            'max_attempts' => $this->max_attempts,
            'status' => $this->status,
            'questions' => TeacherTrainingExamQuestionResource::collection($this->whenLoaded('questions')),
        ];
    }
}
```

- [ ] **Step 4: Create the controller**

```bash
php artisan make:controller Api/V1/TeacherTrainingExamController --no-interaction
```

```php
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateTeacherTrainingExamRequest;
use App\Http\Resources\TeacherTrainingExamResource;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingExam;
use Illuminate\Http\JsonResponse;

class TeacherTrainingExamController extends Controller
{
    public function show(TeacherTrainingCourse $teacher_training_course): JsonResponse
    {
        $this->authorize('view', TeacherTrainingExam::class);

        $exam = $teacher_training_course->exam()->with('questions.options')->first();

        return response()->json(['data' => $exam ? new TeacherTrainingExamResource($exam) : null]);
    }

    public function update(UpdateTeacherTrainingExamRequest $request, TeacherTrainingCourse $teacher_training_course): JsonResponse
    {
        $this->authorize('update', TeacherTrainingExam::class);

        $exam = TeacherTrainingExam::updateOrCreate(
            ['teacher_training_course_id' => $teacher_training_course->id],
            $request->validated()
        );

        return response()->json(['data' => new TeacherTrainingExamResource($exam->load('questions.options'))]);
    }

    public function publish(TeacherTrainingCourse $teacher_training_course): JsonResponse
    {
        $this->authorize('publish', TeacherTrainingExam::class);

        $exam = $teacher_training_course->exam;
        abort_if($exam === null, 404);

        $exam->update(['status' => 'published']);

        return response()->json(['data' => new TeacherTrainingExamResource($exam->load('questions.options'))]);
    }
}
```

- [ ] **Step 5: Register routes**

In `backend/routes/api.php`, inside the `auth:sanctum` group:

```php
Route::get('/teacher-training-courses/{teacher_training_course}/exam', [TeacherTrainingExamController::class, 'show']);
Route::put('/teacher-training-courses/{teacher_training_course}/exam', [TeacherTrainingExamController::class, 'update']);
Route::post('/teacher-training-courses/{teacher_training_course}/exam/publish', [TeacherTrainingExamController::class, 'publish']);
```

- [ ] **Step 6: Run test to verify it passes**

Run: `php artisan test --filter=TeacherTrainingExamControllerTest --compact`
Expected: PASS

- [ ] **Step 7: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add -A
git commit -m "Add teacher training exam config show/update/publish endpoints"
```

---

### Task 16: Exam questions (with nested options)

**Files:**
- Create: `backend/app/Http/Requests/Api/V1/StoreTeacherTrainingExamQuestionRequest.php`
- Create: `backend/app/Http/Requests/Api/V1/UpdateTeacherTrainingExamQuestionRequest.php`
- Create: `backend/app/Http/Resources/TeacherTrainingExamQuestionResource.php`
- Create: `backend/app/Http/Controllers/Api/V1/TeacherTrainingExamQuestionController.php`
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/TeacherTrainingExamQuestionControllerTest.php`

**Interfaces:**
- Consumes: `TeacherTrainingExamQuestion`/`TeacherTrainingExamOption` (Task 8), reuses `TeacherTrainingExamPolicy::update()` (Task 15) — question/option management is covered by the same `teacher_training_exams.update` permission as the rest of exam config, per the spec.
- Produces: routes `POST /teacher-training-exam-questions`, `PUT/DELETE /teacher-training-exam-questions/{teacher_training_exam_question}` — consumed by the management frontend's question builder (Task 26).

- [ ] **Step 1: Write the failing test**

```bash
php artisan make:test --phpunit TeacherTrainingExamQuestionControllerTest --no-interaction
```

```php
<?php

namespace Tests\Feature;

use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingExam;
use App\Models\TeacherTrainingExamQuestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class TeacherTrainingExamQuestionControllerTest extends TestCase
{
    use CreatesAuthorizedActors;
    use RefreshDatabase;

    private TeacherTrainingExam $exam;

    protected function setUp(): void
    {
        parent::setUp();
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $this->exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id]);
    }

    private function payload(): array
    {
        return [
            'teacher_training_exam_id' => $this->exam->id,
            'question_text' => 'What is 2+2?',
            'marks' => 2,
            'options' => [
                ['option_text' => '3', 'is_correct' => false],
                ['option_text' => '4', 'is_correct' => true],
            ],
        ];
    }

    public function test_store_requires_the_update_permission(): void
    {
        $denied = $this->actorWithNoPermissions();
        $this->actingAs($denied, 'sanctum')
            ->postJson('/api/v1/teacher-training-exam-questions', $this->payload())
            ->assertForbidden();
    }

    public function test_store_creates_a_question_with_its_options(): void
    {
        $trainer = $this->actorWithPermissions(['teacher_training_exams.update']);

        $this->actingAs($trainer, 'sanctum')
            ->postJson('/api/v1/teacher-training-exam-questions', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.question_text', 'What is 2+2?')
            ->assertJsonCount(2, 'data.options')
            ->assertJsonPath('data.options.1.option_text', '4')
            ->assertJsonPath('data.options.1.is_correct', true);
    }

    public function test_store_rejects_a_question_with_no_correct_option(): void
    {
        $trainer = $this->actorWithPermissions(['teacher_training_exams.update']);
        $payload = $this->payload();
        $payload['options'] = [['option_text' => '3', 'is_correct' => false], ['option_text' => '5', 'is_correct' => false]];

        $this->actingAs($trainer, 'sanctum')
            ->postJson('/api/v1/teacher-training-exam-questions', $payload)
            ->assertUnprocessable();
    }

    public function test_update_replaces_options(): void
    {
        $trainer = $this->actorWithPermissions(['teacher_training_exams.update']);
        $question = TeacherTrainingExamQuestion::create(['teacher_training_exam_id' => $this->exam->id, 'question_text' => 'Old']);
        \App\Models\TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $question->id, 'option_text' => 'X', 'is_correct' => true]);

        $this->actingAs($trainer, 'sanctum')
            ->putJson("/api/v1/teacher-training-exam-questions/{$question->id}", [
                'question_text' => 'New',
                'options' => [['option_text' => 'Y', 'is_correct' => true], ['option_text' => 'Z', 'is_correct' => false]],
            ])
            ->assertOk()
            ->assertJsonPath('data.question_text', 'New')
            ->assertJsonCount(2, 'data.options');
    }

    public function test_destroy_requires_the_update_permission(): void
    {
        $question = TeacherTrainingExamQuestion::create(['teacher_training_exam_id' => $this->exam->id, 'question_text' => 'Q']);

        $denied = $this->actorWithNoPermissions();
        $this->actingAs($denied, 'sanctum')->deleteJson("/api/v1/teacher-training-exam-questions/{$question->id}")->assertForbidden();

        $trainer = $this->actorWithPermissions(['teacher_training_exams.update']);
        $this->actingAs($trainer, 'sanctum')->deleteJson("/api/v1/teacher-training-exam-questions/{$question->id}")->assertNoContent();
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=TeacherTrainingExamQuestionControllerTest --compact`
Expected: FAIL.

- [ ] **Step 3: Create the FormRequests and Resource**

```bash
php artisan make:request Api/V1/StoreTeacherTrainingExamQuestionRequest --no-interaction
php artisan make:request Api/V1/UpdateTeacherTrainingExamQuestionRequest --no-interaction
php artisan make:resource TeacherTrainingExamQuestionResource --no-interaction
```

```php
<?php

namespace App\Http\Requests\Api\V1;

use App\Models\TeacherTrainingExam;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTeacherTrainingExamQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', TeacherTrainingExam::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'teacher_training_exam_id' => ['required', 'integer', Rule::exists('teacher_training_exams', 'id')->withoutTrashed()],
            'question_text' => ['required', 'string'],
            'bn_question_text' => ['nullable', 'string'],
            'marks' => ['nullable', 'integer', 'min:1'],
            'order_index' => ['nullable', 'integer', 'min:0'],
            'options' => ['required', 'array', 'min:2'],
            'options.*.option_text' => ['required', 'string', 'max:255'],
            'options.*.bn_option_text' => ['nullable', 'string', 'max:255'],
            'options.*.is_correct' => ['required', 'boolean'],
            'options.*.order_index' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function withValidator(ValidatorContract $validator): void
    {
        $validator->after(function (ValidatorContract $validator) {
            $options = $this->input('options', []);
            if (! collect($options)->contains('is_correct', true)) {
                $validator->errors()->add('options', 'At least one option must be marked correct.');
            }
        });
    }
}
```

```php
<?php

namespace App\Http\Requests\Api\V1;

use App\Models\TeacherTrainingExam;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTeacherTrainingExamQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', TeacherTrainingExam::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'question_text' => ['sometimes', 'string'],
            'bn_question_text' => ['nullable', 'string'],
            'marks' => ['sometimes', 'integer', 'min:1'],
            'order_index' => ['sometimes', 'integer', 'min:0'],
            'options' => ['sometimes', 'array', 'min:2'],
            'options.*.option_text' => ['required_with:options', 'string', 'max:255'],
            'options.*.bn_option_text' => ['nullable', 'string', 'max:255'],
            'options.*.is_correct' => ['required_with:options', 'boolean'],
            'options.*.order_index' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function withValidator(ValidatorContract $validator): void
    {
        $validator->after(function (ValidatorContract $validator) {
            if (! $this->has('options')) {
                return;
            }

            $options = $this->input('options', []);
            if (! collect($options)->contains('is_correct', true)) {
                $validator->errors()->add('options', 'At least one option must be marked correct.');
            }
        });
    }
}
```

```php
<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeacherTrainingExamQuestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'teacher_training_exam_id' => $this->teacher_training_exam_id,
            'question_text' => $this->question_text,
            'bn_question_text' => $this->bn_question_text,
            'marks' => $this->marks,
            'order_index' => $this->order_index,
            'options' => $this->whenLoaded('options', fn () => $this->options->map(fn ($option) => [
                'id' => $option->id,
                'option_text' => $option->option_text,
                'bn_option_text' => $option->bn_option_text,
                'is_correct' => $option->is_correct,
                'order_index' => $option->order_index,
            ])),
        ];
    }
}
```

- [ ] **Step 4: Create the controller**

```bash
php artisan make:controller Api/V1/TeacherTrainingExamQuestionController --no-interaction
```

```php
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreTeacherTrainingExamQuestionRequest;
use App\Http\Requests\Api\V1\UpdateTeacherTrainingExamQuestionRequest;
use App\Http\Resources\TeacherTrainingExamQuestionResource;
use App\Models\TeacherTrainingExamOption;
use App\Models\TeacherTrainingExamQuestion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class TeacherTrainingExamQuestionController extends Controller
{
    public function store(StoreTeacherTrainingExamQuestionRequest $request): JsonResponse
    {
        $data = $request->validated();

        $question = TeacherTrainingExamQuestion::create([
            'teacher_training_exam_id' => $data['teacher_training_exam_id'],
            'question_text' => $data['question_text'],
            'bn_question_text' => $data['bn_question_text'] ?? null,
            'marks' => $data['marks'] ?? 1,
            'order_index' => $data['order_index'] ?? 0,
        ]);

        $this->replaceOptions($question, $data['options']);

        return response()->json(['data' => new TeacherTrainingExamQuestionResource($question->load('options'))], 201);
    }

    public function update(UpdateTeacherTrainingExamQuestionRequest $request, TeacherTrainingExamQuestion $teacher_training_exam_question): JsonResponse
    {
        $data = $request->validated();

        $teacher_training_exam_question->update(array_diff_key($data, ['options' => null]));

        if (array_key_exists('options', $data)) {
            $this->replaceOptions($teacher_training_exam_question, $data['options']);
        }

        return response()->json(['data' => new TeacherTrainingExamQuestionResource($teacher_training_exam_question->load('options'))]);
    }

    public function destroy(TeacherTrainingExamQuestion $teacher_training_exam_question): Response
    {
        // destroy() has no FormRequest of its own (unlike store()/update()),
        // so this is the only authorization check it gets — not a redundant
        // defense-in-depth duplicate like the ones in store()/update() below.
        $this->authorize('update', \App\Models\TeacherTrainingExam::class);

        $teacher_training_exam_question->delete();

        return response()->noContent();
    }

    private function replaceOptions(TeacherTrainingExamQuestion $question, array $options): void
    {
        $question->options()->delete();

        foreach ($options as $index => $option) {
            TeacherTrainingExamOption::create([
                'teacher_training_exam_question_id' => $question->id,
                'option_text' => $option['option_text'],
                'bn_option_text' => $option['bn_option_text'] ?? null,
                'is_correct' => $option['is_correct'],
                'order_index' => $option['order_index'] ?? $index,
            ]);
        }
    }
}
```

- [ ] **Step 5: Register routes**

In `backend/routes/api.php`, inside the `auth:sanctum` group:

```php
Route::apiResource('teacher-training-exam-questions', TeacherTrainingExamQuestionController::class)->only(['store', 'update', 'destroy']);
```

- [ ] **Step 6: Run test to verify it passes**

Run: `php artisan test --filter=TeacherTrainingExamQuestionControllerTest --compact`
Expected: PASS

- [ ] **Step 7: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add -A
git commit -m "Add teacher training exam question CRUD with nested options"
```

---

## Phase 4 — Teacher-facing API

### Task 17: My courses (list + detail)

**Files:**
- Modify: `backend/app/Policies/TeacherTrainingCoursePolicy.php` (add `viewMine()`)
- Create: `backend/app/Http/Controllers/Api/V1/TeacherTrainingMyCourseController.php`
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/TeacherTrainingMyCourseControllerTest.php`

**Interfaces:**
- Consumes: `TeacherTrainingAssignment`/`TeacherTrainingVideoProgress`/`TeacherTrainingCourseCompletion` (Tasks 5, 6, 10), `TeacherTrainingExam::isTakeableBy()` (Task 7), `TeacherTrainingMaterialResource` (Task 14).
- Produces: routes `GET /teacher-training/my-courses`, `GET /teacher-training-courses/{teacher_training_course}/mine` — consumed by the teacher portal's My Courses + course detail pages (Tasks 28–29).

- [ ] **Step 1: Write the failing test**

```bash
php artisan make:test --phpunit TeacherTrainingMyCourseControllerTest --no-interaction
```

```php
<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\TeacherTrainingAssignment;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingExam;
use App\Models\TeacherTrainingVideo;
use App\Models\TeacherTrainingVideoProgress;
use App\Models\TeacherUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAuthorizedActors;
use Tests\TestCase;

class TeacherTrainingMyCourseControllerTest extends TestCase
{
    use CreatesAuthorizedActors;
    use RefreshDatabase;

    public function test_index_lists_only_courses_the_teacher_is_assigned_to(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $assignedCourse = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Assigned', 'status' => 'published']);
        TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Not assigned', 'status' => 'published']);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);
        TeacherTrainingAssignment::create(['teacher_training_course_id' => $assignedCourse->id, 'teacher_user_id' => $teacher->id, 'assigned_at' => now()]);

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/teacher-training/my-courses')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Assigned');
    }

    public function test_show_is_forbidden_for_a_teacher_not_assigned_to_the_course(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course', 'status' => 'published']);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);

        $this->actingAs($teacher, 'sanctum')
            ->getJson("/api/v1/teacher-training-courses/{$course->id}/mine")
            ->assertForbidden();
    }

    public function test_show_includes_videos_progress_and_exam_lock_state(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course', 'status' => 'published']);
        $video = TeacherTrainingVideo::create(['teacher_training_course_id' => $course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'a', 'title' => 'Intro']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id, 'status' => 'published']);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);
        TeacherTrainingAssignment::create(['teacher_training_course_id' => $course->id, 'teacher_user_id' => $teacher->id, 'assigned_at' => now()]);

        $this->actingAs($teacher, 'sanctum')
            ->getJson("/api/v1/teacher-training-courses/{$course->id}/mine")
            ->assertOk()
            ->assertJsonPath('data.videos.0.id', $video->id)
            ->assertJsonPath('data.videos.0.progress_status', 'not_started')
            ->assertJsonPath('data.exam.is_takeable', false);

        TeacherTrainingVideoProgress::create(['teacher_training_video_id' => $video->id, 'teacher_user_id' => $teacher->id, 'status' => 'completed', 'completed_at' => now()]);

        $this->actingAs($teacher, 'sanctum')
            ->getJson("/api/v1/teacher-training-courses/{$course->id}/mine")
            ->assertOk()
            ->assertJsonPath('data.exam.is_takeable', true);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=TeacherTrainingMyCourseControllerTest --compact`
Expected: FAIL.

- [ ] **Step 3: Add `viewMine()` to the Policy**

In `backend/app/Policies/TeacherTrainingCoursePolicy.php`, add (with `use App\Models\TeacherTrainingAssignment;` and `use App\Models\TeacherUser;` at the top):

```php
public function viewMine(Authenticatable $user, TeacherTrainingCourse $course): bool
{
    return $user instanceof TeacherUser
        && TeacherTrainingAssignment::where('teacher_training_course_id', $course->id)
            ->where('teacher_user_id', $user->id)
            ->exists();
}
```

- [ ] **Step 4: Create the controller**

```bash
php artisan make:controller Api/V1/TeacherTrainingMyCourseController --no-interaction
```

```php
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\TeacherTrainingMaterialResource;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseCompletion;
use App\Models\TeacherTrainingVideoProgress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TeacherTrainingMyCourseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $teacher = $request->user('sanctum');

        $courses = TeacherTrainingCourse::query()
            ->whereHas('assignments', fn ($query) => $query->where('teacher_user_id', $teacher->id))
            ->with('level')
            ->get()
            ->map(function (TeacherTrainingCourse $course) use ($teacher) {
                $enabledVideoIds = $course->videos()->where('is_enabled', true)->pluck('id');
                $completedCount = TeacherTrainingVideoProgress::where('teacher_user_id', $teacher->id)
                    ->whereIn('teacher_training_video_id', $enabledVideoIds)
                    ->where('status', 'completed')
                    ->count();

                return [
                    'id' => $course->id,
                    'title' => $course->title,
                    'bn_title' => $course->bn_title,
                    'level' => $course->level,
                    'video_progress_percent' => $enabledVideoIds->isEmpty() ? 100 : (int) round($completedCount / $enabledVideoIds->count() * 100),
                    'completed' => TeacherTrainingCourseCompletion::where('teacher_training_course_id', $course->id)
                        ->where('teacher_user_id', $teacher->id)
                        ->exists(),
                ];
            });

        return response()->json(['data' => $courses]);
    }

    public function show(Request $request, TeacherTrainingCourse $teacher_training_course): JsonResponse
    {
        $this->authorize('viewMine', $teacher_training_course);

        $teacher = $request->user('sanctum');

        $videos = $teacher_training_course->videos()->where('is_enabled', true)->with('materials')->get()
            ->map(function ($video) use ($teacher) {
                $progress = TeacherTrainingVideoProgress::where('teacher_training_video_id', $video->id)
                    ->where('teacher_user_id', $teacher->id)
                    ->first();

                return [
                    'id' => $video->id,
                    'source_type' => $video->source_type,
                    'youtube_video_id' => $video->youtube_video_id,
                    'title' => $video->title,
                    'bn_title' => $video->bn_title,
                    'duration_seconds' => $video->duration_seconds,
                    'completion_threshold_percent' => $video->completion_threshold_percent,
                    'materials' => TeacherTrainingMaterialResource::collection($video->materials),
                    'progress_status' => $progress->status ?? 'not_started',
                    'max_position_seconds' => $progress->max_position_seconds ?? 0,
                ];
            });

        $exam = $teacher_training_course->exam;

        return response()->json(['data' => [
            'id' => $teacher_training_course->id,
            'title' => $teacher_training_course->title,
            'bn_title' => $teacher_training_course->bn_title,
            'videos' => $videos,
            'exam' => $exam ? [
                'id' => $exam->id,
                'pass_mark_percent' => $exam->pass_mark_percent,
                'time_limit_minutes' => $exam->time_limit_minutes,
                'max_attempts' => $exam->max_attempts,
                'is_takeable' => $exam->isTakeableBy($teacher),
                'content_complete' => $teacher_training_course->isContentCompleteFor($teacher),
                'attempts_used' => $exam->attempts()->where('teacher_user_id', $teacher->id)->count(),
            ] : null,
        ]]);
    }
}
```

- [ ] **Step 5: Register routes**

In `backend/routes/api.php`, inside the `auth:sanctum` group:

```php
Route::get('/teacher-training/my-courses', [TeacherTrainingMyCourseController::class, 'index']);
Route::get('/teacher-training-courses/{teacher_training_course}/mine', [TeacherTrainingMyCourseController::class, 'show']);
```

- [ ] **Step 6: Run test to verify it passes**

Run: `php artisan test --filter=TeacherTrainingMyCourseControllerTest --compact`
Expected: PASS

- [ ] **Step 7: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add -A
git commit -m "Add teacher-facing my-courses list and course detail endpoints"
```

---

### Task 18: Video progress tracking

**Files:**
- Create: `backend/app/Http/Controllers/Api/V1/TeacherTrainingVideoProgressController.php`
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/TeacherTrainingVideoProgressControllerTest.php`

**Interfaces:**
- Consumes: `TeacherTrainingVideoProgress`/`TeacherTrainingAssignment` (Tasks 5–6).
- Produces: route `POST /teacher-training-videos/{teacher_training_video}/progress` — consumed by the teacher portal's video player (Task 30). Flips `status` to `completed` once `max_position_seconds` crosses the video's `completion_threshold_percent` of `duration_seconds`.

- [ ] **Step 1: Write the failing test**

```bash
php artisan make:test --phpunit TeacherTrainingVideoProgressControllerTest --no-interaction
```

```php
<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\TeacherTrainingAssignment;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingVideo;
use App\Models\TeacherUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTrainingVideoProgressControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_is_forbidden_for_a_teacher_not_assigned_to_the_courses_course(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $video = TeacherTrainingVideo::create(['teacher_training_course_id' => $course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'a', 'title' => 'Intro', 'duration_seconds' => 100]);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher-training-videos/{$video->id}/progress", ['max_position_seconds' => 10])
            ->assertForbidden();
    }

    public function test_store_updates_progress_and_flips_to_completed_at_threshold(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $video = TeacherTrainingVideo::create(['teacher_training_course_id' => $course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'a', 'title' => 'Intro', 'duration_seconds' => 100, 'completion_threshold_percent' => 90]);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);
        TeacherTrainingAssignment::create(['teacher_training_course_id' => $course->id, 'teacher_user_id' => $teacher->id, 'assigned_at' => now()]);

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher-training-videos/{$video->id}/progress", ['max_position_seconds' => 50])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress');

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher-training-videos/{$video->id}/progress", ['max_position_seconds' => 95])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');

        $this->assertDatabaseHas('teacher_training_video_progress', [
            'teacher_training_video_id' => $video->id, 'teacher_user_id' => $teacher->id, 'status' => 'completed', 'max_position_seconds' => 95,
        ]);
    }

    public function test_store_never_decreases_max_position(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $video = TeacherTrainingVideo::create(['teacher_training_course_id' => $course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'a', 'title' => 'Intro', 'duration_seconds' => 100]);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);
        TeacherTrainingAssignment::create(['teacher_training_course_id' => $course->id, 'teacher_user_id' => $teacher->id, 'assigned_at' => now()]);

        $this->actingAs($teacher, 'sanctum')->postJson("/api/v1/teacher-training-videos/{$video->id}/progress", ['max_position_seconds' => 80]);
        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher-training-videos/{$video->id}/progress", ['max_position_seconds' => 30])
            ->assertOk()
            ->assertJsonPath('data.max_position_seconds', 80);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=TeacherTrainingVideoProgressControllerTest --compact`
Expected: FAIL.

- [ ] **Step 3: Create the controller**

```bash
php artisan make:controller Api/V1/TeacherTrainingVideoProgressController --no-interaction
```

```php
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\TeacherTrainingAssignment;
use App\Models\TeacherTrainingVideo;
use App\Models\TeacherTrainingVideoProgress;
use App\Models\TeacherUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TeacherTrainingVideoProgressController extends Controller
{
    public function store(Request $request, TeacherTrainingVideo $teacher_training_video): JsonResponse
    {
        $teacher = $request->user('sanctum');
        abort_if(! $teacher instanceof TeacherUser, 403);
        abort_if(
            ! TeacherTrainingAssignment::where('teacher_training_course_id', $teacher_training_video->teacher_training_course_id)
                ->where('teacher_user_id', $teacher->id)
                ->exists(),
            403
        );

        $request->validate(['max_position_seconds' => ['required', 'integer', 'min:0']]);

        $progress = TeacherTrainingVideoProgress::firstOrNew([
            'teacher_training_video_id' => $teacher_training_video->id,
            'teacher_user_id' => $teacher->id,
        ]);

        $wasNew = ! $progress->exists;
        $progress->max_position_seconds = max($progress->max_position_seconds ?? 0, $request->integer('max_position_seconds'));

        if ($wasNew) {
            $progress->started_at = now();
        }

        $thresholdSeconds = $teacher_training_video->duration_seconds
            ? $teacher_training_video->duration_seconds * $teacher_training_video->completion_threshold_percent / 100
            : null;

        if ($thresholdSeconds !== null && $progress->max_position_seconds >= $thresholdSeconds) {
            if ($progress->status !== 'completed') {
                $progress->completed_at = now();
            }
            $progress->status = 'completed';
        } elseif ($progress->status !== 'completed') {
            $progress->status = 'in_progress';
        }

        $progress->save();

        return response()->json(['data' => [
            'status' => $progress->status,
            'max_position_seconds' => $progress->max_position_seconds,
        ]]);
    }
}
```

- [ ] **Step 4: Register route**

In `backend/routes/api.php`, inside the `auth:sanctum` group:

```php
Route::post('/teacher-training-videos/{teacher_training_video}/progress', [TeacherTrainingVideoProgressController::class, 'store']);
```

- [ ] **Step 5: Run test to verify it passes**

Run: `php artisan test --filter=TeacherTrainingVideoProgressControllerTest --compact`
Expected: PASS

- [ ] **Step 6: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add -A
git commit -m "Add teacher training video progress tracking endpoint"
```

---

### Task 19: Exam attempts (start, answer, submit)

**Files:**
- Create: `backend/app/Policies/TeacherTrainingExamAttemptPolicy.php`
- Create: `backend/app/Http/Resources/TeacherTrainingExamAttemptResource.php`
- Create: `backend/app/Http/Controllers/Api/V1/TeacherTrainingExamAttemptController.php`
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/TeacherTrainingExamAttemptControllerTest.php`

**Interfaces:**
- Consumes: `TeacherTrainingExam::isTakeableBy()` (Task 7), `TeacherTrainingExamAttempt::finalize()`/`finalizeIfExpired()` (Task 9), `TeacherTrainingCourseCompletionService::evaluate()` (Task 10).
- Produces: routes `POST /teacher-training-exams/{teacher_training_exam}/attempts`, `PUT /teacher-training-exam-attempts/{teacher_training_exam_attempt}/answers/{teacher_training_exam_question}`, `POST /teacher-training-exam-attempts/{teacher_training_exam_attempt}/submit` — consumed by the teacher portal's exam runner (Task 31). The `start` response deliberately omits `is_correct` on every option (the attempt is still in progress); `submit`'s response uses `TeacherTrainingExamAttemptResource`, which only ever exposes the scored totals, never per-question correctness — this module has no "review your answers" screen in scope.

- [ ] **Step 1: Write the failing test**

```bash
php artisan make:test --phpunit TeacherTrainingExamAttemptControllerTest --no-interaction
```

```php
<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\TeacherTrainingCertificate;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseLevel;
use App\Models\TeacherTrainingExam;
use App\Models\TeacherTrainingExamOption;
use App\Models\TeacherTrainingExamQuestion;
use App\Models\TeacherUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTrainingExamAttemptControllerTest extends TestCase
{
    use RefreshDatabase;

    private function makeTeacher(): TeacherUser
    {
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);

        return TeacherUser::factory()->create(['role_id' => $role->id]);
    }

    public function test_start_is_forbidden_when_exam_is_not_takeable(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id, 'status' => 'draft']);
        $teacher = $this->makeTeacher();

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher-training-exams/{$exam->id}/attempts")
            ->assertForbidden();
    }

    public function test_start_snapshots_questions_and_hides_correct_answers(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id, 'status' => 'published']);
        $question = TeacherTrainingExamQuestion::create(['teacher_training_exam_id' => $exam->id, 'question_text' => 'Q', 'marks' => 1]);
        TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $question->id, 'option_text' => 'A', 'is_correct' => true]);
        $teacher = $this->makeTeacher();

        $response = $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher-training-exams/{$exam->id}/attempts")
            ->assertCreated()
            ->assertJsonCount(1, 'data.questions')
            ->assertJsonMissingPath('data.questions.0.options.0.is_correct');

        $this->assertDatabaseHas('teacher_training_exam_attempts', [
            'teacher_training_exam_id' => $exam->id, 'teacher_user_id' => $teacher->id, 'attempt_number' => 1,
        ]);
    }

    public function test_full_flow_answer_then_submit_passes_and_issues_a_certificate(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id, 'status' => 'published', 'pass_mark_percent' => 50]);
        $question = TeacherTrainingExamQuestion::create(['teacher_training_exam_id' => $exam->id, 'question_text' => 'Q', 'marks' => 1]);
        $correct = TeacherTrainingExamOption::create(['teacher_training_exam_question_id' => $question->id, 'option_text' => 'A', 'is_correct' => true]);
        $teacher = $this->makeTeacher();

        $start = $this->actingAs($teacher, 'sanctum')->postJson("/api/v1/teacher-training-exams/{$exam->id}/attempts")->json('data');
        $attemptId = $start['id'];

        $this->actingAs($teacher, 'sanctum')
            ->putJson("/api/v1/teacher-training-exam-attempts/{$attemptId}/answers/{$question->id}", ['selected_option_ids' => [$correct->id]])
            ->assertOk();

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/v1/teacher-training-exam-attempts/{$attemptId}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.passed', true)
            ->assertJsonPath('data.score', 1);

        $this->assertSame(1, TeacherTrainingCertificate::where('teacher_user_id', $teacher->id)->count());
    }

    public function test_cannot_answer_or_submit_someone_elses_attempt(): void
    {
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $exam = TeacherTrainingExam::create(['teacher_training_course_id' => $course->id, 'status' => 'published']);
        $question = TeacherTrainingExamQuestion::create(['teacher_training_exam_id' => $exam->id, 'question_text' => 'Q', 'marks' => 1]);
        $owner = $this->makeTeacher();
        $intruder = $this->makeTeacher();

        $start = $this->actingAs($owner, 'sanctum')->postJson("/api/v1/teacher-training-exams/{$exam->id}/attempts")->json('data');

        $this->actingAs($intruder, 'sanctum')
            ->postJson("/api/v1/teacher-training-exam-attempts/{$start['id']}/submit")
            ->assertForbidden();
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=TeacherTrainingExamAttemptControllerTest --compact`
Expected: FAIL.

- [ ] **Step 3: Create the Policy and Resource**

```bash
php artisan make:policy TeacherTrainingExamAttemptPolicy --model=TeacherTrainingExamAttempt --no-interaction
php artisan make:resource TeacherTrainingExamAttemptResource --no-interaction
```

```php
<?php

namespace App\Policies;

use App\Models\TeacherTrainingExamAttempt;
use App\Models\TeacherUser;
use Illuminate\Contracts\Auth\Authenticatable;

class TeacherTrainingExamAttemptPolicy
{
    public function view(Authenticatable $user, TeacherTrainingExamAttempt $attempt): bool
    {
        return $user instanceof TeacherUser && $attempt->teacher_user_id === $user->id;
    }

    public function update(Authenticatable $user, TeacherTrainingExamAttempt $attempt): bool
    {
        return $this->view($user, $attempt);
    }
}
```

```php
<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeacherTrainingExamAttemptResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'teacher_training_exam_id' => $this->teacher_training_exam_id,
            'status' => $this->status,
            'score' => $this->score,
            'total_possible_marks' => $this->total_possible_marks,
            'passed' => $this->passed,
            'started_at' => $this->started_at,
            'submitted_at' => $this->submitted_at,
        ];
    }
}
```

- [ ] **Step 4: Create the controller**

```bash
php artisan make:controller Api/V1/TeacherTrainingExamAttemptController --no-interaction
```

```php
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\TeacherTrainingExamAttemptResource;
use App\Models\TeacherTrainingExam;
use App\Models\TeacherTrainingExamAttempt;
use App\Models\TeacherTrainingExamAttemptAnswer;
use App\Models\TeacherTrainingExamAttemptQuestion;
use App\Models\TeacherTrainingExamQuestion;
use App\Models\TeacherUser;
use App\Services\TeacherTrainingCourseCompletionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TeacherTrainingExamAttemptController extends Controller
{
    public function start(Request $request, TeacherTrainingExam $teacher_training_exam): JsonResponse
    {
        $teacher = $request->user('sanctum');
        abort_if(! $teacher instanceof TeacherUser, 403);
        abort_if(! $teacher_training_exam->isTakeableBy($teacher), 403);

        $attemptNumber = $teacher_training_exam->attempts()->where('teacher_user_id', $teacher->id)->count() + 1;

        $attempt = TeacherTrainingExamAttempt::create([
            'teacher_training_exam_id' => $teacher_training_exam->id,
            'teacher_user_id' => $teacher->id,
            'attempt_number' => $attemptNumber,
            'started_at' => now(),
        ]);

        $questions = $teacher_training_exam->questions()->with('options')->get();

        foreach ($questions as $index => $question) {
            TeacherTrainingExamAttemptQuestion::create([
                'teacher_training_exam_attempt_id' => $attempt->id,
                'teacher_training_exam_question_id' => $question->id,
                'order_index' => $question->order_index ?: $index,
                'marks' => $question->marks,
            ]);
        }

        return response()->json(['data' => [
            'id' => $attempt->id,
            'status' => $attempt->status,
            'started_at' => $attempt->started_at,
            'time_limit_minutes' => $teacher_training_exam->time_limit_minutes,
            'questions' => $questions->map(fn (TeacherTrainingExamQuestion $question) => [
                'id' => $question->id,
                'question_text' => $question->question_text,
                'bn_question_text' => $question->bn_question_text,
                'marks' => $question->marks,
                'options' => $question->options->map(fn ($option) => [
                    'id' => $option->id,
                    'option_text' => $option->option_text,
                    'bn_option_text' => $option->bn_option_text,
                ])->values(),
            ])->values(),
        ]], 201);
    }

    public function saveAnswer(Request $request, TeacherTrainingExamAttempt $teacher_training_exam_attempt, TeacherTrainingExamQuestion $teacher_training_exam_question): JsonResponse
    {
        $this->authorize('update', $teacher_training_exam_attempt);

        $teacher_training_exam_attempt->finalizeIfExpired();
        abort_if($teacher_training_exam_attempt->refresh()->status !== 'in_progress', 422);

        $request->validate(['selected_option_ids' => ['array']]);

        TeacherTrainingExamAttemptAnswer::updateOrCreate(
            [
                'teacher_training_exam_attempt_id' => $teacher_training_exam_attempt->id,
                'teacher_training_exam_question_id' => $teacher_training_exam_question->id,
            ],
            ['selected_option_ids' => $request->input('selected_option_ids', [])]
        );

        return response()->json(['data' => ['saved' => true]]);
    }

    public function submit(TeacherTrainingExamAttempt $teacher_training_exam_attempt): JsonResponse
    {
        $this->authorize('update', $teacher_training_exam_attempt);

        if ($teacher_training_exam_attempt->status === 'in_progress') {
            $teacher_training_exam_attempt->finalize();
        }

        app(TeacherTrainingCourseCompletionService::class)->evaluate($teacher_training_exam_attempt->refresh());

        return response()->json(['data' => new TeacherTrainingExamAttemptResource($teacher_training_exam_attempt)]);
    }
}
```

- [ ] **Step 5: Register routes**

In `backend/routes/api.php`, inside the `auth:sanctum` group:

```php
Route::post('/teacher-training-exams/{teacher_training_exam}/attempts', [TeacherTrainingExamAttemptController::class, 'start']);
Route::put('/teacher-training-exam-attempts/{teacher_training_exam_attempt}/answers/{teacher_training_exam_question}', [TeacherTrainingExamAttemptController::class, 'saveAnswer']);
Route::post('/teacher-training-exam-attempts/{teacher_training_exam_attempt}/submit', [TeacherTrainingExamAttemptController::class, 'submit']);
```

- [ ] **Step 6: Run test to verify it passes**

Run: `php artisan test --filter=TeacherTrainingExamAttemptControllerTest --compact`
Expected: PASS

- [ ] **Step 7: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add -A
git commit -m "Add teacher training exam attempt start/answer/submit endpoints"
```

---

### Task 20: Certificates

**Files:**
- Create: `backend/app/Policies/TeacherTrainingCertificatePolicy.php`
- Create: `backend/app/Http/Resources/TeacherTrainingCertificateResource.php`
- Create: `backend/app/Http/Controllers/Api/V1/TeacherTrainingCertificateController.php`
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/TeacherTrainingCertificateControllerTest.php`

**Interfaces:**
- Consumes: `TeacherTrainingCertificate` (Task 10).
- Produces: routes `GET /teacher-training/certificates/mine`, `GET /teacher-training-certificates/{teacher_training_certificate}` — consumed by the teacher portal's My Certificates + printable certificate pages (Task 32).

- [ ] **Step 1: Write the failing test**

```bash
php artisan make:test --phpunit TeacherTrainingCertificateControllerTest --no-interaction
```

```php
<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\TeacherTrainingCertificate;
use App\Models\TeacherTrainingCourse;
use App\Models\TeacherTrainingCourseCompletion;
use App\Models\TeacherTrainingCourseLevel;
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
        $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
        $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course']);
        $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
        $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);
        $completion = TeacherTrainingCourseCompletion::create([
            'teacher_training_course_id' => $course->id, 'teacher_user_id' => $teacher->id,
            'teacher_training_exam_attempt_id' => 1, 'completed_at' => now(),
        ]);
        $certificate = TeacherTrainingCertificate::create([
            'teacher_training_course_completion_id' => $completion->id, 'teacher_user_id' => $teacher->id,
            'teacher_training_course_id' => $course->id, 'certificate_number' => 'TTC-000001',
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
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=TeacherTrainingCertificateControllerTest --compact`
Expected: FAIL.

- [ ] **Step 3: Create the Policy and Resource**

```bash
php artisan make:policy TeacherTrainingCertificatePolicy --model=TeacherTrainingCertificate --no-interaction
php artisan make:resource TeacherTrainingCertificateResource --no-interaction
```

```php
<?php

namespace App\Policies;

use App\Models\TeacherTrainingCertificate;
use App\Models\TeacherUser;
use Illuminate\Contracts\Auth\Authenticatable;

class TeacherTrainingCertificatePolicy
{
    public function view(Authenticatable $user, TeacherTrainingCertificate $certificate): bool
    {
        if ($user instanceof TeacherUser) {
            return $certificate->teacher_user_id === $user->id;
        }

        return $user->hasPermission('teacher_training_courses.view');
    }
}
```

```php
<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeacherTrainingCertificateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'certificate_number' => $this->certificate_number,
            'score_percent' => $this->score_percent,
            'issued_at' => $this->issued_at,
            'course_title' => $this->whenLoaded('course', fn () => $this->course->title),
            'teacher_name' => $this->whenLoaded('teacher', fn () => $this->teacher->name),
        ];
    }
}
```

- [ ] **Step 4: Create the controller**

```bash
php artisan make:controller Api/V1/TeacherTrainingCertificateController --no-interaction
```

```php
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\TeacherTrainingCertificateResource;
use App\Models\TeacherTrainingCertificate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TeacherTrainingCertificateController extends Controller
{
    public function mine(Request $request): JsonResponse
    {
        $teacher = $request->user('sanctum');

        $certificates = TeacherTrainingCertificate::where('teacher_user_id', $teacher->id)
            ->with('course')
            ->latest('issued_at')
            ->get();

        return response()->json(['data' => TeacherTrainingCertificateResource::collection($certificates)]);
    }

    public function show(TeacherTrainingCertificate $teacher_training_certificate): JsonResponse
    {
        $this->authorize('view', $teacher_training_certificate);

        return response()->json(['data' => new TeacherTrainingCertificateResource($teacher_training_certificate->load(['course', 'teacher']))]);
    }
}
```

- [ ] **Step 5: Register routes**

In `backend/routes/api.php`, inside the `auth:sanctum` group:

```php
Route::get('/teacher-training/certificates/mine', [TeacherTrainingCertificateController::class, 'mine']);
Route::get('/teacher-training-certificates/{teacher_training_certificate}', [TeacherTrainingCertificateController::class, 'show']);
```

- [ ] **Step 6: Run test to verify it passes**

Run: `php artisan test --filter=TeacherTrainingCertificateControllerTest --compact`
Expected: PASS

- [ ] **Step 7: Run the full backend suite once to confirm no regressions across the whole module**

Run: `php artisan test --compact`
Expected: PASS (all prior tasks' tests plus this one, nothing broken).

- [ ] **Step 8: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add -A
git commit -m "Add teacher training certificate list and detail endpoints"
```

---

## Phase 5 — Frontend API client

### Task 21: `@ttla/api-client` functions for every teacher-training endpoint

**Files:**
- Modify: `frontend/packages/api-client/src/index.ts`

**Interfaces:**
- Consumes: every route registered in Tasks 1, 11–20.
- Produces: all TypeScript types and functions listed below, imported as `from '@ttla/api-client'` by every frontend task from here on (22–32).

No backend route is added or changed here, so there's no failing-test cycle to drive this task (this codebase has no frontend unit tests for `api-client` functions — they're exercised indirectly through the pages that call them in later tasks). Verification for this task is a clean TypeScript compile.

- [ ] **Step 1: Add the types and functions**

Append to `frontend/packages/api-client/src/index.ts` (matching the existing file's style — `listGeo`/`createGeo`/`updateGeo`/`deleteGeo` generics, `multipartHeaders` for file uploads, `buildQuery` for query strings — all already defined earlier in this file):

```ts
// --- Teacher Training & Development module ---

export interface TeacherTrainingCourseLevel {
  id: number
  code: string
  name: string
  bn_name: string | null
  sort_order: number
}

export interface TeacherTrainingMaterial {
  id: number
  teacher_training_video_id: number
  type: 'pdf' | 'note'
  title: string | null
  original_filename: string
  mime_type: string
  size_bytes: number
  order_index: number
}

export interface TeacherTrainingVideo {
  id: number
  teacher_training_course_id: number
  source_type: 'youtube' | 'upload'
  youtube_video_id: string | null
  mime_type: string | null
  size_bytes: number | null
  title: string
  bn_title: string | null
  description: string | null
  duration_seconds: number | null
  completion_threshold_percent: number
  order_index: number
  is_enabled: boolean
  materials?: TeacherTrainingMaterial[]
}

export interface TeacherTrainingExamOption {
  id: number
  option_text: string
  bn_option_text: string | null
  is_correct: boolean
  order_index: number
}

export interface TeacherTrainingExamQuestion {
  id: number
  teacher_training_exam_id: number
  question_text: string
  bn_question_text: string | null
  marks: number
  order_index: number
  options?: TeacherTrainingExamOption[]
}

export interface TeacherTrainingExam {
  id: number
  teacher_training_course_id: number
  pass_mark_percent: number
  time_limit_minutes: number | null
  max_attempts: number | null
  status: 'draft' | 'published'
  questions?: TeacherTrainingExamQuestion[]
}

export interface TeacherTrainingCourse {
  id: number
  teacher_training_course_level_id: number
  level?: TeacherTrainingCourseLevel
  title: string
  bn_title: string | null
  description: string | null
  bn_description: string | null
  status: 'draft' | 'published' | 'archived'
  published_at: string | null
}

export interface TeacherTrainingCourseProgressRow {
  teacher_user_id: number
  teacher_name: string | null
  video_progress_percent: number
  attempt_count: number
  passed: boolean
}

export interface TeacherTrainingMyCourse {
  id: number
  title: string
  bn_title: string | null
  level: TeacherTrainingCourseLevel
  video_progress_percent: number
  completed: boolean
}

export interface TeacherTrainingMyCourseVideo {
  id: number
  source_type: 'youtube' | 'upload'
  youtube_video_id: string | null
  title: string
  bn_title: string | null
  duration_seconds: number | null
  completion_threshold_percent: number
  materials: TeacherTrainingMaterial[]
  progress_status: 'not_started' | 'in_progress' | 'completed'
  max_position_seconds: number
}

export interface TeacherTrainingMyCourseExam {
  id: number
  pass_mark_percent: number
  time_limit_minutes: number | null
  max_attempts: number | null
  is_takeable: boolean
  content_complete: boolean
  attempts_used: number
}

export interface TeacherTrainingMyCourseDetail {
  id: number
  title: string
  bn_title: string | null
  videos: TeacherTrainingMyCourseVideo[]
  exam: TeacherTrainingMyCourseExam | null
}

export interface TeacherTrainingStartedAttemptQuestion {
  id: number
  question_text: string
  bn_question_text: string | null
  marks: number
  options: { id: number; option_text: string; bn_option_text: string | null }[]
}

export interface TeacherTrainingStartedAttempt {
  id: number
  status: string
  started_at: string
  time_limit_minutes: number | null
  questions: TeacherTrainingStartedAttemptQuestion[]
}

export interface TeacherTrainingExamAttemptResult {
  id: number
  teacher_training_exam_id: number
  status: string
  score: number | null
  total_possible_marks: number | null
  passed: boolean | null
  started_at: string
  submitted_at: string | null
}

export interface TeacherTrainingCertificate {
  id: number
  certificate_number: string
  score_percent: number
  issued_at: string
  course_title?: string
  teacher_name?: string
}

export function listTeacherTrainingCourseLevels(token: string): Promise<{ data: TeacherTrainingCourseLevel[] }> {
  return apiFetch('/teacher-training/course-levels', { headers: authHeaders(token) })
}

export function listTeacherTrainingCourses(token: string): Promise<{ data: TeacherTrainingCourse[] }> {
  return apiFetch('/teacher-training-courses', { headers: authHeaders(token) })
}

export interface TeacherTrainingCoursePayload {
  teacher_training_course_level_id: number
  title: string
  bn_title?: string
  description?: string
  bn_description?: string
}

export function createTeacherTrainingCourse(payload: TeacherTrainingCoursePayload, token: string): Promise<{ data: TeacherTrainingCourse }> {
  return createGeo('teacher-training-courses', payload, token)
}

export function updateTeacherTrainingCourse(id: number, payload: Partial<TeacherTrainingCoursePayload>, token: string): Promise<{ data: TeacherTrainingCourse }> {
  return apiFetch(`/teacher-training-courses/${id}`, { method: 'PUT', headers: authHeaders(token), body: JSON.stringify(payload) })
}

export function deleteTeacherTrainingCourse(id: number, token: string): Promise<void> {
  return deleteGeo('teacher-training-courses', id, token)
}

export function publishTeacherTrainingCourse(id: number, token: string): Promise<{ data: TeacherTrainingCourse }> {
  return apiFetch(`/teacher-training-courses/${id}/publish`, { method: 'POST', headers: authHeaders(token) })
}

export function getTeacherTrainingCourseProgress(id: number, token: string): Promise<{ data: TeacherTrainingCourseProgressRow[] }> {
  return apiFetch(`/teacher-training-courses/${id}/progress`, { headers: authHeaders(token) })
}

export function createTeacherTrainingVideo(formData: FormData, token: string): Promise<{ data: TeacherTrainingVideo }> {
  return apiFetch('/teacher-training-videos', { method: 'POST', headers: multipartHeaders(token), body: formData })
}

export function updateTeacherTrainingVideo(id: number, formData: FormData, token: string): Promise<{ data: TeacherTrainingVideo }> {
  formData.append('_method', 'PATCH')
  return apiFetch(`/teacher-training-videos/${id}`, { method: 'POST', headers: multipartHeaders(token), body: formData })
}

export function deleteTeacherTrainingVideo(id: number, token: string): Promise<void> {
  return deleteGeo('teacher-training-videos', id, token)
}

export function createTeacherTrainingMaterial(formData: FormData, token: string): Promise<{ data: TeacherTrainingMaterial }> {
  return apiFetch('/teacher-training-materials', { method: 'POST', headers: multipartHeaders(token), body: formData })
}

export function deleteTeacherTrainingMaterial(id: number, token: string): Promise<void> {
  return deleteGeo('teacher-training-materials', id, token)
}

export function getTeacherTrainingExam(courseId: number, token: string): Promise<{ data: TeacherTrainingExam | null }> {
  return apiFetch(`/teacher-training-courses/${courseId}/exam`, { headers: authHeaders(token) })
}

export interface TeacherTrainingExamPayload {
  pass_mark_percent?: number
  time_limit_minutes?: number | null
  max_attempts?: number | null
}

export function updateTeacherTrainingExam(courseId: number, payload: TeacherTrainingExamPayload, token: string): Promise<{ data: TeacherTrainingExam }> {
  return apiFetch(`/teacher-training-courses/${courseId}/exam`, { method: 'PUT', headers: authHeaders(token), body: JSON.stringify(payload) })
}

export function publishTeacherTrainingExam(courseId: number, token: string): Promise<{ data: TeacherTrainingExam }> {
  return apiFetch(`/teacher-training-courses/${courseId}/exam/publish`, { method: 'POST', headers: authHeaders(token) })
}

export interface TeacherTrainingExamQuestionPayload {
  teacher_training_exam_id?: number
  question_text: string
  bn_question_text?: string
  marks?: number
  order_index?: number
  options: { option_text: string; bn_option_text?: string; is_correct: boolean; order_index?: number }[]
}

export function createTeacherTrainingExamQuestion(payload: TeacherTrainingExamQuestionPayload, token: string): Promise<{ data: TeacherTrainingExamQuestion }> {
  return createGeo('teacher-training-exam-questions', payload, token)
}

export function updateTeacherTrainingExamQuestion(id: number, payload: Partial<TeacherTrainingExamQuestionPayload>, token: string): Promise<{ data: TeacherTrainingExamQuestion }> {
  return apiFetch(`/teacher-training-exam-questions/${id}`, { method: 'PUT', headers: authHeaders(token), body: JSON.stringify(payload) })
}

export function deleteTeacherTrainingExamQuestion(id: number, token: string): Promise<void> {
  return deleteGeo('teacher-training-exam-questions', id, token)
}

export function listMyTeacherTrainingCourses(token: string): Promise<{ data: TeacherTrainingMyCourse[] }> {
  return apiFetch('/teacher-training/my-courses', { headers: authHeaders(token) })
}

export function getMyTeacherTrainingCourse(courseId: number, token: string): Promise<{ data: TeacherTrainingMyCourseDetail }> {
  return apiFetch(`/teacher-training-courses/${courseId}/mine`, { headers: authHeaders(token) })
}

export function saveTeacherTrainingVideoProgress(videoId: number, maxPositionSeconds: number, token: string): Promise<{ data: { status: string; max_position_seconds: number } }> {
  return apiFetch(`/teacher-training-videos/${videoId}/progress`, {
    method: 'POST',
    headers: authHeaders(token),
    body: JSON.stringify({ max_position_seconds: maxPositionSeconds }),
  })
}

export function startTeacherTrainingExamAttempt(examId: number, token: string): Promise<{ data: TeacherTrainingStartedAttempt }> {
  return apiFetch(`/teacher-training-exams/${examId}/attempts`, { method: 'POST', headers: authHeaders(token) })
}

export function saveTeacherTrainingExamAttemptAnswer(attemptId: number, questionId: number, selectedOptionIds: number[], token: string): Promise<{ data: { saved: boolean } }> {
  return apiFetch(`/teacher-training-exam-attempts/${attemptId}/answers/${questionId}`, {
    method: 'PUT',
    headers: authHeaders(token),
    body: JSON.stringify({ selected_option_ids: selectedOptionIds }),
  })
}

export function submitTeacherTrainingExamAttempt(attemptId: number, token: string): Promise<{ data: TeacherTrainingExamAttemptResult }> {
  return apiFetch(`/teacher-training-exam-attempts/${attemptId}/submit`, { method: 'POST', headers: authHeaders(token) })
}

export function listMyTeacherTrainingCertificates(token: string): Promise<{ data: TeacherTrainingCertificate[] }> {
  return apiFetch('/teacher-training/certificates/mine', { headers: authHeaders(token) })
}

export function getTeacherTrainingCertificate(id: number, token: string): Promise<{ data: TeacherTrainingCertificate }> {
  return apiFetch(`/teacher-training-certificates/${id}`, { headers: authHeaders(token) })
}
```

- [ ] **Step 2: Verify the package still compiles cleanly**

Run: `cd frontend/packages/api-client && npx tsc --noEmit`
Expected: no errors. If `authHeaders`/`multipartHeaders`/`buildQuery`/`listGeo`/`createGeo`/`updateGeo`/`deleteGeo`/`apiFetch` are not already exported/usable from the point in the file this is appended, adjust the insertion point to be after their definitions (they are defined once near the top of the file per Global Constraints' research and reused by every resource already in it).

- [ ] **Step 3: Commit**

```bash
git add -A
git commit -m "Add api-client functions for the Teacher Training & Development module"
```

---

## Phase 6 — Management portal (authoring)

### Task 22: Courses list page

**Files:**
- Create: `frontend/apps/management/src/pages/TeacherTrainingCoursesPage.tsx`
- Modify: `frontend/apps/management/src/App.tsx` (route + nav item, gated to `trainer`/`national_admin` only)

**Interfaces:**
- Consumes: `listTeacherTrainingCourseLevels`, `listTeacherTrainingCourses`, `createTeacherTrainingCourse`, `updateTeacherTrainingCourse`, `deleteTeacherTrainingCourse` (Task 21), the existing `GeoCrudTable` component.
- Produces: the `/dashboard/teacher-training/courses` page, and a "Manage" row action navigating to `/dashboard/teacher-training/courses/:courseId` (built in Task 23).

This page follows `HolidaysPage.tsx`'s exact `GeoCrudTable` usage pattern — check that file alongside this one while implementing, since `GeoCrudTable`'s precise `GeoColumn`/`PaginatedResponse` generic shapes live there, not reproduced in full here.

- [ ] **Step 1: Create the page**

```tsx
import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import {
  createTeacherTrainingCourse,
  deleteTeacherTrainingCourse,
  listTeacherTrainingCourseLevels,
  listTeacherTrainingCourses,
  updateTeacherTrainingCourse,
  type TeacherTrainingCourse,
  type TeacherTrainingCourseLevel,
} from '@ttla/api-client'
import { useAuth } from '@ttla/auth'
import GeoCrudTable, { type GeoColumn } from '../components/GeoCrudTable'
import { useLocale } from '../lib/locale'

export default function TeacherTrainingCoursesPage() {
  const { token } = useAuth()
  const { t } = useLocale()
  const navigate = useNavigate()
  const [levels, setLevels] = useState<TeacherTrainingCourseLevel[]>([])

  useEffect(() => {
    if (!token) return
    listTeacherTrainingCourseLevels(token)
      .then((result) => setLevels(result.data))
      .catch(() => setLevels([]))
  }, [token])

  const columns: GeoColumn<TeacherTrainingCourse>[] = [
    { key: 'title', label: t['management.teacherTraining.titleColumn'] },
    { key: 'level', label: t['management.teacherTraining.levelColumn'], render: (row) => row.level?.name ?? '' },
    { key: 'status', label: t['management.teacherTraining.statusColumn'] },
  ]

  const initialValues = { teacher_training_course_level_id: '', title: '', bn_title: '', description: '' }

  return (
    <>
      <GeoCrudTable<TeacherTrainingCourse>
        title={t['management.nav.teacherTrainingCourses']}
        columns={columns}
        initialValues={initialValues}
        requiredFields={['teacher_training_course_level_id', 'title']}
        valuesFromRow={(row) => ({
          teacher_training_course_level_id: String(row.teacher_training_course_level_id),
          title: row.title,
          bn_title: row.bn_title ?? '',
          description: row.description ?? '',
        })}
        renderFields={(values, onChange) => (
          <>
            <select
              value={values.teacher_training_course_level_id}
              onChange={(event) => onChange('teacher_training_course_level_id', event.target.value)}
            >
              <option value="">{t['management.table.select']}</option>
              {levels.map((level) => (
                <option key={level.id} value={level.id}>
                  {level.name}
                </option>
              ))}
            </select>
            <input
              value={values.title}
              onChange={(event) => onChange('title', event.target.value)}
              placeholder={t['management.teacherTraining.titleColumn']}
            />
            <input
              value={values.bn_title}
              onChange={(event) => onChange('bn_title', event.target.value)}
              placeholder={t['management.teacherTraining.bnTitle']}
            />
            <textarea
              value={values.description}
              onChange={(event) => onChange('description', event.target.value)}
              placeholder={t['management.teacherTraining.description']}
            />
          </>
        )}
        fetchPage={() =>
          listTeacherTrainingCourses(token!).then((result) => ({
            data: result.data,
            meta: { page: 1, per_page: result.data.length || 1, total: result.data.length },
          }))
        }
        createRow={(values, authToken) =>
          createTeacherTrainingCourse(
            {
              teacher_training_course_level_id: Number(values.teacher_training_course_level_id),
              title: values.title,
              bn_title: values.bn_title || undefined,
              description: values.description || undefined,
            },
            authToken
          )
        }
        updateRow={(id, values, authToken) =>
          updateTeacherTrainingCourse(
            id,
            {
              teacher_training_course_level_id: Number(values.teacher_training_course_level_id),
              title: values.title,
              bn_title: values.bn_title || undefined,
              description: values.description || undefined,
            },
            authToken
          )
        }
        deleteRow={(id, authToken) => deleteTeacherTrainingCourse(id, authToken)}
        createPermission="teacher_training_courses.create"
        updatePermission="teacher_training_courses.update"
        deletePermission="teacher_training_courses.delete"
        rowActions={(row) => (
          <button
            type="button"
            onClick={() => navigate(`/dashboard/teacher-training/courses/${row.id}`)}
            className="text-sm font-semibold text-primary-700 underline"
          >
            {t['management.teacherTraining.manage']}
          </button>
        )}
      />
    </>
  )
}
```

Add the four new translation keys used above (`management.teacherTraining.titleColumn`, `.levelColumn`, `.statusColumn`, `.bnTitle`, `.description`, `.manage`, and `management.nav.teacherTrainingCourses`) to this app's locale files, following the exact pattern of any existing `management.nav.*`/`management.table.*` key (same files, same bn/en pair structure — check `frontend/apps/management/src/lib/locale.ts` or wherever the existing dictionaries live for the exact file(s) to edit).

- [ ] **Step 2: Register the route and nav item, gated to trainer/national_admin**

In `frontend/apps/management/src/App.tsx`:

1. Add the import: `import TeacherTrainingCoursesPage from './pages/TeacherTrainingCoursesPage'`
2. Add a nav item constant near the other `*NavItem` constants: `const teacherTrainingNavItem: SidebarItem = { to: '/dashboard/teacher-training/courses', label: t['management.nav.teacherTrainingCourses'], icon: 'school' }`
3. In `DashboardLayout()`'s `navItems` array, add it conditionally by role, matching the existing `...(canViewTeachers ? [teachersNavItem] : [])` pattern: `...(role === 'trainer' || role === 'national_admin' ? [teacherTrainingNavItem] : []),`
4. Add a new route group wrapped in its own `RequireRole`, since this module's authoring routes are restricted to exactly two roles (not the broader `ALL_MANAGEMENT_ROLES` set the existing routes use):

```tsx
<Route element={<RequireRole roles={['trainer', 'national_admin']} />}>
  <Route path="teacher-training/courses" element={<TeacherTrainingCoursesPage />} />
</Route>
```

placed alongside the other route groups inside the `<Route element={<StudentAreaShell />}>`-equivalent management shell route (the same nesting level as the existing `ALL_MANAGEMENT_ROLES`-gated block).

- [ ] **Step 3: Verify the app builds and the page renders**

Run: `cd frontend/apps/management && npx tsc --noEmit`
Expected: no type errors (fix any against `GeoCrudTable`'s actual exported types if they differ from what's assumed above — check `HolidaysPage.tsx` for the exact shapes if so).

Then run the dev server and manually confirm: log in as the seeded `trainer@tlap.test` user, confirm the "Teacher Training" nav item appears and the Courses table loads with the level dropdown populated; log in as a role other than `trainer`/`national_admin` and confirm the nav item is absent and the route is blocked.

- [ ] **Step 4: Commit**

```bash
git add -A
git commit -m "Add Teacher Training Courses list page to the management portal"
```

---

### Task 23: Course detail page shell (tabs) + single-course fetch

**Files:**
- Modify: `frontend/packages/api-client/src/index.ts` (add `getTeacherTrainingCourse`)
- Create: `frontend/apps/management/src/pages/TeacherTrainingCourseDetailPage.tsx`
- Modify: `frontend/apps/management/src/App.tsx` (route)

**Interfaces:**
- Produces: `getTeacherTrainingCourse(id, token): Promise<{ data: TeacherTrainingCourse }>` — used by this page and by Task 24's Videos tab. Route `/dashboard/teacher-training/courses/:courseId` rendering three tabs, each a separate component built in Tasks 24–26: `<TeacherTrainingVideosTab courseId={id} />`, `<TeacherTrainingExamTab courseId={id} />`, `<TeacherTrainingProgressTab courseId={id} />`.

- [ ] **Step 1: Add the single-course fetch to the api-client**

In `frontend/packages/api-client/src/index.ts`, add:

```ts
export function getTeacherTrainingCourse(id: number, token: string): Promise<{ data: TeacherTrainingCourse }> {
  return apiFetch(`/teacher-training-courses/${id}`, { headers: authHeaders(token) })
}
```

- [ ] **Step 2: Create the page**

```tsx
import { useEffect, useState } from 'react'
import { useParams } from 'react-router-dom'
import { getTeacherTrainingCourse, publishTeacherTrainingCourse, type TeacherTrainingCourse } from '@ttla/api-client'
import { useAuth } from '@ttla/auth'
import { useLocale } from '../lib/locale'
import TeacherTrainingVideosTab from '../components/TeacherTrainingVideosTab'
import TeacherTrainingExamTab from '../components/TeacherTrainingExamTab'
import TeacherTrainingProgressTab from '../components/TeacherTrainingProgressTab'

type Tab = 'videos' | 'exam' | 'progress'

export default function TeacherTrainingCourseDetailPage() {
  const { courseId } = useParams<{ courseId: string }>()
  const { token } = useAuth()
  const { t } = useLocale()
  const [course, setCourse] = useState<TeacherTrainingCourse | null>(null)
  const [tab, setTab] = useState<Tab>('videos')
  const [publishing, setPublishing] = useState(false)

  const id = Number(courseId)

  useEffect(() => {
    if (!token || !id) return
    getTeacherTrainingCourse(id, token)
      .then((result) => setCourse(result.data))
      .catch(() => setCourse(null))
  }, [token, id])

  function handlePublish() {
    if (!token) return
    setPublishing(true)
    publishTeacherTrainingCourse(id, token)
      .then((result) => setCourse(result.data))
      .finally(() => setPublishing(false))
  }

  if (!course) {
    return <p className="px-4 py-6">{t['management.table.loading']}</p>
  }

  return (
    <section className="px-4 py-6 lg:px-6">
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-2xl font-bold text-primary-800">{course.title}</h1>
          <p className="text-sm text-primary-600">
            {course.level?.name} · {course.status}
          </p>
        </div>
        {course.status === 'draft' && (
          <button
            type="button"
            onClick={handlePublish}
            disabled={publishing}
            className="rounded-md bg-primary-500 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-600 disabled:opacity-50"
          >
            {t['management.teacherTraining.publishCourse']}
          </button>
        )}
      </div>

      <div className="mt-4 flex gap-2 border-b border-primary-100">
        {(['videos', 'exam', 'progress'] as Tab[]).map((value) => (
          <button
            key={value}
            type="button"
            onClick={() => setTab(value)}
            className={`px-4 py-2 text-sm font-semibold ${tab === value ? 'border-b-2 border-primary-500 text-primary-800' : 'text-primary-500'}`}
          >
            {t[`management.teacherTraining.tab.${value}` as keyof typeof t]}
          </button>
        ))}
      </div>

      <div className="mt-4">
        {tab === 'videos' && <TeacherTrainingVideosTab courseId={id} />}
        {tab === 'exam' && <TeacherTrainingExamTab courseId={id} />}
        {tab === 'progress' && <TeacherTrainingProgressTab courseId={id} />}
      </div>
    </section>
  )
}
```

Add the `management.teacherTraining.publishCourse`, `.tab.videos`, `.tab.exam`, `.tab.progress` keys to the locale dictionaries, same pattern as Task 22's keys.

- [ ] **Step 3: Register the route**

In `frontend/apps/management/src/App.tsx`, add the import `import TeacherTrainingCourseDetailPage from './pages/TeacherTrainingCourseDetailPage'` and add a sibling route inside the same `RequireRole roles={['trainer', 'national_admin']}` block added in Task 22:

```tsx
<Route path="teacher-training/courses/:courseId" element={<TeacherTrainingCourseDetailPage />} />
```

- [ ] **Step 4: Verify the app builds**

Run: `cd frontend/apps/management && npx tsc --noEmit`
Expected: this will fail until Tasks 24–26 create the three tab components it imports — that's expected at this point in the plan; re-run this same check again at the end of Task 26 and expect it to pass then.

- [ ] **Step 5: Commit**

```bash
git add -A
git commit -m "Add Teacher Training course detail page shell with tabbed navigation"
```

---

### Task 24: Videos tab (add YouTube/upload, list, attach materials)

**Files:**
- Modify: `backend/app/Http/Controllers/Api/V1/TeacherTrainingCourseController.php` (`show()` eager-loads `videos.materials`)
- Modify: `backend/app/Http/Resources/TeacherTrainingCourseResource.php` (add `videos` via `whenLoaded`)
- Modify: `backend/tests/Feature/TeacherTrainingCourseControllerTest.php` (one more assertion)
- Modify: `frontend/packages/api-client/src/index.ts` (add `videos?: TeacherTrainingVideo[]` to the `TeacherTrainingCourse` interface)
- Create: `frontend/apps/management/src/components/TeacherTrainingVideosTab.tsx`

**Interfaces:**
- Consumes: `createTeacherTrainingVideo`, `deleteTeacherTrainingVideo`, `createTeacherTrainingMaterial`, `deleteTeacherTrainingMaterial`, `getTeacherTrainingCourse` (Tasks 21, 23).
- Produces: `<TeacherTrainingVideosTab courseId={number} />`, consumed by Task 23's detail page.

- [ ] **Step 1: Extend the backend `show()` + Resource, and the existing test**

In `backend/app/Http/Controllers/Api/V1/TeacherTrainingCourseController.php`, change `show()`'s single line from

```php
return response()->json(['data' => new TeacherTrainingCourseResource($teacher_training_course->load('level'))]);
```

to

```php
return response()->json(['data' => new TeacherTrainingCourseResource($teacher_training_course->load(['level', 'videos.materials']))]);
```

In `backend/app/Http/Resources/TeacherTrainingCourseResource.php`, add one line to the returned array (right after `'level' => ...,`):

```php
'videos' => \App\Http\Resources\TeacherTrainingVideoResource::collection($this->whenLoaded('videos')),
```

Add a new test method to `backend/tests/Feature/TeacherTrainingCourseControllerTest.php` confirming `show()` returns the course's videos:

```php
public function test_show_includes_the_courses_videos(): void
{
    $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $this->level->id, 'title' => 'Course']);
    \App\Models\TeacherTrainingVideo::create(['teacher_training_course_id' => $course->id, 'source_type' => 'youtube', 'youtube_video_id' => 'a', 'title' => 'Intro']);
    $viewer = $this->actorWithPermissions(['teacher_training_courses.view']);

    $this->actingAs($viewer, 'sanctum')
        ->getJson("/api/v1/teacher-training-courses/{$course->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data.videos')
        ->assertJsonPath('data.videos.0.title', 'Intro');
}
```

Run: `php artisan test --filter=TeacherTrainingCourseControllerTest --compact`
Expected: PASS (this is additive to an already-passing controller, so there is no red step here — this is a small, low-risk extension of existing, already-verified behavior, not new independent logic that needs its own red/green cycle).

```bash
vendor/bin/pint --dirty --format agent
```

- [ ] **Step 2: Add the `videos` field to the frontend type**

In `frontend/packages/api-client/src/index.ts`, change the `TeacherTrainingCourse` interface to add one line:

```ts
export interface TeacherTrainingCourse {
  id: number
  teacher_training_course_level_id: number
  level?: TeacherTrainingCourseLevel
  videos?: TeacherTrainingVideo[]
  title: string
  bn_title: string | null
  description: string | null
  bn_description: string | null
  status: 'draft' | 'published' | 'archived'
  published_at: string | null
}
```

- [ ] **Step 3: Create the Videos tab component**

```tsx
import { type FormEvent, useEffect, useState } from 'react'
import {
  createTeacherTrainingMaterial,
  createTeacherTrainingVideo,
  deleteTeacherTrainingMaterial,
  deleteTeacherTrainingVideo,
  getTeacherTrainingCourse,
  type TeacherTrainingVideo,
} from '@ttla/api-client'
import { useAuth } from '@ttla/auth'
import { useLocale } from '../lib/locale'

export default function TeacherTrainingVideosTab({ courseId }: { courseId: number }) {
  const { token } = useAuth()
  const { t } = useLocale()
  const [videos, setVideos] = useState<TeacherTrainingVideo[]>([])
  const [sourceType, setSourceType] = useState<'youtube' | 'upload'>('youtube')
  const [title, setTitle] = useState('')
  const [youtubeVideoId, setYoutubeVideoId] = useState('')
  const [file, setFile] = useState<File | null>(null)
  const [submitting, setSubmitting] = useState(false)

  function reload() {
    if (!token) return
    getTeacherTrainingCourse(courseId, token).then((result) => setVideos(result.data.videos ?? []))
  }

  useEffect(reload, [token, courseId])

  function handleAddVideo(event: FormEvent) {
    event.preventDefault()
    if (!token) return

    const formData = new FormData()
    formData.append('teacher_training_course_id', String(courseId))
    formData.append('source_type', sourceType)
    formData.append('title', title)
    if (sourceType === 'youtube') {
      formData.append('youtube_video_id', youtubeVideoId)
    } else if (file) {
      formData.append('file', file)
    }

    setSubmitting(true)
    createTeacherTrainingVideo(formData, token)
      .then(() => {
        setTitle('')
        setYoutubeVideoId('')
        setFile(null)
        reload()
      })
      .finally(() => setSubmitting(false))
  }

  function handleDeleteVideo(id: number) {
    if (!token) return
    deleteTeacherTrainingVideo(id, token).then(reload)
  }

  function handleUploadMaterial(videoId: number, materialFile: File) {
    if (!token) return
    const formData = new FormData()
    formData.append('teacher_training_video_id', String(videoId))
    formData.append('type', 'pdf')
    formData.append('file', materialFile)
    createTeacherTrainingMaterial(formData, token).then(reload)
  }

  function handleDeleteMaterial(id: number) {
    if (!token) return
    deleteTeacherTrainingMaterial(id, token).then(reload)
  }

  return (
    <div className="space-y-6">
      <form onSubmit={handleAddVideo} className="space-y-3 rounded-md bg-white p-4 shadow-sm">
        <div className="flex gap-4">
          <label className="flex items-center gap-1 text-sm">
            <input type="radio" checked={sourceType === 'youtube'} onChange={() => setSourceType('youtube')} /> YouTube
          </label>
          <label className="flex items-center gap-1 text-sm">
            <input type="radio" checked={sourceType === 'upload'} onChange={() => setSourceType('upload')} />{' '}
            {t['management.teacherTraining.uploadFile']}
          </label>
        </div>
        <input
          value={title}
          onChange={(event) => setTitle(event.target.value)}
          placeholder={t['management.teacherTraining.videoTitle']}
          required
        />
        {sourceType === 'youtube' ? (
          <input
            value={youtubeVideoId}
            onChange={(event) => setYoutubeVideoId(event.target.value)}
            placeholder="YouTube video ID"
            required
          />
        ) : (
          <input
            type="file"
            accept="video/mp4,video/quicktime,video/webm"
            onChange={(event) => setFile(event.target.files?.[0] ?? null)}
            required
          />
        )}
        <button type="submit" disabled={submitting} className="rounded-md bg-primary-500 px-4 py-2 text-sm font-semibold text-white">
          {t['management.teacherTraining.addVideo']}
        </button>
      </form>

      <ul className="space-y-4">
        {videos.map((video) => (
          <li key={video.id} className="rounded-md bg-white p-4 shadow-sm">
            <div className="flex items-center justify-between">
              <span className="font-semibold text-primary-800">{video.title}</span>
              <button type="button" onClick={() => handleDeleteVideo(video.id)} className="text-sm text-danger-600">
                {t['management.table.delete']}
              </button>
            </div>
            <ul className="mt-2 space-y-1">
              {(video.materials ?? []).map((material) => (
                <li key={material.id} className="flex items-center justify-between text-sm text-primary-600">
                  <span>{material.title ?? material.original_filename}</span>
                  <button type="button" onClick={() => handleDeleteMaterial(material.id)} className="text-danger-600">
                    {t['management.table.delete']}
                  </button>
                </li>
              ))}
            </ul>
            <input
              type="file"
              accept="application/pdf"
              className="mt-2 text-sm"
              onChange={(event) => {
                const selected = event.target.files?.[0]
                if (selected) handleUploadMaterial(video.id, selected)
              }}
            />
          </li>
        ))}
      </ul>
    </div>
  )
}
```

Add the `management.teacherTraining.uploadFile`, `.videoTitle`, `.addVideo` keys to the locale dictionaries.

- [ ] **Step 4: Verify compile**

Run: `cd frontend/apps/management && npx tsc --noEmit`
Expected: still shows missing-module errors for the two tab components Tasks 25–26 haven't created yet — fix only errors inside `TeacherTrainingVideosTab.tsx` itself at this point.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add -A
git commit -m "Add Videos tab: add YouTube/uploaded videos and attach PDF materials"
```

---

### Task 25: Exam tab (config + publish + question builder)

**Files:**
- Create: `frontend/apps/management/src/components/TeacherTrainingExamTab.tsx`

**Interfaces:**
- Consumes: `getTeacherTrainingExam`, `updateTeacherTrainingExam`, `publishTeacherTrainingExam`, `createTeacherTrainingExamQuestion`, `deleteTeacherTrainingExamQuestion` (Task 21).
- Produces: `<TeacherTrainingExamTab courseId={number} />`, consumed by Task 23's detail page.

- [ ] **Step 1: Create the component**

```tsx
import { type FormEvent, useEffect, useState } from 'react'
import {
  createTeacherTrainingExamQuestion,
  deleteTeacherTrainingExamQuestion,
  getTeacherTrainingExam,
  publishTeacherTrainingExam,
  updateTeacherTrainingExam,
  type TeacherTrainingExam,
  type TeacherTrainingExamQuestion,
} from '@ttla/api-client'
import { useAuth } from '@ttla/auth'
import { useLocale } from '../lib/locale'

interface OptionDraft {
  option_text: string
  is_correct: boolean
}

export default function TeacherTrainingExamTab({ courseId }: { courseId: number }) {
  const { token } = useAuth()
  const { t } = useLocale()
  const [exam, setExam] = useState<TeacherTrainingExam | null>(null)
  const [passMark, setPassMark] = useState('60')
  const [timeLimit, setTimeLimit] = useState('')
  const [maxAttempts, setMaxAttempts] = useState('')
  const [questionText, setQuestionText] = useState('')
  const [options, setOptions] = useState<OptionDraft[]>([
    { option_text: '', is_correct: false },
    { option_text: '', is_correct: false },
  ])

  function reload() {
    if (!token) return
    getTeacherTrainingExam(courseId, token).then((result) => {
      setExam(result.data)
      if (result.data) {
        setPassMark(String(result.data.pass_mark_percent))
        setTimeLimit(result.data.time_limit_minutes ? String(result.data.time_limit_minutes) : '')
        setMaxAttempts(result.data.max_attempts ? String(result.data.max_attempts) : '')
      }
    })
  }

  useEffect(reload, [token, courseId])

  function handleSaveConfig(event: FormEvent) {
    event.preventDefault()
    if (!token) return
    updateTeacherTrainingExam(
      courseId,
      {
        pass_mark_percent: Number(passMark),
        time_limit_minutes: timeLimit ? Number(timeLimit) : null,
        max_attempts: maxAttempts ? Number(maxAttempts) : null,
      },
      token
    ).then(reload)
  }

  function handlePublish() {
    if (!token) return
    publishTeacherTrainingExam(courseId, token).then(reload)
  }

  function updateOption(index: number, field: keyof OptionDraft, value: string | boolean) {
    setOptions((previous) => previous.map((option, i) => (i === index ? { ...option, [field]: value } : option)))
  }

  function handleAddQuestion(event: FormEvent) {
    event.preventDefault()
    if (!token || !exam) return

    createTeacherTrainingExamQuestion(
      {
        teacher_training_exam_id: exam.id,
        question_text: questionText,
        options: options.filter((option) => option.option_text.trim() !== ''),
      },
      token
    ).then(() => {
      setQuestionText('')
      setOptions([
        { option_text: '', is_correct: false },
        { option_text: '', is_correct: false },
      ])
      reload()
    })
  }

  function handleDeleteQuestion(id: number) {
    if (!token) return
    deleteTeacherTrainingExamQuestion(id, token).then(reload)
  }

  return (
    <div className="space-y-6">
      <form onSubmit={handleSaveConfig} className="space-y-3 rounded-md bg-white p-4 shadow-sm">
        <label className="block text-sm">
          {t['management.teacherTraining.passMark']}
          <input type="number" min={0} max={100} value={passMark} onChange={(event) => setPassMark(event.target.value)} />
        </label>
        <label className="block text-sm">
          {t['management.teacherTraining.timeLimit']}
          <input type="number" min={1} value={timeLimit} onChange={(event) => setTimeLimit(event.target.value)} />
        </label>
        <label className="block text-sm">
          {t['management.teacherTraining.maxAttempts']}
          <input type="number" min={1} value={maxAttempts} onChange={(event) => setMaxAttempts(event.target.value)} />
        </label>
        <div className="flex gap-2">
          <button type="submit" className="rounded-md bg-primary-500 px-4 py-2 text-sm font-semibold text-white">
            {t['management.table.save']}
          </button>
          {exam && exam.status === 'draft' && (
            <button
              type="button"
              onClick={handlePublish}
              className="rounded-md bg-secondary-500 px-4 py-2 text-sm font-semibold text-white"
            >
              {t['management.teacherTraining.publishExam']}
            </button>
          )}
        </div>
      </form>

      <div className="rounded-md bg-white p-4 shadow-sm">
        <h3 className="mb-2 font-semibold text-primary-800">{t['management.teacherTraining.questions']}</h3>
        <ul className="space-y-2">
          {(exam?.questions ?? []).map((question: TeacherTrainingExamQuestion) => (
            <li key={question.id} className="flex items-center justify-between text-sm">
              <span>{question.question_text}</span>
              <button type="button" onClick={() => handleDeleteQuestion(question.id)} className="text-danger-600">
                {t['management.table.delete']}
              </button>
            </li>
          ))}
        </ul>

        <form onSubmit={handleAddQuestion} className="mt-4 space-y-2">
          <input
            value={questionText}
            onChange={(event) => setQuestionText(event.target.value)}
            placeholder={t['management.teacherTraining.questionText']}
            required
          />
          {options.map((option, index) => (
            <div key={index} className="flex items-center gap-2">
              <input
                value={option.option_text}
                onChange={(event) => updateOption(index, 'option_text', event.target.value)}
                placeholder={`Option ${index + 1}`}
              />
              <label className="flex items-center gap-1 text-xs">
                <input
                  type="checkbox"
                  checked={option.is_correct}
                  onChange={(event) => updateOption(index, 'is_correct', event.target.checked)}
                />
                {t['management.teacherTraining.correct']}
              </label>
            </div>
          ))}
          <button
            type="button"
            onClick={() => setOptions((previous) => [...previous, { option_text: '', is_correct: false }])}
            className="text-sm text-primary-700 underline"
          >
            {t['management.teacherTraining.addOption']}
          </button>
          <button type="submit" className="block rounded-md bg-primary-500 px-4 py-2 text-sm font-semibold text-white">
            {t['management.teacherTraining.addQuestion']}
          </button>
        </form>
      </div>
    </div>
  )
}
```

Add the `management.teacherTraining.passMark`, `.timeLimit`, `.maxAttempts`, `.publishExam`, `.questions`, `.questionText`, `.correct`, `.addOption`, `.addQuestion` keys to the locale dictionaries.

- [ ] **Step 2: Verify compile**

Run: `cd frontend/apps/management && npx tsc --noEmit`
Expected: only `TeacherTrainingProgressTab` (Task 26) still missing.

- [ ] **Step 3: Commit**

```bash
git add -A
git commit -m "Add Exam tab: config, publish, and question builder"
```

---

### Task 26: Progress tab (roster)

**Files:**
- Create: `frontend/apps/management/src/components/TeacherTrainingProgressTab.tsx`

**Interfaces:**
- Consumes: `getTeacherTrainingCourseProgress` (Task 21).
- Produces: `<TeacherTrainingProgressTab courseId={number} />`, consumed by Task 23's detail page. This is the last of the three tab components it imports.

- [ ] **Step 1: Create the component**

```tsx
import { useEffect, useState } from 'react'
import { getTeacherTrainingCourseProgress, type TeacherTrainingCourseProgressRow } from '@ttla/api-client'
import { useAuth } from '@ttla/auth'
import { useLocale } from '../lib/locale'

export default function TeacherTrainingProgressTab({ courseId }: { courseId: number }) {
  const { token } = useAuth()
  const { t } = useLocale()
  const [rows, setRows] = useState<TeacherTrainingCourseProgressRow[]>([])

  useEffect(() => {
    if (!token) return
    getTeacherTrainingCourseProgress(courseId, token).then((result) => setRows(result.data))
  }, [token, courseId])

  return (
    <div className="overflow-x-auto rounded-md bg-white p-4 shadow-sm">
      <table className="w-full text-left text-sm">
        <thead>
          <tr className="border-b border-primary-100 text-primary-600">
            <th className="py-2">{t['management.teacherTraining.teacher']}</th>
            <th className="py-2">{t['management.teacherTraining.videoProgress']}</th>
            <th className="py-2">{t['management.teacherTraining.attempts']}</th>
            <th className="py-2">{t['management.teacherTraining.passed']}</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <tr key={row.teacher_user_id} className="border-b border-primary-50">
              <td className="py-2">{row.teacher_name}</td>
              <td className="py-2">{row.video_progress_percent}%</td>
              <td className="py-2">{row.attempt_count}</td>
              <td className="py-2">{row.passed ? t['management.table.yes'] : t['management.table.no']}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}
```

Add the `management.teacherTraining.teacher`, `.videoProgress`, `.attempts`, `.passed` keys to the locale dictionaries.

- [ ] **Step 2: Verify the full management app builds and manually smoke-test**

Run: `cd frontend/apps/management && npx tsc --noEmit`
Expected: no errors — all three tab components Task 23's detail page imports now exist.

Run the dev server, log in as `trainer@tlap.test`, create a course, publish it, add a YouTube video and a PDF material, configure and publish the exam with one question, and confirm the Progress tab loads (empty roster is fine with no teachers yet).

- [ ] **Step 3: Commit**

```bash
git add -A
git commit -m "Add Progress tab and complete the management portal's course detail page"
```

---

## Phase 7 — Teacher portal (learner experience)

### Task 27: My Courses list page

**Files:**
- Create: `frontend/apps/teacher/src/pages/MyTrainingCoursesPage.tsx`
- Modify: `frontend/apps/teacher/src/components/TeacherAppShell.tsx` (nav item)
- Modify: `frontend/apps/teacher/src/App.tsx` (route)

**Interfaces:**
- Consumes: `listMyTeacherTrainingCourses` (Task 21).
- Produces: the `/training` page, linking to `/training/:courseId` (Task 28) and `/training/certificates` (Task 31).

- [ ] **Step 1: Create the page**

```tsx
import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { listMyTeacherTrainingCourses, type TeacherTrainingMyCourse } from '@ttla/api-client'
import { useAuth } from '@ttla/auth'
import { useLocale } from '../lib/locale'

export default function MyTrainingCoursesPage() {
  const { token } = useAuth()
  const { t } = useLocale()
  const [courses, setCourses] = useState<TeacherTrainingMyCourse[]>([])
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    if (!token) return
    listMyTeacherTrainingCourses(token)
      .then((result) => setCourses(result.data))
      .catch(() => setCourses([]))
      .finally(() => setLoading(false))
  }, [token])

  return (
    <section className="px-4 py-6 lg:px-6">
      <div className="flex items-center justify-between">
        <h1 className="text-2xl font-bold text-primary-800">{t['teacher.training.title']}</h1>
        <Link to="/training/certificates" className="text-sm font-semibold text-primary-700 underline">
          {t['teacher.training.myCertificates']}
        </Link>
      </div>

      {loading && <p className="mt-4 text-sm text-primary-600">{t['teacher.training.loading']}</p>}
      {!loading && courses.length === 0 && <p className="mt-4 text-sm text-primary-600">{t['teacher.training.empty']}</p>}

      <div className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {courses.map((course) => (
          <Link
            key={course.id}
            to={`/training/${course.id}`}
            className="rounded-lg border border-primary-100 bg-white p-5 shadow-sm hover:border-primary-400"
          >
            <p className="font-semibold text-primary-800">{course.title}</p>
            <p className="mt-1 text-xs text-primary-500">{course.level.name}</p>
            <div className="mt-3 h-2 w-full rounded-full bg-primary-100">
              <div className="h-2 rounded-full bg-primary-500" style={{ width: `${course.video_progress_percent}%` }} />
            </div>
            <p className="mt-1 text-xs text-primary-600">{course.video_progress_percent}%</p>
            {course.completed && (
              <p className="mt-2 text-xs font-semibold text-secondary-600">{t['teacher.training.completed']}</p>
            )}
          </Link>
        ))}
      </div>
    </section>
  )
}
```

Add the `teacher.nav.training`, `teacher.training.title`, `.myCertificates`, `.loading`, `.empty`, `.completed` keys to the teacher app's locale dictionaries, same file/pattern used by every other `teacher.nav.*`/`teacher.*` key.

- [ ] **Step 2: Wire up the nav item and route**

In `frontend/apps/teacher/src/components/TeacherAppShell.tsx`, add one entry to the flat `navItems: SidebarItem[]` array (no role filtering needed — this app has a single role):

```ts
{ to: '/training', label: t['teacher.nav.training'], icon: 'school' },
```

In `frontend/apps/teacher/src/App.tsx`, add the import `import MyTrainingCoursesPage from './pages/MyTrainingCoursesPage'` and a route nested the same way `class-materials` is (inside `<Route element={<TeacherAppShell />}>` under `<Route element={<RequireAuth />}>`):

```tsx
<Route path="training" element={<MyTrainingCoursesPage />} />
```

- [ ] **Step 3: Verify compile and smoke-test**

Run: `cd frontend/apps/teacher && npx tsc --noEmit`
Expected: no errors.

Log in as a seeded teacher whose school's level matches a published course (from Task 26's manual smoke test) and confirm the course card appears with a progress bar at 0%.

- [ ] **Step 4: Commit**

```bash
git add -A
git commit -m "Add My Courses list page to the teacher portal"
```

---

### Task 28: Course detail page (video list + materials + exam lock state)

**Files:**
- Create: `frontend/apps/teacher/src/pages/TrainingCourseDetailPage.tsx`
- Modify: `frontend/apps/teacher/src/App.tsx` (route)

**Interfaces:**
- Consumes: `getMyTeacherTrainingCourse` (Task 21), `<TeacherTrainingVideoPlayer />` (built in Task 29 — this page imports it now; the compile check at the end of this task is expected to fail until Task 29 lands, same staged pattern as Tasks 23–26).
- Produces: the `/training/:courseId` page, linking to `/training/:courseId/exam` (Task 30) once the exam is unlocked.

- [ ] **Step 1: Create the page**

```tsx
import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { getMyTeacherTrainingCourse, type TeacherTrainingMyCourseDetail } from '@ttla/api-client'
import { useAuth } from '@ttla/auth'
import { useLocale } from '../lib/locale'
import TeacherTrainingVideoPlayer from '../components/TeacherTrainingVideoPlayer'

export default function TrainingCourseDetailPage() {
  const { courseId } = useParams<{ courseId: string }>()
  const { token } = useAuth()
  const { t } = useLocale()
  const [course, setCourse] = useState<TeacherTrainingMyCourseDetail | null>(null)
  const [activeVideoId, setActiveVideoId] = useState<number | null>(null)

  const id = Number(courseId)

  function reload() {
    if (!token || !id) return
    getMyTeacherTrainingCourse(id, token).then((result) => {
      setCourse(result.data)
      setActiveVideoId((current) => current ?? result.data.videos[0]?.id ?? null)
    })
  }

  useEffect(reload, [token, id])

  if (!course) {
    return <p className="px-4 py-6">{t['teacher.training.loading']}</p>
  }

  const activeVideo = course.videos.find((video) => video.id === activeVideoId) ?? course.videos[0]

  return (
    <section className="px-4 py-6 lg:px-6">
      <h1 className="text-2xl font-bold text-primary-800">{course.title}</h1>

      <div className="mt-4 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div className="lg:col-span-2">
          {activeVideo && <TeacherTrainingVideoPlayer video={activeVideo} onProgressSaved={reload} />}
          {activeVideo && (
            <ul className="mt-4 space-y-1">
              {activeVideo.materials.map((material) => (
                <li key={material.id} className="text-sm text-primary-600">
                  {material.title ?? material.original_filename}
                </li>
              ))}
            </ul>
          )}
        </div>

        <div className="space-y-2">
          <h2 className="font-semibold text-primary-800">{t['teacher.training.videos']}</h2>
          <ul className="space-y-1">
            {course.videos.map((video) => (
              <li key={video.id}>
                <button
                  type="button"
                  onClick={() => setActiveVideoId(video.id)}
                  className={`flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm ${
                    video.id === activeVideoId ? 'bg-primary-100 text-primary-800' : 'text-primary-600 hover:bg-primary-50'
                  }`}
                >
                  <span>{video.title}</span>
                  {video.progress_status === 'completed' && (
                    <span className="material-symbols-outlined !text-base text-secondary-600">check_circle</span>
                  )}
                </button>
              </li>
            ))}
          </ul>

          <div className="mt-4 rounded-md border border-primary-100 p-3">
            {course.exam === null ? (
              <p className="text-sm text-primary-500">{t['teacher.training.noExam']}</p>
            ) : course.exam.is_takeable ? (
              <Link
                to={`/training/${course.id}/exam`}
                className="block rounded-md bg-primary-500 px-3 py-2 text-center text-sm font-semibold text-white"
              >
                {t['teacher.training.startExam']}
              </Link>
            ) : (
              <p className="text-sm text-primary-500">
                {!course.exam.content_complete
                  ? t['teacher.training.examLockedContent']
                  : t['teacher.training.examLockedAttempts']}
              </p>
            )}
          </div>
        </div>
      </div>
    </section>
  )
}
```

Add the `teacher.training.videos`, `.noExam`, `.startExam`, `.examLockedContent`, `.examLockedAttempts` keys to the teacher app's locale dictionaries.

- [ ] **Step 2: Register the route**

In `frontend/apps/teacher/src/App.tsx`, add the import `import TrainingCourseDetailPage from './pages/TrainingCourseDetailPage'` and a sibling route next to `training`:

```tsx
<Route path="training/:courseId" element={<TrainingCourseDetailPage />} />
```

- [ ] **Step 3: Verify compile (expected to still fail)**

Run: `cd frontend/apps/teacher && npx tsc --noEmit`
Expected: fails on the missing `./components/TeacherTrainingVideoPlayer` module — Task 29 creates it next. Fix only errors inside this task's own new file, if any.

- [ ] **Step 4: Commit**

```bash
git add -A
git commit -m "Add teacher training course detail page (videos, materials, exam lock state)"
```

---

### Task 29: Video player (YouTube IFrame API + uploaded-file streaming) with progress reporting

This task also closes a gap left open by Task 3/13: an uploaded video file is stored privately (`config('content.video_disk')`), but nothing yet serves it back for playback. This task adds a signed streaming route (mirroring `chapter-materials`' existing signed `preview`/`download` routes) and threads a `stream_url` through the "mine" endpoint.

**Files:**
- Modify: `backend/app/Http/Controllers/Api/V1/TeacherTrainingVideoController.php` (add `stream()`)
- Modify: `backend/app/Http/Controllers/Api/V1/TeacherTrainingMyCourseController.php` (add `stream_url` for `upload`-type videos)
- Modify: `backend/routes/api.php` (signed route)
- Modify: `backend/tests/Feature/TeacherTrainingMyCourseControllerTest.php` (one more assertion)
- Modify: `frontend/packages/api-client/src/index.ts` (add `stream_url` to `TeacherTrainingMyCourseVideo`)
- Create: `frontend/apps/teacher/src/components/TeacherTrainingVideoPlayer.tsx`

**Interfaces:**
- Produces: `GET /teacher-training-videos/{teacher_training_video}/stream` (signed URL, no `auth:sanctum` — the signature itself is the access control, same as `chapter-materials.preview`). `<TeacherTrainingVideoPlayer video={TeacherTrainingMyCourseVideo} onProgressSaved={() => void} />`, consumed by Task 28's course detail page.

- [ ] **Step 1: Add the streaming route and controller method**

In `backend/app/Http/Controllers/Api/V1/TeacherTrainingVideoController.php`, add:

```php
public function stream(TeacherTrainingVideo $teacher_training_video): \Symfony\Component\HttpFoundation\StreamedResponse
{
    abort_if($teacher_training_video->source_type !== 'upload' || ! $teacher_training_video->stored_path, 404);

    return \Illuminate\Support\Facades\Storage::disk($teacher_training_video->disk)->response($teacher_training_video->stored_path);
}
```

In `backend/routes/api.php`, inside the existing `Route::middleware('signed')->group(function (): void { ... })` block (alongside `chapter-materials.download`/`chapter-materials.preview`):

```php
Route::get('/teacher-training-videos/{teacher_training_video}/stream', [TeacherTrainingVideoController::class, 'stream'])->name('teacher-training-videos.stream');
```

- [ ] **Step 2: Expose a signed `stream_url` from the "mine" endpoint, with a test**

Add a test method to `backend/tests/Feature/TeacherTrainingMyCourseControllerTest.php`:

```php
public function test_show_includes_a_signed_stream_url_for_an_uploaded_video(): void
{
    $level = TeacherTrainingCourseLevel::create(['code' => 'secondary', 'name' => 'Secondary']);
    $course = TeacherTrainingCourse::create(['teacher_training_course_level_id' => $level->id, 'title' => 'Course', 'status' => 'published']);
    $video = TeacherTrainingVideo::create([
        'teacher_training_course_id' => $course->id, 'source_type' => 'upload',
        'stored_path' => 'teacher-training-videos/1/x.mp4', 'disk' => 'local', 'mime_type' => 'video/mp4',
        'size_bytes' => 10, 'title' => 'Uploaded',
    ]);
    $role = Role::firstOrCreate(['name' => 'teacher'], ['label' => 'Teacher']);
    $teacher = TeacherUser::factory()->create(['role_id' => $role->id]);
    TeacherTrainingAssignment::create(['teacher_training_course_id' => $course->id, 'teacher_user_id' => $teacher->id, 'assigned_at' => now()]);

    $response = $this->actingAs($teacher, 'sanctum')
        ->getJson("/api/v1/teacher-training-courses/{$course->id}/mine")
        ->assertOk();

    $this->assertStringContainsString('/teacher-training-videos/'.$video->id.'/stream', $response->json('data.videos.0.stream_url'));
    $this->assertStringContainsString('signature=', $response->json('data.videos.0.stream_url'));
}
```

Run: `php artisan test --filter=test_show_includes_a_signed_stream_url_for_an_uploaded_video --compact`
Expected: FAIL (field doesn't exist yet).

In `backend/app/Http/Controllers/Api/V1/TeacherTrainingMyCourseController.php`'s `show()` method, inside the `$videos` mapping closure, add one more array entry:

```php
'stream_url' => $video->source_type === 'upload'
    ? \Illuminate\Support\Facades\URL::temporarySignedRoute(
        'teacher-training-videos.stream',
        now()->addMinutes(config('content.signed_download_expiry_minutes')),
        ['teacher_training_video' => $video->id]
    )
    : null,
```

Run: `php artisan test --filter=TeacherTrainingMyCourseControllerTest --compact`
Expected: PASS

```bash
vendor/bin/pint --dirty --format agent
```

- [ ] **Step 3: Add `stream_url` to the frontend type**

In `frontend/packages/api-client/src/index.ts`, add one field to `TeacherTrainingMyCourseVideo`:

```ts
export interface TeacherTrainingMyCourseVideo {
  id: number
  source_type: 'youtube' | 'upload'
  youtube_video_id: string | null
  stream_url: string | null
  title: string
  bn_title: string | null
  duration_seconds: number | null
  completion_threshold_percent: number
  materials: TeacherTrainingMaterial[]
  progress_status: 'not_started' | 'in_progress' | 'completed'
  max_position_seconds: number
}
```

- [ ] **Step 4: Create the video player component**

No YouTube IFrame Player API usage exists anywhere else in this codebase yet (confirmed during research) — this introduces it from scratch, loading `https://www.youtube.com/iframe_api` once and reusing it across player instances.

```tsx
import { useEffect, useRef, useState } from 'react'
import { saveTeacherTrainingVideoProgress, type TeacherTrainingMyCourseVideo } from '@ttla/api-client'
import { useAuth } from '@ttla/auth'

declare global {
  interface Window {
    YT?: {
      Player: new (element: HTMLElement, options: Record<string, unknown>) => {
        getCurrentTime: () => number
        destroy: () => void
      }
      PlayerState: { PLAYING: number }
    }
    onYouTubeIframeAPIReady?: () => void
  }
}

let youtubeApiPromise: Promise<void> | null = null

function loadYouTubeApi(): Promise<void> {
  if (window.YT?.Player) return Promise.resolve()
  if (youtubeApiPromise) return youtubeApiPromise

  youtubeApiPromise = new Promise((resolve) => {
    const previousCallback = window.onYouTubeIframeAPIReady
    window.onYouTubeIframeAPIReady = () => {
      previousCallback?.()
      resolve()
    }
    const script = document.createElement('script')
    script.src = 'https://www.youtube.com/iframe_api'
    document.head.appendChild(script)
  })

  return youtubeApiPromise
}

export default function TeacherTrainingVideoPlayer({
  video,
  onProgressSaved,
}: {
  video: TeacherTrainingMyCourseVideo
  onProgressSaved: () => void
}) {
  const { token } = useAuth()
  const containerRef = useRef<HTMLDivElement>(null)
  const playerRef = useRef<{ getCurrentTime: () => number; destroy: () => void } | null>(null)
  const maxReportedRef = useRef(video.max_position_seconds)
  const [, setStatus] = useState(video.progress_status)

  function reportProgress(positionSeconds: number) {
    if (!token) return
    const rounded = Math.floor(positionSeconds)
    if (rounded <= maxReportedRef.current) return
    maxReportedRef.current = rounded

    saveTeacherTrainingVideoProgress(video.id, rounded, token).then((result) => {
      setStatus(result.data.status as 'not_started' | 'in_progress' | 'completed')
      if (result.data.status === 'completed') onProgressSaved()
    })
  }

  useEffect(() => {
    maxReportedRef.current = video.max_position_seconds
    setStatus(video.progress_status)

    if (video.source_type !== 'youtube' || !containerRef.current) return

    let interval: ReturnType<typeof setInterval> | null = null

    loadYouTubeApi().then(() => {
      if (!containerRef.current || !window.YT) return

      playerRef.current = new window.YT.Player(containerRef.current, {
        videoId: video.youtube_video_id,
        playerVars: { enablejsapi: 1 },
        events: {
          onStateChange: (event: { data: number }) => {
            if (window.YT && event.data === window.YT.PlayerState.PLAYING) {
              interval = setInterval(() => {
                if (playerRef.current) {
                  reportProgress(playerRef.current.getCurrentTime())
                }
              }, 5000)
            } else if (interval) {
              clearInterval(interval)
            }
          },
        },
      })
    })

    return () => {
      if (interval) clearInterval(interval)
      playerRef.current?.destroy()
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [video.id])

  if (video.source_type === 'youtube') {
    return (
      <div className="aspect-video w-full overflow-hidden rounded-lg bg-black">
        <div ref={containerRef} className="h-full w-full" />
      </div>
    )
  }

  return (
    <video
      key={video.id}
      className="aspect-video w-full rounded-lg bg-black"
      controls
      src={video.stream_url ?? undefined}
      onTimeUpdate={(event) => reportProgress(event.currentTarget.currentTime)}
    />
  )
}
```

- [ ] **Step 5: Verify compile and smoke-test**

Run: `cd frontend/apps/teacher && npx tsc --noEmit`
Expected: no errors.

Manually: watch a seeded YouTube video past its `completion_threshold_percent` and confirm the sidebar checkmark appears (from Task 28) without a page reload; upload an MP4 via the management portal (Task 24) and confirm it streams and reports progress the same way.

- [ ] **Step 6: Format and commit**

```bash
vendor/bin/pint --dirty --format agent
git add -A
git commit -m "Add YouTube/upload video player with progress reporting, and signed video streaming"
```

---

### Task 30: Exam runner page

**Files:**
- Create: `frontend/apps/teacher/src/pages/TrainingExamRunnerPage.tsx`
- Modify: `frontend/apps/teacher/src/App.tsx` (route)

**Interfaces:**
- Consumes: `getMyTeacherTrainingCourse`, `startTeacherTrainingExamAttempt`, `saveTeacherTrainingExamAttemptAnswer`, `submitTeacherTrainingExamAttempt` (Task 21).
- Produces: the `/training/:courseId/exam` page. Follows the exact `setup → in_progress → submitted` state-machine shape of the student portal's `ExamRunnerPage.tsx`: a non-idempotent "start attempt" call gated behind an explicit button (never fired on mount), per-question fire-and-forget answer saves tracked in a ref, and `Promise.allSettled` over those saves before the final submit call.

- [ ] **Step 1: Create the page**

```tsx
import { useEffect, useRef, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import {
  getMyTeacherTrainingCourse,
  saveTeacherTrainingExamAttemptAnswer,
  startTeacherTrainingExamAttempt,
  submitTeacherTrainingExamAttempt,
  type TeacherTrainingExamAttemptResult,
  type TeacherTrainingMyCourseExam,
  type TeacherTrainingStartedAttempt,
} from '@ttla/api-client'
import { useAuth } from '@ttla/auth'
import { useLocale } from '../lib/locale'

type RunnerStatus = 'setup' | 'in_progress' | 'submitted'

export default function TrainingExamRunnerPage() {
  const { courseId } = useParams<{ courseId: string }>()
  const { token } = useAuth()
  const { t } = useLocale()
  const navigate = useNavigate()

  const id = Number(courseId)
  const [status, setStatus] = useState<RunnerStatus>('setup')
  const [exam, setExam] = useState<TeacherTrainingMyCourseExam | null>(null)
  const [attempt, setAttempt] = useState<TeacherTrainingStartedAttempt | null>(null)
  const [answers, setAnswers] = useState<Record<number, number[]>>({})
  const [remainingSeconds, setRemainingSeconds] = useState<number | null>(null)
  const [result, setResult] = useState<TeacherTrainingExamAttemptResult | null>(null)
  const [starting, setStarting] = useState(false)
  const [submitting, setSubmitting] = useState(false)
  const pendingSaves = useRef<Map<number, Promise<unknown>>>(new Map())

  useEffect(() => {
    if (!token || !id) return
    getMyTeacherTrainingCourse(id, token).then((result) => setExam(result.data.exam))
  }, [token, id])

  useEffect(() => {
    if (status !== 'in_progress' || remainingSeconds === null) return
    const timer = setInterval(
      () => setRemainingSeconds((seconds) => (seconds !== null ? Math.max(0, seconds - 1) : seconds)),
      1000
    )
    return () => clearInterval(timer)
  }, [status, remainingSeconds])

  function handleStart() {
    if (!token || !exam) return
    setStarting(true)
    startTeacherTrainingExamAttempt(exam.id, token)
      .then((response) => {
        setAttempt(response.data)
        setAnswers({})
        setRemainingSeconds(response.data.time_limit_minutes ? response.data.time_limit_minutes * 60 : null)
        setStatus('in_progress')
      })
      .finally(() => setStarting(false))
  }

  function handleOptionChange(questionId: number, optionId: number) {
    setAnswers((previous) => ({ ...previous, [questionId]: [optionId] }))
    if (!token || !attempt) return
    pendingSaves.current.set(questionId, saveTeacherTrainingExamAttemptAnswer(attempt.id, questionId, [optionId], token))
  }

  function handleSubmit() {
    if (!token || !attempt) return
    setSubmitting(true)
    Promise.allSettled(Array.from(pendingSaves.current.values())).then(() => {
      submitTeacherTrainingExamAttempt(attempt.id, token)
        .then((response) => {
          setResult(response.data)
          setStatus('submitted')
        })
        .finally(() => setSubmitting(false))
    })
  }

  if (!exam) {
    return <p className="px-4 py-6">{t['teacher.training.loading']}</p>
  }

  if (!exam.is_takeable && status === 'setup') {
    return (
      <section className="px-4 py-6">
        <p className="rounded-md bg-primary-50 px-4 py-3 text-sm text-primary-700">{t['teacher.training.examNotAvailable']}</p>
      </section>
    )
  }

  if (status === 'setup') {
    return (
      <section className="px-4 py-6 text-center">
        <h1 className="text-xl font-bold text-primary-800">{t['teacher.training.readyToStart']}</h1>
        <p className="mt-2 text-sm text-primary-600">
          {exam.time_limit_minutes
            ? `${exam.time_limit_minutes} ${t['teacher.training.minutes']}`
            : t['teacher.training.noTimeLimit']}
        </p>
        <button
          type="button"
          onClick={handleStart}
          disabled={starting}
          className="mt-4 rounded-md bg-primary-500 px-6 py-2 text-sm font-semibold text-white disabled:opacity-50"
        >
          {t['teacher.training.startExam']}
        </button>
      </section>
    )
  }

  if (status === 'in_progress' && attempt) {
    return (
      <section className="px-4 py-6">
        {remainingSeconds !== null && (
          <p className="mb-4 text-right text-sm font-semibold text-primary-700">
            {Math.floor(remainingSeconds / 60)}:{String(remainingSeconds % 60).padStart(2, '0')}
          </p>
        )}
        <div className="space-y-6">
          {attempt.questions.map((question) => (
            <div key={question.id} className="rounded-md bg-white p-4 shadow-sm">
              <p className="font-semibold text-primary-800">{question.question_text}</p>
              <div className="mt-2 space-y-1">
                {question.options.map((option) => (
                  <label key={option.id} className="flex items-center gap-2 text-sm">
                    <input
                      type="radio"
                      name={`question-${question.id}`}
                      checked={(answers[question.id] ?? [])[0] === option.id}
                      onChange={() => handleOptionChange(question.id, option.id)}
                    />
                    {option.option_text}
                  </label>
                ))}
              </div>
            </div>
          ))}
        </div>
        <button
          type="button"
          onClick={handleSubmit}
          disabled={submitting}
          className="mt-6 rounded-md bg-primary-500 px-6 py-2 text-sm font-semibold text-white disabled:opacity-50"
        >
          {t['teacher.training.submitExam']}
        </button>
      </section>
    )
  }

  return (
    <section className="px-4 py-10 text-center">
      <h1 className="text-2xl font-bold text-primary-800">
        {result?.passed ? t['teacher.training.passed'] : t['teacher.training.failed']}
      </h1>
      <p className="mt-2 text-sm text-primary-600">
        {result?.score} / {result?.total_possible_marks}
      </p>
      <button
        type="button"
        onClick={() => navigate(`/training/${id}`)}
        className="mt-4 rounded-md bg-primary-500 px-6 py-2 text-sm font-semibold text-white"
      >
        {t['teacher.training.backToCourse']}
      </button>
    </section>
  )
}
```

Add the `teacher.training.examNotAvailable`, `.readyToStart`, `.minutes`, `.noTimeLimit`, `.submitExam`, `.passed`, `.failed`, `.backToCourse` keys to the teacher app's locale dictionaries.

- [ ] **Step 2: Register the route**

In `frontend/apps/teacher/src/App.tsx`, add the import `import TrainingExamRunnerPage from './pages/TrainingExamRunnerPage'` and:

```tsx
<Route path="training/:courseId/exam" element={<TrainingExamRunnerPage />} />
```

- [ ] **Step 3: Verify compile and smoke-test**

Run: `cd frontend/apps/teacher && npx tsc --noEmit`
Expected: no errors.

Manually: complete a course's videos, click "Start Exam," answer the question(s), submit, and confirm the pass/fail screen shows the right score. Retake until `max_attempts` is reached (if configured) and confirm the course page's exam panel reverts to locked with the attempts-exhausted message.

- [ ] **Step 4: Commit**

```bash
git add -A
git commit -m "Add teacher training exam runner page"
```

---

### Task 31: My Certificates list + printable certificate

**Files:**
- Create: `frontend/apps/teacher/src/pages/TrainingCertificatesPage.tsx`
- Create: `frontend/apps/teacher/src/pages/TrainingCertificatePage.tsx`
- Modify: `frontend/apps/teacher/src/App.tsx` (routes)

**Interfaces:**
- Consumes: `listMyTeacherTrainingCertificates`, `getTeacherTrainingCertificate` (Task 21).
- Produces: `/training/certificates` and `/training/certificates/:certificateId` — the latter follows the exact `window.print()` pattern of the student portal's `CertificatePage.tsx`, reading from the persisted record instead of router state (re-visitable later, not a one-shot).

- [ ] **Step 1: Create the list page**

```tsx
import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { listMyTeacherTrainingCertificates, type TeacherTrainingCertificate } from '@ttla/api-client'
import { useAuth } from '@ttla/auth'
import { useLocale } from '../lib/locale'

export default function TrainingCertificatesPage() {
  const { token } = useAuth()
  const { t } = useLocale()
  const [certificates, setCertificates] = useState<TeacherTrainingCertificate[]>([])

  useEffect(() => {
    if (!token) return
    listMyTeacherTrainingCertificates(token).then((result) => setCertificates(result.data))
  }, [token])

  return (
    <section className="px-4 py-6 lg:px-6">
      <h1 className="text-2xl font-bold text-primary-800">{t['teacher.training.myCertificates']}</h1>
      {certificates.length === 0 && <p className="mt-4 text-sm text-primary-600">{t['teacher.training.noCertificates']}</p>}
      <ul className="mt-4 space-y-2">
        {certificates.map((certificate) => (
          <li key={certificate.id}>
            <Link
              to={`/training/certificates/${certificate.id}`}
              className="block rounded-md bg-white p-4 shadow-sm hover:border-primary-400"
            >
              <p className="font-semibold text-primary-800">{certificate.course_title}</p>
              <p className="text-xs text-primary-500">{certificate.certificate_number}</p>
            </Link>
          </li>
        ))}
      </ul>
    </section>
  )
}
```

- [ ] **Step 2: Create the printable certificate page**

```tsx
import { useEffect, useState } from 'react'
import { useParams } from 'react-router-dom'
import { getTeacherTrainingCertificate, type TeacherTrainingCertificate } from '@ttla/api-client'
import { useAuth } from '@ttla/auth'
import { useLocale } from '../lib/locale'

export default function TrainingCertificatePage() {
  const { certificateId } = useParams<{ certificateId: string }>()
  const { token } = useAuth()
  const { t } = useLocale()
  const [certificate, setCertificate] = useState<TeacherTrainingCertificate | null>(null)

  useEffect(() => {
    if (!token || !certificateId) return
    getTeacherTrainingCertificate(Number(certificateId), token).then((result) => setCertificate(result.data))
  }, [token, certificateId])

  if (!certificate) {
    return <p className="px-4 py-6">{t['teacher.training.loading']}</p>
  }

  return (
    <section className="px-4 py-10">
      <div className="mx-auto max-w-2xl rounded-lg border-4 border-primary-500 bg-white p-10 text-center shadow-sm">
        <h1 className="text-3xl font-bold text-primary-800">{t['teacher.training.certificateOfCompletion']}</h1>
        <p className="mt-6 text-lg text-primary-700">{certificate.teacher_name}</p>
        <p className="mt-2 text-primary-600">{certificate.course_title}</p>
        <p className="mt-6 text-sm text-primary-500">
          {t['teacher.training.score']}: {certificate.score_percent}%
        </p>
        <p className="mt-1 text-xs text-primary-400">{certificate.certificate_number}</p>
        <p className="mt-1 text-xs text-primary-400">{new Date(certificate.issued_at).toLocaleDateString()}</p>
      </div>
      <div className="mt-6 text-center print:hidden">
        <button
          type="button"
          onClick={() => window.print()}
          className="rounded-md bg-primary-500 px-6 py-2 text-sm font-semibold text-white"
        >
          {t['teacher.training.print']}
        </button>
      </div>
    </section>
  )
}
```

Add the `teacher.training.noCertificates`, `.certificateOfCompletion`, `.score`, `.print` keys to the teacher app's locale dictionaries.

- [ ] **Step 3: Register the routes**

In `frontend/apps/teacher/src/App.tsx`, add the imports and routes:

```tsx
import TrainingCertificatesPage from './pages/TrainingCertificatesPage'
import TrainingCertificatePage from './pages/TrainingCertificatePage'
```

```tsx
<Route path="training/certificates" element={<TrainingCertificatesPage />} />
<Route path="training/certificates/:certificateId" element={<TrainingCertificatePage />} />
```

- [ ] **Step 4: Verify the full teacher app builds and run the end-to-end smoke test**

Run: `cd frontend/apps/teacher && npx tsc --noEmit`
Expected: no errors — every page this plan's teacher-portal tasks created now resolves.

Full manual walkthrough: as a teacher whose school matches a published course's level, open My Courses → open the course → watch the video(s) to completion → Start Exam → answer and submit → see Passed → navigate to My Certificates → open the certificate → confirm it prints cleanly (print preview, not an actual printer).

- [ ] **Step 5: Commit**

```bash
git add -A
git commit -m "Add My Certificates list and printable certificate page to the teacher portal"
```
