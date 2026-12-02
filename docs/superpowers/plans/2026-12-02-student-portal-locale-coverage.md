# Student Portal EN/BN Locale Coverage Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make the student portal's EN/BN toggle cover bilingual database
content (subject/class/student/grade/holiday/book/chapter/exam names), not
just static UI chrome — default the locale to English, and relabel the
switcher button from "বাং"/"EN" to "BN"/"EN".

**Architecture:** A single shared `pickLocalized(locale, name, bnName)`
helper in `@ttla/i18n` replaces every hardcoded `x.bn_name ?? x.name` read
across the student app. Backend endpoints that only ever send the plain
English name today gain a `*_bn_name` sibling field (purely additive — never
remove or repurpose an existing field, so nothing else that reads these
endpoints changes behavior).

**Tech Stack:** Laravel 12 (PHP 8.5) backend, React + TypeScript + Vite
frontend (pnpm/npm workspaces), PHPUnit, Vitest.

**Spec:** `docs/superpowers/specs/2026-12-02-student-portal-locale-coverage-design.md`

## Global Constraints

- Teacher portal and Management portal must see **zero behavior change**.
  Every backend change is additive (new field alongside an existing one);
  never rename, remove, or change the meaning of an existing field.
- Default locale becomes `'en'` (was `'bn'`).
- Switcher label becomes "BN" (was "বাং"); "EN" stays "EN".
- `pickLocalized(locale, name, bnName)`: returns `bnName ?? name ?? ''` when
  `locale === 'bn'`, else `name ?? bnName ?? ''` — always falls back to
  whichever value exists rather than showing a blank.
- Run `vendor/bin/pint --dirty --format agent` after any PHP change, and
  `npx tsc -b` from `frontend/apps/student` after any TypeScript change, as
  part of every task before committing.
- `MyProfilePage.tsx` (editing one's own `bn_name`) is never touched.

---

### Task 1: `pickLocalized` helper in `@ttla/i18n`

**Files:**
- Modify: `frontend/packages/i18n/src/index.ts`
- Test: `frontend/packages/i18n/src/index.test.ts`

**Interfaces:**
- Produces: `pickLocalized(locale: Locale, name: string | null | undefined, bnName: string | null | undefined): string` — every later frontend task imports this from `@ttla/i18n`.

- [ ] **Step 1: Write the failing test**

Append to `frontend/packages/i18n/src/index.test.ts`:

```ts
import { describe, expect, it } from 'vitest'
import { getCommonStrings, pickLocalized } from './index'

describe('getCommonStrings', () => {
  it('defaults to English', () => {
    expect(getCommonStrings()['dashboard.statusOk']).toBe('Connected')
  })

  it('returns Bangla strings when requested', () => {
    expect(getCommonStrings('bn')['dashboard.statusOk']).toBe('সংযুক্ত')
  })
})

describe('pickLocalized', () => {
  it('prefers the English name in en locale', () => {
    expect(pickLocalized('en', 'Mathematics', 'গণিত')).toBe('Mathematics')
  })

  it('prefers the Bangla name in bn locale', () => {
    expect(pickLocalized('bn', 'Mathematics', 'গণিত')).toBe('গণিত')
  })

  it('falls back to Bangla in en locale when the English name is missing', () => {
    expect(pickLocalized('en', null, 'গণিত')).toBe('গণিত')
  })

  it('falls back to English in bn locale when the Bangla name is missing', () => {
    expect(pickLocalized('bn', 'Mathematics', null)).toBe('Mathematics')
  })

  it('returns an empty string when both are missing', () => {
    expect(pickLocalized('en', null, undefined)).toBe('')
  })
})
```

- [ ] **Step 2: Run the test to verify it fails**

Run (from `frontend/`): `npx vitest run packages/i18n`
Expected: FAIL — `pickLocalized` is not exported from `./index`.

- [ ] **Step 3: Implement `pickLocalized`**

In `frontend/packages/i18n/src/index.ts`, add below `getCommonStrings`:

```ts
export function pickLocalized(
  locale: Locale,
  name: string | null | undefined,
  bnName: string | null | undefined,
): string {
  if (locale === 'bn') return bnName ?? name ?? ''
  return name ?? bnName ?? ''
}
```

- [ ] **Step 4: Run the test to verify it passes**

Run: `npx vitest run packages/i18n`
Expected: PASS, all 7 tests (2 existing + 5 new).

- [ ] **Step 5: Commit**

```bash
git add frontend/packages/i18n/src/index.ts frontend/packages/i18n/src/index.test.ts
git commit -m "Add pickLocalized() helper for locale-aware bilingual field display"
```

---

### Task 2: Default locale to English + relabel the switcher to BN/EN

**Files:**
- Modify: `frontend/apps/student/src/lib/locale.tsx:10-30`
- Modify: `frontend/apps/student/src/components/StudentAppShell.tsx:23-32`
- Modify: `frontend/apps/student/src/components/SiteShell.tsx` (its own near-identical `LanguageSwitcher`, around line 28-51)

No backend dependency. No automated test (pure default-value + label-text
change) — verify via `npx tsc -b` and a manual `localStorage` check (below).

- [ ] **Step 1: Change the default locale**

In `frontend/apps/student/src/lib/locale.tsx`, replace:

```ts
function getStoredLocale(): Locale {
  const stored = localStorage.getItem(LOCALE_STORAGE_KEY)
  return isLocale(stored) ? stored : 'bn'
}
```

with:

```ts
function getStoredLocale(): Locale {
  const stored = localStorage.getItem(LOCALE_STORAGE_KEY)
  return isLocale(stored) ? stored : 'en'
}
```

And replace the now-stale comment above `LocaleProvider`:

```ts
  // Default is 'bn' (not getCommonStrings()'s own 'en' default) to match
  // this app's pre-existing behavior: every page hardcoded getCommonStrings('bn')
  // before this provider existed.
```

with:

```ts
  // Default is 'en' — first-time visitors with no stored preference see
  // English; switching to Bangla (and bilingual database content following
  // it) is an explicit opt-in via the header's language switcher.
```

- [ ] **Step 2: Relabel the dashboard header switcher**

In `frontend/apps/student/src/components/StudentAppShell.tsx`, inside the
`LanguageSwitcher` function, replace the Bangla button's text:

```tsx
      >
        বাং
      </button>
```

with:

```tsx
      >
        BN
      </button>
```

(Leave the `EN` button and all `onClick`/`aria-pressed`/className logic
unchanged — this is a text-only change.)

- [ ] **Step 3: Relabel the public header switcher**

Run: `grep -n "বাং" frontend/apps/student/src/components/SiteShell.tsx`
to confirm the exact line (it is `SiteShell.tsx`'s own separate copy of the
same `LanguageSwitcher` component, not shared code). Apply the identical
text-only change there: `বাং` → `BN`.

- [ ] **Step 4: Typecheck**

Run (from `frontend/apps/student`): `npx tsc -b`
Expected: no errors.

- [ ] **Step 5: Manual verification**

In a browser devtools console on the student portal (or via
`localStorage.clear()` then reload), confirm:
- With no `ttla.studentLocale` key in `localStorage`, the UI renders in
  English and the switcher shows the "EN" button highlighted.
- The switcher's Bangla button reads "BN" in both the public header and the
  logged-in dashboard header.

- [ ] **Step 6: Commit**

```bash
git add frontend/apps/student/src/lib/locale.tsx frontend/apps/student/src/components/StudentAppShell.tsx frontend/apps/student/src/components/SiteShell.tsx
git commit -m "Default student portal locale to English; relabel switcher to BN/EN"
```

---

### Task 3: Backend — `StudentDashboardBuilder` gains `*_bn_name` siblings

**Files:**
- Modify: `backend/app/Support/StudentDashboardBuilder.php:58-65,100-109,135-140,142-147`
- Modify: `frontend/packages/api-client/src/index.ts:2231-2254` (`StudentDashboardExam`, `StudentDashboardChapter`, `StudentDashboardSubject`)
- Test: `backend/tests/Feature/StudentDashboardControllerTest.php`

This endpoint (`GET /student-profiles/{id}/dashboard`) is consumed only by
the student portal (confirmed: no teacher/management api-client caller of
`getStudentDashboard`), so these three fields can safely gain `bn_name`
siblings with no compatibility concern.

**Interfaces:**
- Produces (backend JSON): each subject row gains `subject_bn_name`; each
  chapter row gains `chapter_bn_name`; each exam row gains `exam_bn_name`
  (all `string | null`).

- [ ] **Step 1: Write the failing test**

Add to `backend/tests/Feature/StudentDashboardControllerTest.php` (inside
the `StudentDashboardControllerTest` class, after
`test_a_practice_exam_never_appears_in_the_dashboard_rollup`):

```php
    public function test_the_dashboard_includes_bangla_name_siblings(): void
    {
        $this->subject->update(['bn_name' => 'গণিত']);
        $this->version->subjects()->attach($this->subject->id);

        $book = \App\Models\Book::create([
            'class_version_id' => $this->version->id,
            'subject_id' => $this->subject->id,
            'name' => 'Mathematics Book',
        ]);
        \App\Models\Chapter::create([
            'book_id' => $book->id,
            'name' => 'Whole Numbers',
            'bn_name' => 'পূর্ণ সংখ্যা',
        ]);

        Exam::create([
            'class_version_id' => $this->version->id,
            'subject_id' => $this->subject->id,
            'academic_year_id' => $this->academicYear->id,
            'school_id' => $this->school->id,
            'district_id' => $this->school->district_id,
            'name' => 'Midterm',
            'bn_name' => 'মধ্যবর্তী পরীক্ষা',
            'selection_mode' => 'fixed',
            'marks_per_question' => 1,
            'status' => 'published',
        ]);

        $response = $this->actingAs($this->studentUser, 'sanctum')
            ->getJson("/api/v1/student-profiles/{$this->profile->id}/dashboard")
            ->assertOk();

        $response->assertJsonPath('data.subjects.0.subject_bn_name', 'গণিত');
        $response->assertJsonPath('data.subjects.0.chapters.0.chapter_bn_name', 'পূর্ণ সংখ্যা');
        $response->assertJsonPath('data.subjects.0.exams.0.exam_bn_name', 'মধ্যবর্তী পরীক্ষা');
    }
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `php artisan test --compact --filter=test_the_dashboard_includes_bangla_name_siblings`
Expected: FAIL — `subject_bn_name` is not present in the response (missing
key, or `assertJsonPath` failure).

- [ ] **Step 3: Implement the backend field additions**

In `backend/app/Support/StudentDashboardBuilder.php`:

Change the chapter query's column selection (currently
`->get(['id', 'name'])`) to include `bn_name`:

```php
        $chapters = Chapter::query()
            ->whereHas('book', fn ($query) => $query
                ->where('class_version_id', $classVersionId)
                ->where('subject_id', $subject->id)
                ->where('is_active', true))
            ->orderBy('book_id')
            ->orderBy('order_index')
            ->orderBy('name')
            ->get(['id', 'name', 'bn_name']);
```

Change the chapter rollup to include `chapter_bn_name`:

```php
            return [
                'chapter_id' => $chapter->id,
                'chapter_name' => $chapter->name,
                'chapter_bn_name' => $chapter->bn_name,
                'video_total' => $chapterVideos->count(),
                'materials_total' => $chapterMaterials->count(),
                'materials_accessed' => $chapterMaterials->filter(fn ($material) => $accessedMaterialIds->contains($material->id))->count(),
            ];
```

Change the exam query's column selection to include `bn_name`:

```php
        $exams = Exam::query()
            ->where('class_version_id', $classVersionId)
            ->where('subject_id', $subject->id)
            ->where('academic_year_id', $academicYearId)
            ->where('status', 'published')
            ->where('is_practice', false)
            ->orderBy('name')
            ->get(['id', 'name', 'bn_name', 'max_attempts']);
```

Change the exam rollup to include `exam_bn_name`:

```php
            return [
                'exam_id' => $exam->id,
                'exam_name' => $exam->name,
                'exam_bn_name' => $exam->bn_name,
                'attempts_used' => $examAttempts->count(),
                'max_attempts' => $exam->max_attempts,
                'best_score' => $best?->score,
                'total_possible_marks' => $best?->total_possible_marks,
                'passed' => $submitted->isEmpty() || $submitted->every(fn ($attempt) => $attempt->passed === null)
                    ? null
                    : $submitted->contains('passed', true),
            ];
```

Change the subject row to include `subject_bn_name`:

```php
        return [
            'subject_id' => $subject->id,
            'subject_name' => $subject->name,
            'subject_bn_name' => $subject->bn_name,
            'chapters' => $chapterRollups,
            'exams' => $examRollups,
        ];
```

- [ ] **Step 4: Run the test to verify it passes**

Run: `php artisan test --compact --filter=test_the_dashboard_includes_bangla_name_siblings`
Expected: PASS.

- [ ] **Step 5: Run the full file to check for regressions**

Run: `php artisan test --compact tests/Feature/StudentDashboardControllerTest.php`
Expected: all tests PASS (7 total, including the new one).

- [ ] **Step 6: Update the TS types**

In `frontend/packages/api-client/src/index.ts`, update the three interfaces:

```ts
export interface StudentDashboardExam {
  exam_id: number
  exam_name: string
  exam_bn_name: string | null
  attempts_used: number
  max_attempts: number | null
  best_score: number | null
  total_possible_marks: number | null
  passed: boolean | null
}

export interface StudentDashboardChapter {
  chapter_id: number
  chapter_name: string
  chapter_bn_name: string | null
  video_total: number
  materials_total: number
  materials_accessed: number
}

export interface StudentDashboardSubject {
  subject_id: number
  subject_name: string
  subject_bn_name: string | null
  chapters: StudentDashboardChapter[]
  exams: StudentDashboardExam[]
}
```

- [ ] **Step 7: Run Pint**

Run: `vendor/bin/pint --dirty --format agent` (from `backend/`)
Expected: `{"tool":"pint","result":"passed"}`

- [ ] **Step 8: Commit**

```bash
git add backend/app/Support/StudentDashboardBuilder.php backend/tests/Feature/StudentDashboardControllerTest.php frontend/packages/api-client/src/index.ts
git commit -m "Add bn_name siblings to the student dashboard rollup (subject/chapter/exam)"
```

---

### Task 4: Backend — `UserResource` gains `bn_name`; `SelectChildPage` uses it

**Files:**
- Modify: `backend/app/Http/Resources/Api/V1/UserResource.php`
- Modify: `frontend/packages/api-client/src/index.ts:2142` (`StudentProfile.user` inline type)
- Modify: `frontend/apps/student/src/pages/SelectChildPage.tsx`
- Test: `backend/tests/Feature/GuardianControllerTest.php`

`UserResource` is shared across the whole app, but this adds a field — it
never changes or removes one, so every other consumer (teacher,
management) is unaffected.

**Interfaces:**
- Produces (backend JSON): the `user` object anywhere `UserResource` is
  used gains `bn_name: string | null`.

- [ ] **Step 1: Write the failing test**

Add to `backend/tests/Feature/GuardianControllerTest.php`, after
`test_my_children_returns_every_student_linked_to_the_guardian`:

```php
    public function test_my_children_includes_each_childs_bn_name(): void
    {
        $guardianUser = GuardianUser::factory()->create();
        $guardian = Guardian::create(['user_id' => $guardianUser->id, 'name' => 'Guardian', 'phone' => '0100000031']);

        $child = StudentUser::factory()->create(['bn_name' => 'শিশু']);
        $profile = StudentProfile::create(['user_id' => $child->id, 'roll_number' => '1']);
        $guardian->students()->attach($profile->id, ['relation' => 'father', 'is_primary' => true]);

        $this->actingAs($guardianUser, 'sanctum')
            ->getJson('/api/v1/guardians/me/children')
            ->assertOk()
            ->assertJsonPath('data.0.user.bn_name', 'শিশু');
    }
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `php artisan test --compact --filter=test_my_children_includes_each_childs_bn_name`
Expected: FAIL — `data.0.user.bn_name` key does not exist in the response.

- [ ] **Step 3: Add `bn_name` to `UserResource`**

In `backend/app/Http/Resources/Api/V1/UserResource.php`, change:

```php
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
```

to:

```php
            'name' => $this->name,
            'bn_name' => $this->bn_name,
            'email' => $this->email,
            'phone' => $this->phone,
```

- [ ] **Step 4: Run the test to verify it passes**

Run: `php artisan test --compact --filter=test_my_children_includes_each_childs_bn_name`
Expected: PASS.

- [ ] **Step 5: Run the full GuardianControllerTest file and a sampling of other UserResource consumers for regressions**

Run: `php artisan test --compact tests/Feature/GuardianControllerTest.php`
Expected: all PASS (4 tests).

Run: `php artisan test --compact tests/Feature/StudentProfileControllerTest.php tests/Feature/UserControllerTest.php`
(If `UserControllerTest.php` does not exist, skip it — the point is any
existing snapshot-style JSON assertion on a `user` object must still pass,
since this change is additive-only and no existing test asserts an exact
closed set of keys via `assertJsonCount` on the user object.)

- [ ] **Step 6: Update the `StudentProfile` TS type**

In `frontend/packages/api-client/src/index.ts`, change:

```ts
  user?: { id: number; name: string; email: string | null; phone: string | null } | null
```

to:

```ts
  user?: { id: number; name: string; bn_name: string | null; email: string | null; phone: string | null } | null
```

- [ ] **Step 7: Update `SelectChildPage.tsx` to use `pickLocalized`**

Current code (`frontend/apps/student/src/pages/SelectChildPage.tsx`):

```tsx
import { useEffect, useState } from 'react'
import { Navigate, useNavigate } from 'react-router-dom'
import { listMyChildren, type StudentProfile } from '@ttla/api-client'
import { useAuth } from '@ttla/auth'
import { useLocale } from '../lib/locale'
import { useGuardianChild } from '../lib/guardianChild'
```

Add the `pickLocalized` import:

```tsx
import { useEffect, useState } from 'react'
import { Navigate, useNavigate } from 'react-router-dom'
import { listMyChildren, type StudentProfile } from '@ttla/api-client'
import { pickLocalized } from '@ttla/i18n'
import { useAuth } from '@ttla/auth'
import { useLocale } from '../lib/locale'
import { useGuardianChild } from '../lib/guardianChild'
```

Change the destructure:

```tsx
  const { t } = useLocale()
```

to:

```tsx
  const { t, locale } = useLocale()
```

Change the child card label (currently):

```tsx
              <span className="block text-base font-semibold text-primary-900">{child.user?.name ?? child.student_id}</span>
```

to:

```tsx
              <span className="block text-base font-semibold text-primary-900">
                {pickLocalized(locale, child.user?.name, child.user?.bn_name) || child.student_id}
              </span>
```

- [ ] **Step 8: Typecheck**

Run (from `frontend/apps/student`): `npx tsc -b`
Expected: no errors.

- [ ] **Step 9: Run Pint**

Run (from `backend/`): `vendor/bin/pint --dirty --format agent`
Expected: `{"tool":"pint","result":"passed"}`

- [ ] **Step 10: Commit**

```bash
git add backend/app/Http/Resources/Api/V1/UserResource.php backend/tests/Feature/GuardianControllerTest.php frontend/packages/api-client/src/index.ts frontend/apps/student/src/pages/SelectChildPage.tsx
git commit -m "Add bn_name to UserResource; show it on the guardian child picker"
```

---

### Task 5: Backend — `AttendanceController::mine()` gains `holiday_bn_name`

**Files:**
- Modify: `backend/app/Http/Controllers/Api/V1/AttendanceController.php:305-310` (inside `mine()`)
- Modify: `frontend/packages/api-client/src/index.ts:2487-2491` (`MyAttendanceDay`)
- Test: `backend/tests/Feature/AttendanceControllerTest.php`

`mine()` is its own self-contained method (not sharing a helper with
`report()`/`dateRange()`), so this change touches no other endpoint.

**Interfaces:**
- Produces (backend JSON): `/attendances/mine`'s `data.days[].holiday_bn_name: string | null`.

- [ ] **Step 1: Write the failing test**

Add to `backend/tests/Feature/AttendanceControllerTest.php`, after
`test_student_can_view_their_own_monthly_attendance`:

```php
    public function test_student_sees_the_holidays_bangla_name_on_their_own_attendance(): void
    {
        Holiday::create(['type' => 'weekly', 'day_of_week' => 'sunday', 'name' => 'Weekend', 'bn_name' => 'সাপ্তাহিক ছুটি']);

        $student = $this->studentInSection();

        $response = $this->actingAs($student, 'sanctum')
            ->getJson('/api/v1/attendances/mine?year=2026&month=11')
            ->assertOk();

        $sunday22 = collect($response->json('data.days'))->firstWhere('date', '2026-11-22');
        $this->assertSame('সাপ্তাহিক ছুটি', $sunday22['holiday_bn_name']);
    }
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `php artisan test --compact --filter=test_student_sees_the_holidays_bangla_name_on_their_own_attendance`
Expected: FAIL — `holiday_bn_name` key missing.

- [ ] **Step 3: Add the field**

In `backend/app/Http/Controllers/Api/V1/AttendanceController.php`, inside
`mine()`, change:

```php
            $days[] = [
                'date' => $cursor->toDateString(),
                'status' => $record?->status,
                'holiday_name' => $holiday?->name,
            ];
```

to:

```php
            $days[] = [
                'date' => $cursor->toDateString(),
                'status' => $record?->status,
                'holiday_name' => $holiday?->name,
                'holiday_bn_name' => $holiday?->bn_name,
            ];
```

- [ ] **Step 4: Run the test to verify it passes**

Run: `php artisan test --compact --filter=test_student_sees_the_holidays_bangla_name_on_their_own_attendance`
Expected: PASS.

- [ ] **Step 5: Run the full file for regressions**

Run: `php artisan test --compact tests/Feature/AttendanceControllerTest.php`
Expected: all PASS.

- [ ] **Step 6: Update the TS type**

In `frontend/packages/api-client/src/index.ts`, change:

```ts
export interface MyAttendanceDay {
  date: string
  status: AttendanceStatus | null
  holiday_name: string | null
}
```

to:

```ts
export interface MyAttendanceDay {
  date: string
  status: AttendanceStatus | null
  holiday_name: string | null
  holiday_bn_name: string | null
}
```

- [ ] **Step 7: Run Pint**

Run (from `backend/`): `vendor/bin/pint --dirty --format agent`
Expected: `{"tool":"pint","result":"passed"}`

- [ ] **Step 8: Commit**

```bash
git add backend/app/Http/Controllers/Api/V1/AttendanceController.php backend/tests/Feature/AttendanceControllerTest.php frontend/packages/api-client/src/index.ts
git commit -m "Add holiday_bn_name to the student's own monthly attendance endpoint"
```

---

### Task 6: Backend — `MarksheetBuilder` gains English-only siblings for the shared subject/grade fields

**Files:**
- Modify: `backend/app/Support/MarksheetBuilder.php` (the `subjectResults()` private method)
- Modify: `frontend/packages/api-client/src/index.ts:2937-2952` (`AcademicExamMarksheetSubject`)
- Test: `backend/tests/Feature/AcademicExamMarkMineControllerTest.php`

`subject_name`/`grade_name` are shared with teacher/management marksheet
lookups (same `MarksheetBuilder::build()` call, reached via
`academic-exam-marks/marksheet` for staff and `/mine` for students) and
already mean "bn_name-preferred merge" — leave them exactly as-is. Add two
new fields holding the plain English values, for the student portal's
exclusive use in English mode.

**Interfaces:**
- Produces (backend JSON): each subject row in a marksheet gains
  `subject_name_en: string` and `grade_name_en: string | null`.

- [ ] **Step 1: Write the failing test**

Add to `backend/tests/Feature/AcademicExamMarkMineControllerTest.php`,
after `test_mine_returns_the_marksheet_for_a_published_term`:

```php
    public function test_mine_includes_english_only_subject_and_grade_name_siblings(): void
    {
        $this->subject->update(['bn_name' => 'গণিত']);
        \App\Models\AcademicGradeConfigure::create([
            'min_percent' => 80,
            'max_percent' => 100,
            'grade_name' => 'A+',
            'bn_grade_name' => 'এ প্লাস',
            'grade_point' => 5,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->actingAs($this->student, 'sanctum')
            ->getJson("/api/v1/academic-exam-marks/mine?academic_exam_term_id={$this->publishedTerm->id}&academic_year_id={$this->year->id}")
            ->assertOk()
            ->assertJsonPath('data.subjects.0.subject_name', 'গণিত')
            ->assertJsonPath('data.subjects.0.subject_name_en', 'Mathematics')
            ->assertJsonPath('data.subjects.0.grade_name', 'এ প্লাস')
            ->assertJsonPath('data.subjects.0.grade_name_en', 'A+');
    }
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `php artisan test --compact --filter=test_mine_includes_english_only_subject_and_grade_name_siblings`
Expected: FAIL — `subject_name_en`/`grade_name_en` keys missing (the
`subject_name`/`grade_name` assertions already pass today, since that
merge logic already exists — only the two new keys are new).

- [ ] **Step 3: Add the two new fields**

In `backend/app/Support/MarksheetBuilder.php`, inside the private
`subjectResults()` method, change the returned array (currently ending
with `'passed' => $passed,`) from:

```php
                return [
                    'subject_id' => $mark->subject_id,
                    'subject_name' => $mark->subject?->bn_name ?? $mark->subject?->name ?? '',
                    'cq' => $mark->cq_marks_obtained,
                    'cq_full' => $configure->cq_full_marks,
                    'mcq' => $mark->mcq_marks_obtained,
                    'mcq_full' => $configure->mcq_full_marks,
                    'practical' => $mark->practical_marks_obtained,
                    'practical_full' => $configure->practical_full_marks,
                    'total_obtained' => $totalObtained,
                    'total_full' => $totalFull,
                    'percent' => $percent,
                    'grade_name' => $grade?->bn_grade_name ?? $grade?->grade_name,
                    'grade_point' => $grade !== null ? (float) $grade->grade_point : null,
                    'passed' => $passed,
                ];
```

to:

```php
                return [
                    'subject_id' => $mark->subject_id,
                    'subject_name' => $mark->subject?->bn_name ?? $mark->subject?->name ?? '',
                    'subject_name_en' => $mark->subject?->name ?? '',
                    'cq' => $mark->cq_marks_obtained,
                    'cq_full' => $configure->cq_full_marks,
                    'mcq' => $mark->mcq_marks_obtained,
                    'mcq_full' => $configure->mcq_full_marks,
                    'practical' => $mark->practical_marks_obtained,
                    'practical_full' => $configure->practical_full_marks,
                    'total_obtained' => $totalObtained,
                    'total_full' => $totalFull,
                    'percent' => $percent,
                    'grade_name' => $grade?->bn_grade_name ?? $grade?->grade_name,
                    'grade_name_en' => $grade?->grade_name,
                    'grade_point' => $grade !== null ? (float) $grade->grade_point : null,
                    'passed' => $passed,
                ];
```

Also update the method's docblock return-type annotation (directly above
`private function subjectResults`) to add `subject_name_en:string` after
`subject_name:string`, and `grade_name_en:?string` after `grade_name:?string`.

- [ ] **Step 4: Run the test to verify it passes**

Run: `php artisan test --compact --filter=test_mine_includes_english_only_subject_and_grade_name_siblings`
Expected: PASS.

- [ ] **Step 5: Run the full marksheet test suite for regressions**

Run: `php artisan test --compact tests/Feature/AcademicExamMarkMineControllerTest.php tests/Feature/AcademicExamMarkControllerTest.php tests/Feature/StudentPromotionControllerTest.php`
Expected: all PASS (the same 64 tests that passed before, plus the new one).

- [ ] **Step 6: Update the TS type**

In `frontend/packages/api-client/src/index.ts`, change:

```ts
export interface AcademicExamMarksheetSubject {
  subject_id: number
  subject_name: string
  cq: number | null
  cq_full: number | null
  mcq: number | null
  mcq_full: number | null
  practical: number | null
  practical_full: number | null
  total_obtained: number
  total_full: number
  percent: number
  grade_name: string | null
  grade_point: number | null
  passed: boolean
}
```

to:

```ts
export interface AcademicExamMarksheetSubject {
  subject_id: number
  subject_name: string
  subject_name_en: string
  cq: number | null
  cq_full: number | null
  mcq: number | null
  mcq_full: number | null
  practical: number | null
  practical_full: number | null
  total_obtained: number
  total_full: number
  percent: number
  grade_name: string | null
  grade_name_en: string | null
  grade_point: number | null
  passed: boolean
}
```

- [ ] **Step 7: Run Pint**

Run (from `backend/`): `vendor/bin/pint --dirty --format agent`
Expected: `{"tool":"pint","result":"passed"}`

- [ ] **Step 8: Commit**

```bash
git add backend/app/Support/MarksheetBuilder.php backend/tests/Feature/AcademicExamMarkMineControllerTest.php frontend/packages/api-client/src/index.ts
git commit -m "Add English-only subject_name_en/grade_name_en siblings to the marksheet"
```

---

### Task 7: Frontend — `ClassRoutinePage.tsx`

**Files:**
- Modify: `frontend/apps/student/src/pages/dashboard/ClassRoutinePage.tsx:1-6,95,153-157,258`

No backend dependency (already raw pairs). No new automated test —
TypeScript + manual check.

- [ ] **Step 1: Add the import**

Change:

```tsx
import { useEffect, useState } from 'react'
import { getSchool, listMyClassRoutines, type ClassRoutine, type School } from '@ttla/api-client'
import { useAuth } from '@ttla/auth'
import type { CommonStrings } from '@ttla/i18n'
```

to:

```tsx
import { useEffect, useState } from 'react'
import { getSchool, listMyClassRoutines, type ClassRoutine, type School } from '@ttla/api-client'
import { pickLocalized } from '@ttla/i18n'
import { useAuth } from '@ttla/auth'
import type { CommonStrings } from '@ttla/i18n'
```

- [ ] **Step 2: Add `locale` to the destructure**

Change (line 95):

```tsx
  const { t } = useLocale()
```

to:

```tsx
  const { t, locale } = useLocale()
```

- [ ] **Step 3: Replace the four heading-name reads**

Change (lines 153-157):

```tsx
  const className = first?.class ? (first.class.bn_name ?? first.class.name) : ''
  const academicYearName = first?.academic_year?.name ?? ''
  const versionName = first?.class_version ? (first.class_version.bn_name ?? first.class_version.name) : ''
  const shiftName = first?.shift ? (first.shift.bn_name ?? first.shift.name) : ''
  const sectionName = first?.section ? (first.section.bn_name ?? first.section.name) : ''
```

to:

```tsx
  const className = first?.class ? pickLocalized(locale, first.class.name, first.class.bn_name) : ''
  const academicYearName = first?.academic_year?.name ?? ''
  const versionName = first?.class_version ? pickLocalized(locale, first.class_version.name, first.class_version.bn_name) : ''
  const shiftName = first?.shift ? pickLocalized(locale, first.shift.name, first.shift.bn_name) : ''
  const sectionName = first?.section ? pickLocalized(locale, first.section.name, first.section.bn_name) : ''
```

- [ ] **Step 4: Replace the subject-cell read**

Change (line 258):

```tsx
                              {entry.subject ? (entry.subject.bn_name ?? entry.subject.name) : ''}
```

to:

```tsx
                              {entry.subject ? pickLocalized(locale, entry.subject.name, entry.subject.bn_name) : ''}
```

- [ ] **Step 5: Typecheck**

Run (from `frontend/apps/student`): `npx tsc -b`
Expected: no errors.

- [ ] **Step 6: Commit**

```bash
git add frontend/apps/student/src/pages/dashboard/ClassRoutinePage.tsx
git commit -m "Make ClassRoutinePage follow the locale toggle for bilingual names"
```

---

### Task 8: Frontend — `ResultsPage.tsx`

**Files:**
- Modify: `frontend/apps/student/src/pages/dashboard/ResultsPage.tsx:1-18,148-153,159-168` (header block + per-subject table rows)

Depends on Task 6 (`subject_name_en`/`grade_name_en`) for the per-subject
table, and on the existing `header.*_bn_name` fields (already shipped) for
the letterhead block.

- [ ] **Step 1: Add the import and `locale` to the destructure**

Change:

```tsx
import { useAuth } from '@ttla/auth'
import { useActiveStudentProfile } from '../../lib/useActiveStudentProfile'
import { useLocale } from '../../lib/locale'
```

to:

```tsx
import { pickLocalized } from '@ttla/i18n'
import { useAuth } from '@ttla/auth'
import { useActiveStudentProfile } from '../../lib/useActiveStudentProfile'
import { useLocale } from '../../lib/locale'
```

Change:

```tsx
  const { t } = useLocale()
```

to:

```tsx
  const { t, locale } = useLocale()
```

- [ ] **Step 2: Replace the header block's hardcoded preference**

Change the IIFE block that computes header fields from:

```tsx
                const header = marksheet.header
                const schoolName = header.school_bn_name ?? header.school_name ?? ''
                const className = header.class_bn_name ?? header.class_name ?? ''
                const sectionName = header.section_bn_name ?? header.section_name ?? ''
                const shiftName = header.shift_bn_name ?? header.shift_name ?? ''
                const versionName = header.version_bn_name ?? header.version_name ?? ''
                const studentName = header.student_bn_name ?? header.student_name ?? ''
                const rollNumber = header.roll_number ?? ''
```

to:

```tsx
                const header = marksheet.header
                const schoolName = pickLocalized(locale, header.school_name, header.school_bn_name)
                const className = pickLocalized(locale, header.class_name, header.class_bn_name)
                const sectionName = pickLocalized(locale, header.section_name, header.section_bn_name)
                const shiftName = pickLocalized(locale, header.shift_name, header.shift_bn_name)
                const versionName = pickLocalized(locale, header.version_name, header.version_bn_name)
                const studentName = pickLocalized(locale, header.student_name, header.student_bn_name)
                const rollNumber = header.roll_number ?? ''
```

- [ ] **Step 3: Replace the per-subject table's subject/grade name reads**

Find the subject table row rendering (`marksheet.subjects.map((subject) => ...)`,
the `<td>` cells for subject name and grade). Change:

```tsx
                        <td className="px-4 py-3 whitespace-nowrap font-medium text-gray-900">{subject.subject_name}</td>
```

to:

```tsx
                        <td className="px-4 py-3 whitespace-nowrap font-medium text-gray-900">
                          {locale === 'en' ? subject.subject_name_en : subject.subject_name}
                        </td>
```

and:

```tsx
                        <td className="px-4 py-3 whitespace-nowrap text-gray-600">{subject.grade_name ?? '—'}</td>
```

to:

```tsx
                        <td className="px-4 py-3 whitespace-nowrap text-gray-600">
                          {(locale === 'en' ? subject.grade_name_en : subject.grade_name) ?? '—'}
                        </td>
```

(Note: `subject_name_en`/`grade_name_en` are each already fully resolved
for one specific language, not a raw name/bn_name pair — `pickLocalized`
doesn't apply here, a direct locale check does, per the design spec §4.)

- [ ] **Step 4: Typecheck**

Run (from `frontend/apps/student`): `npx tsc -b`
Expected: no errors (will fail until Task 6's TS type change has landed —
run Task 6 first if executing out of order).

- [ ] **Step 5: Commit**

```bash
git add frontend/apps/student/src/pages/dashboard/ResultsPage.tsx
git commit -m "Make ResultsPage's header and subject/grade names follow the locale toggle"
```

---

### Task 9: Frontend — `BooksPage.tsx` (public + dashboard variants)

**Files:**
- Modify: `frontend/apps/student/src/pages/BooksPage.tsx:1-10,40,141,164,178,196,247,250,253`
- Modify: `frontend/apps/student/src/pages/dashboard/BooksPage.tsx:1-10,42,143,177,194,214,248,251,254`

Two separate, deliberately-not-shared files (public site vs. dashboard
styling) — apply the identical fix to both independently.

- [ ] **Step 1: For each file, add the import and `locale` to the destructure**

Add `import { pickLocalized } from '@ttla/i18n'` near the top (alongside
the existing `@ttla/api-client`/`@ttla/auth` imports), and change
`const { t } = useLocale()` to `const { t, locale } = useLocale()`.

- [ ] **Step 2: Replace every display occurrence in `pages/BooksPage.tsx`**

Leave line 141 unchanged:

```tsx
    if (needle && !book.name.toLowerCase().includes(needle) && !(book.bn_name ?? '').toLowerCase().includes(needle)) {
```

This is a *search-matching* predicate against both fields, not a display
choice — it must keep matching on both regardless of locale so search still
finds a book by either its English or Bangla title.

Change line 164:

```tsx
            {t['student.books.yourClass'].replace('{class}', ownClass ? (ownClass.bn_name ?? ownClass.name) : '')}
```

to:

```tsx
            {t['student.books.yourClass'].replace('{class}', ownClass ? pickLocalized(locale, ownClass.name, ownClass.bn_name) : '')}
```

Change line 178:

```tsx
                {schoolClass.bn_name ?? schoolClass.name}
```

to:

```tsx
                {pickLocalized(locale, schoolClass.name, schoolClass.bn_name)}
```

Change line 196:

```tsx
              {subject.bn_name ?? subject.name}
```

to:

```tsx
              {pickLocalized(locale, subject.name, subject.bn_name)}
```

Change line 247:

```tsx
                        <span className="font-medium text-primary-900">{book.bn_name ?? book.name}</span>
```

to:

```tsx
                        <span className="font-medium text-primary-900">{pickLocalized(locale, book.name, book.bn_name)}</span>
```

Change line 250:

```tsx
                        {schoolClass ? (schoolClass.bn_name ?? schoolClass.name) : ''}
```

to:

```tsx
                        {schoolClass ? pickLocalized(locale, schoolClass.name, schoolClass.bn_name) : ''}
```

Change line 253:

```tsx
                        {book.class_version ? (book.class_version.bn_name ?? book.class_version.name) : ''}
```

to:

```tsx
                        {book.class_version ? pickLocalized(locale, book.class_version.name, book.class_version.bn_name) : ''}
```

- [ ] **Step 3: Apply the identical set of replacements to `pages/dashboard/BooksPage.tsx`**

Same five display-site changes (the search-predicate line at 143 stays
untouched here too, same reasoning as Step 2), at this file's own line
numbers:
- Line 177 (same as `pages/BooksPage.tsx`'s line 164 — the `yourClass` label).
- Line 194 — this one is a `SearchableSelect` option's `label:` field inside
  an object literal (`{ value: ..., label: schoolClass.bn_name ?? schoolClass.name }`)
  rather than JSX text, but the same substitution applies: `label: pickLocalized(locale, schoolClass.name, schoolClass.bn_name)`.
- Line 214 — same pattern, for the subjects `label:` (`...subjects.map((subject) => ({ value: String(subject.id), label: subject.bn_name ?? subject.name }))` → `label: pickLocalized(locale, subject.name, subject.bn_name)`).
- Lines 248, 251, 254 — same as `pages/BooksPage.tsx`'s 247, 250, 253.

- [ ] **Step 4: Typecheck**

Run (from `frontend/apps/student`): `npx tsc -b`
Expected: no errors.

- [ ] **Step 5: Commit**

```bash
git add frontend/apps/student/src/pages/BooksPage.tsx frontend/apps/student/src/pages/dashboard/BooksPage.tsx
git commit -m "Make BooksPage (public + dashboard) follow the locale toggle"
```

---

### Task 10: Frontend — `BookDetailPage.tsx`

**Files:**
- Modify: `frontend/apps/student/src/pages/BookDetailPage.tsx:1-10,135,138,143,193`

- [ ] **Step 1: Add the import and `locale` to the destructure**

Add `import { pickLocalized } from '@ttla/i18n'`; change
`const { t } = useLocale()` (line 7) to `const { t, locale } = useLocale()`.

- [ ] **Step 2: Replace the four reads**

Change:

```tsx
            <h1 className="text-2xl font-bold text-primary-800">{book.bn_name ?? book.name}</h1>
```

to:

```tsx
            <h1 className="text-2xl font-bold text-primary-800">{pickLocalized(locale, book.name, book.bn_name)}</h1>
```

Change:

```tsx
                {book.subject.bn_name ?? book.subject.name}
```

to:

```tsx
                {pickLocalized(locale, book.subject.name, book.subject.bn_name)}
```

Change:

```tsx
                {book.class_version.bn_name ?? book.class_version.name}
```

to:

```tsx
                {pickLocalized(locale, book.class_version.name, book.class_version.bn_name)}
```

Change:

```tsx
              {chapter.bn_chapter_number ?? chapter.chapter_number ?? ''} {chapter.bn_name ?? chapter.name}
```

to:

```tsx
              {chapter.bn_chapter_number ?? chapter.chapter_number ?? ''} {pickLocalized(locale, chapter.name, chapter.bn_name)}
```

(The chapter *number* prefix stays as its own existing `??` fallback —
only the chapter name text switches to `pickLocalized`.)

- [ ] **Step 3: Typecheck**

Run (from `frontend/apps/student`): `npx tsc -b`
Expected: no errors.

- [ ] **Step 4: Commit**

```bash
git add frontend/apps/student/src/pages/BookDetailPage.tsx
git commit -m "Make BookDetailPage follow the locale toggle"
```

---

### Task 11: Frontend — Video lecture pages (`VideoPlaylistPage.tsx`, `VideoLecturePage.tsx` ×2)

**Files:**
- Modify: `frontend/apps/student/src/pages/VideoPlaylistPage.tsx:1-10,41,182,183,188`
- Modify: `frontend/apps/student/src/pages/VideoLecturePage.tsx:1-10,69,140,142,173,184`
- Modify: `frontend/apps/student/src/pages/dashboard/VideoLecturePage.tsx:1-10,70,147,149,180,194`

Three separate files, same mechanical fix in each.

- [ ] **Step 1: `VideoPlaylistPage.tsx`**

Add the `pickLocalized` import; change `const { t } = useLocale()` (line 46)
to `const { t, locale } = useLocale()`.

Change:

```tsx
  const name = entry.chapter.bn_name ?? entry.chapter.name
```

to:

```tsx
  const name = pickLocalized(locale, entry.chapter.name, entry.chapter.bn_name)
```

(This is inside a helper function — if it is a free function rather than
a hook body, add a `locale: Locale` parameter to that function and pass
`locale` from the call site instead of reading `useLocale()` directly.
Run `grep -n -B5 "const name = entry.chapter" frontend/apps/student/src/pages/VideoPlaylistPage.tsx`
first to see whether this line sits inside the page component or a
standalone function, and wire `locale` through accordingly.)

Change:

```tsx
            const className = selectedClass ? (selectedClass.bn_name ?? selectedClass.name) : ''
            const subjectName = selectedSubject ? (selectedSubject.bn_name ?? selectedSubject.name) : ''
```

to:

```tsx
            const className = selectedClass ? pickLocalized(locale, selectedClass.name, selectedClass.bn_name) : ''
            const subjectName = selectedSubject ? pickLocalized(locale, selectedSubject.name, selectedSubject.bn_name) : ''
```

Change:

```tsx
            const versionName = selectedVersion ? (selectedVersion.bn_name ?? selectedVersion.name) : ''
```

to:

```tsx
            const versionName = selectedVersion ? pickLocalized(locale, selectedVersion.name, selectedVersion.bn_name) : ''
```

- [ ] **Step 2: `VideoLecturePage.tsx`**

Add the import; change `const { t } = useLocale()` (line 85) to
`const { t, locale } = useLocale()`.

Change:

```tsx
      <p className="font-semibold text-primary-800">{entry.subject.bn_name ?? entry.subject.name}</p>
```

to:

```tsx
      <p className="font-semibold text-primary-800">{pickLocalized(locale, entry.subject.name, entry.subject.bn_name)}</p>
```

(If this is inside a component that does not itself call `useLocale()`,
add a `locale: Locale` prop the same way as Step 1's note.)

Change:

```tsx
            const versionName = version ? (version.bn_name ?? version.name) : null
```

to:

```tsx
            const versionName = version ? pickLocalized(locale, version.name, version.bn_name) : null
```

Change:

```tsx
            return { classId: pair.classId, className: schoolClass.bn_name ?? schoolClass.name, versionName, subject }
```

to:

```tsx
            return { classId: pair.classId, className: pickLocalized(locale, schoolClass.name, schoolClass.bn_name), versionName, subject }
```

Change:

```tsx
            {t['student.videoLecture.yourClass'].replace('{class}', ownClass ? (ownClass.bn_name ?? ownClass.name) : '')}
```

to:

```tsx
            {t['student.videoLecture.yourClass'].replace('{class}', ownClass ? pickLocalized(locale, ownClass.name, ownClass.bn_name) : '')}
```

Change:

```tsx
                {schoolClass.bn_name ?? schoolClass.name}
```

to:

```tsx
                {pickLocalized(locale, schoolClass.name, schoolClass.bn_name)}
```

- [ ] **Step 3: `pages/dashboard/VideoLecturePage.tsx`**

Apply the identical five substitutions from Step 2, at this file's own
line numbers (70, 147, 149, 180, 194), and add the same import +
`const { t, locale } = useLocale()` destructure change (line 92).

- [ ] **Step 4: Typecheck**

Run (from `frontend/apps/student`): `npx tsc -b`
Expected: no errors.

- [ ] **Step 5: Commit**

```bash
git add frontend/apps/student/src/pages/VideoPlaylistPage.tsx frontend/apps/student/src/pages/VideoLecturePage.tsx frontend/apps/student/src/pages/dashboard/VideoLecturePage.tsx
git commit -m "Make video lecture pages follow the locale toggle"
```

---

### Task 12: Frontend — Exam pages (`ExamsPage.tsx` ×2, `ExamRunnerPage.tsx`)

**Files:**
- Modify: `frontend/apps/student/src/pages/ExamsPage.tsx:1-10,112,113,354,365,380,457`
- Modify: `frontend/apps/student/src/pages/dashboard/ExamsPage.tsx:1-10,114,115,370,384,401,479`
- Modify: `frontend/apps/student/src/pages/ExamRunnerPage.tsx:1-10,182`

- [ ] **Step 1: `pages/ExamsPage.tsx`**

Add the `pickLocalized` import; change `const { t } = useLocale()` (line 125)
to `const { t, locale } = useLocale()`.

Change (the `chapterLabel` function, lines 112-113):

```tsx
function chapterLabel(entry: ChapterWithBook): string {
  const chapterName = entry.chapter.bn_name ?? entry.chapter.name
  const bookName = entry.book.bn_name ?? entry.book.name

  return `${chapterName} — ${bookName}`
}
```

to (add a `locale` parameter, since this is a free function, not a hook
body — update its one call site accordingly):

```tsx
function chapterLabel(entry: ChapterWithBook, locale: Locale): string {
  const chapterName = pickLocalized(locale, entry.chapter.name, entry.chapter.bn_name)
  const bookName = pickLocalized(locale, entry.book.name, entry.book.bn_name)

  return `${chapterName} — ${bookName}`
}
```

Run `grep -n "chapterLabel(" frontend/apps/student/src/pages/ExamsPage.tsx`
to find the call site (`{chapterLabel(entry)}` in the chapters list) and
change it to `{chapterLabel(entry, locale)}`. Add
`import type { Locale } from '@ttla/i18n'` alongside the `pickLocalized`
value import if not already present.

Change line 354:

```tsx
            {t['student.practiceExam.yourClass'].replace('{class}', ownClass ? (ownClass.bn_name ?? ownClass.name) : '')}
```

to:

```tsx
            {t['student.practiceExam.yourClass'].replace('{class}', ownClass ? pickLocalized(locale, ownClass.name, ownClass.bn_name) : '')}
```

Change line 365:

```tsx
                {schoolClass.bn_name ?? schoolClass.name}
```

to:

```tsx
                {pickLocalized(locale, schoolClass.name, schoolClass.bn_name)}
```

Change line 380:

```tsx
              {subject.bn_name ?? subject.name}
```

to:

```tsx
              {pickLocalized(locale, subject.name, subject.bn_name)}
```

Change line 457:

```tsx
                  const chapterName = attempt.exam ? (attempt.exam.bn_name ?? attempt.exam.name) : ''
```

to:

```tsx
                  const chapterName = attempt.exam ? pickLocalized(locale, attempt.exam.name, attempt.exam.bn_name) : ''
```

- [ ] **Step 2: `pages/dashboard/ExamsPage.tsx`**

Apply the identical substitutions from Step 1 at this file's own line
numbers (114-115 for `chapterLabel`, 370, 384, 401, 479), with the same
`locale` parameter/call-site wiring for `chapterLabel`, and the same
`const { t, locale } = useLocale()` change (line 128).

- [ ] **Step 3: `ExamRunnerPage.tsx`**

Add the import; change `const { t } = useLocale()` (line 280) to
`const { t, locale } = useLocale()`.

Change:

```tsx
  return exam.bn_name ?? exam.name
```

to:

```tsx
  return pickLocalized(locale, exam.name, exam.bn_name)
```

(If this line sits inside a free function rather than the component body —
run `grep -n -B8 "return exam.bn_name" frontend/apps/student/src/pages/ExamRunnerPage.tsx`
to check — wire `locale` through as a parameter the same way as Task 11/12's
other free-function cases.)

- [ ] **Step 4: Typecheck**

Run (from `frontend/apps/student`): `npx tsc -b`
Expected: no errors.

- [ ] **Step 5: Commit**

```bash
git add frontend/apps/student/src/pages/ExamsPage.tsx frontend/apps/student/src/pages/dashboard/ExamsPage.tsx frontend/apps/student/src/pages/ExamRunnerPage.tsx
git commit -m "Make exam pages follow the locale toggle"
```

---

### Task 13: Frontend — `ClassMaterialsPage.tsx`

**Files:**
- Modify: `frontend/apps/student/src/pages/dashboard/ClassMaterialsPage.tsx:1-10,26,54,155,197`

- [ ] **Step 1: Add the import and `locale` to the destructure**

Add `import { pickLocalized } from '@ttla/i18n'`; change
`const { t } = useLocale()` (line 54) to `const { t, locale } = useLocale()`.

- [ ] **Step 2: Replace the three reads**

Change (line 26, likely a free function similar to `chapterLabel` above —
check with `grep -n -B5 "chapter.bn_name ?? chapter.name" frontend/apps/student/src/pages/dashboard/ClassMaterialsPage.tsx`
and wire `locale` through as a parameter if it is one):

```tsx
  return `${number} ${chapter.bn_name ?? chapter.name}`.trim()
```

to:

```tsx
  return `${number} ${pickLocalized(locale, chapter.name, chapter.bn_name)}`.trim()
```

Change (line 155):

```tsx
                ...subjects.map((subject) => ({ value: String(subject.id), label: subject.bn_name ?? subject.name })),
```

to:

```tsx
                ...subjects.map((subject) => ({ value: String(subject.id), label: pickLocalized(locale, subject.name, subject.bn_name) })),
```

Change (line 197):

```tsx
                      {subject ? (subject.bn_name ?? subject.name) : ''}
```

to:

```tsx
                      {subject ? pickLocalized(locale, subject.name, subject.bn_name) : ''}
```

- [ ] **Step 3: Typecheck**

Run (from `frontend/apps/student`): `npx tsc -b`
Expected: no errors.

- [ ] **Step 4: Commit**

```bash
git add frontend/apps/student/src/pages/dashboard/ClassMaterialsPage.tsx
git commit -m "Make ClassMaterialsPage follow the locale toggle"
```

---

### Task 14: Frontend — `HolidayCalendarPage.tsx` + `DashboardHomePage.tsx`

**Files:**
- Modify: `frontend/apps/student/src/pages/dashboard/HolidayCalendarPage.tsx:1-10,38,120`
- Modify: `frontend/apps/student/src/pages/dashboard/DashboardHomePage.tsx:1-15,54-111,113-150,179-180,280`

Depends on Task 5 (`holiday_bn_name` on `MyAttendanceDay`) for the
attendance-trend strip's holiday label; the upcoming-holidays card already
has `bn_name` available today (no backend dependency for that one).

- [ ] **Step 1: `HolidayCalendarPage.tsx`**

Add the import; change `const { t } = useLocale()` (line 38) to
`const { t, locale } = useLocale()`.

Change:

```tsx
                      <span className="font-medium text-primary-900">{holiday.bn_name ?? holiday.name}</span>
```

to:

```tsx
                      <span className="font-medium text-primary-900">{pickLocalized(locale, holiday.name, holiday.bn_name)}</span>
```

- [ ] **Step 2: `DashboardHomePage.tsx` — imports and prop types**

Change:

```tsx
import { useEffect, useState, type ReactNode } from 'react'
import { Link } from 'react-router-dom'
import {
  getDashboardSummary,
  getMyAttendance,
  listMyChapterMaterials,
  type AttendanceStatus,
  type ChapterMaterial,
  type DashboardSummary,
  type MyAttendanceDay,
} from '@ttla/api-client'
import { useAuth } from '@ttla/auth'
```

to:

```tsx
import { useEffect, useState, type ReactNode } from 'react'
import { Link } from 'react-router-dom'
import {
  getDashboardSummary,
  getMyAttendance,
  listMyChapterMaterials,
  type AttendanceStatus,
  type ChapterMaterial,
  type DashboardSummary,
  type MyAttendanceDay,
} from '@ttla/api-client'
import { pickLocalized, type Locale } from '@ttla/i18n'
import { useAuth } from '@ttla/auth'
```

- [ ] **Step 3: `AttendanceTrendStrip` — add a `locale` prop**

Change:

```tsx
function AttendanceTrendStrip({
  days,
  statusLabel,
  noDataLabel,
}: {
  days: MyAttendanceDay[]
  statusLabel: Record<AttendanceStatus, string>
  noDataLabel: string
}) {
```

to:

```tsx
function AttendanceTrendStrip({
  days,
  statusLabel,
  noDataLabel,
  locale,
}: {
  days: MyAttendanceDay[]
  statusLabel: Record<AttendanceStatus, string>
  noDataLabel: string
  locale: Locale
}) {
```

Change:

```tsx
              <span className="text-xs text-primary-400">{day.holiday_name ?? '—'}</span>
```

to:

```tsx
              <span className="text-xs text-primary-400">{pickLocalized(locale, day.holiday_name, day.holiday_bn_name) || '—'}</span>
```

- [ ] **Step 4: `UpcomingHolidaysCard` — add a `locale` prop**

Change:

```tsx
function UpcomingHolidaysCard({
  holidays,
  title,
  noHolidaysLabel,
}: {
  holidays: DashboardSummary['upcoming_holidays']
  title: string
  noHolidaysLabel: string
}) {
```

to:

```tsx
function UpcomingHolidaysCard({
  holidays,
  title,
  noHolidaysLabel,
  locale,
}: {
  holidays: DashboardSummary['upcoming_holidays']
  title: string
  noHolidaysLabel: string
  locale: Locale
}) {
```

Change:

```tsx
                <span className="block text-sm font-medium text-primary-900">{holiday.name}</span>
```

to:

```tsx
                <span className="block text-sm font-medium text-primary-900">{pickLocalized(locale, holiday.name, holiday.bn_name)}</span>
```

- [ ] **Step 5: Pass `locale` at both call sites**

Change the main component's destructure (line 180):

```tsx
  const { t } = useLocale()
```

to:

```tsx
  const { t, locale } = useLocale()
```

Change the two render call sites:

```tsx
            <AttendanceTrendStrip days={attendanceDays} statusLabel={statusLabel} noDataLabel={t['student.dashboard.noAttendanceData']} />
```

to:

```tsx
            <AttendanceTrendStrip days={attendanceDays} statusLabel={statusLabel} noDataLabel={t['student.dashboard.noAttendanceData']} locale={locale} />
```

and:

```tsx
            holidays={summary?.upcoming_holidays ?? null}
            title={t['student.dashboard.upcomingHolidays']}
            noHolidaysLabel={t['student.dashboard.noUpcomingHolidays']}
```

to:

```tsx
            holidays={summary?.upcoming_holidays ?? null}
            title={t['student.dashboard.upcomingHolidays']}
            noHolidaysLabel={t['student.dashboard.noUpcomingHolidays']}
            locale={locale}
```

- [ ] **Step 6: Typecheck**

Run (from `frontend/apps/student`): `npx tsc -b`
Expected: no errors (depends on Task 5's `holiday_bn_name` TS field —
run Task 5 first if executing out of order).

- [ ] **Step 7: Commit**

```bash
git add frontend/apps/student/src/pages/dashboard/HolidayCalendarPage.tsx frontend/apps/student/src/pages/dashboard/DashboardHomePage.tsx
git commit -m "Make HolidayCalendarPage and DashboardHomePage's holiday names follow the locale toggle"
```

---

### Task 15: Frontend — `ClassExamsPage.tsx` + `AttendancePage.tsx`

**Files:**
- Modify: `frontend/apps/student/src/pages/dashboard/ClassExamsPage.tsx:1-10,51,86-102`
- Modify: `frontend/apps/student/src/pages/dashboard/AttendancePage.tsx:1-10,52,103-198`

Depends on Task 3 (`subject_bn_name`/`exam_bn_name` on the dashboard rollup)
and Task 5 (`holiday_bn_name`) respectively.

- [ ] **Step 1: `ClassExamsPage.tsx` — imports and destructure**

Add `import { pickLocalized } from '@ttla/i18n'`; change
`const { t } = useLocale()` (line 51) to `const { t, locale } = useLocale()`.

- [ ] **Step 2: Replace the untaken/taken exam row construction**

Current code (inside the `.then((dashboard) => ...)` callback):

```tsx
        for (const subject of dashboard.subjects) {
          for (const exam of subject.exams) {
            if (exam.attempts_used === 0) {
              untaken.push({ examId: exam.exam_id, examName: exam.exam_name, subjectName: subject.subject_name })
            } else {
              taken.push({
                examId: exam.exam_id,
                examName: exam.exam_name,
                subjectName: subject.subject_name,
                bestScore: exam.best_score,
                totalPossibleMarks: exam.total_possible_marks,
                passed: exam.passed,
              })
            }
          }
        }
```

to:

```tsx
        for (const subject of dashboard.subjects) {
          const subjectName = pickLocalized(locale, subject.subject_name, subject.subject_bn_name)

          for (const exam of subject.exams) {
            const examName = pickLocalized(locale, exam.exam_name, exam.exam_bn_name)

            if (exam.attempts_used === 0) {
              untaken.push({ examId: exam.exam_id, examName, subjectName })
            } else {
              taken.push({
                examId: exam.exam_id,
                examName,
                subjectName,
                bestScore: exam.best_score,
                totalPossibleMarks: exam.total_possible_marks,
                passed: exam.passed,
              })
            }
          }
        }
```

Note this effect currently only re-runs on `[token, studentProfileId]`
(confirm with `grep -n "}, \[token, studentProfileId" frontend/apps/student/src/pages/dashboard/ClassExamsPage.tsx`)
— add `locale` to that dependency array too, so switching locale while the
page is open re-resolves the already-fetched names instead of requiring a
reload.

- [ ] **Step 3: `AttendancePage.tsx` — imports and destructure**

Add `import { pickLocalized } from '@ttla/i18n'`; change
`const { t } = useLocale()` (line 52) to `const { t, locale } = useLocale()`.

- [ ] **Step 4: Replace the holiday-name reads**

Run `grep -n -B3 -A3 "holiday_name" frontend/apps/student/src/pages/dashboard/AttendancePage.tsx`
to see the exact surrounding code for each of the 7 occurrences (building
the `cells` array, the `holidaysByName` map keyed by name, and the 3 render
sites: `title`, the inline holiday label, and the conditional holiday
badge). Apply this rule throughout: every place that currently reads
`day.holiday_name` (or an item carrying it) for **display** becomes
`pickLocalized(locale, day.holiday_name, day.holiday_bn_name)`; the
`holidaysByName` Map's **key** (used only to group/count holiday dates by
identity, not to render) stays keyed on the raw `holiday_name` string
unchanged — changing the map key to a locale-dependent value would be
unrelated scope (grouping identity must stay stable regardless of locale).

- [ ] **Step 5: Typecheck**

Run (from `frontend/apps/student`): `npx tsc -b`
Expected: no errors (depends on Tasks 3 and 5's TS field additions).

- [ ] **Step 6: Commit**

```bash
git add frontend/apps/student/src/pages/dashboard/ClassExamsPage.tsx frontend/apps/student/src/pages/dashboard/AttendancePage.tsx
git commit -m "Make ClassExamsPage and AttendancePage follow the locale toggle"
```

---

### Task 16: Final verification pass

**Files:** none (verification only).

- [ ] **Step 1: Full backend suite**

Run (from `backend/`): `php artisan test --compact`
Expected: all tests PASS, including every test added in Tasks 3-6.

- [ ] **Step 2: Full frontend typecheck**

Run (from `frontend/apps/student`): `npx tsc -b`
Expected: no errors.

- [ ] **Step 3: Full frontend unit tests**

Run (from `frontend/`): `npx vitest run`
Expected: all PASS, including Task 1's new `pickLocalized` tests.

- [ ] **Step 4: Grep for any remaining hardcoded `bn_name ??` reads in the student app**

Run: `grep -rn "bn_name ??" frontend/apps/student/src/`
Expected: zero matches outside of `MyProfilePage.tsx` (out of scope — own
bn_name data entry) and `BooksPage.tsx`'s two search-matching predicates
(Task 9 Step 2 — deliberately left unchanged). Any other match means a
file from the spec's audit was missed; fix it following the same
`pickLocalized` pattern before proceeding.

- [ ] **Step 5: Manual end-to-end check via API** (no browser automation
  available in this environment)

Start the backend (`php artisan serve`) and re-seed if needed. Log in as
the demo guardian/student, fetch each changed endpoint directly with
`curl`, and confirm the new `*_bn_name`/`*_name_en` fields are populated
for at least one seeded record with a non-null Bangla name:
- `GET /api/v1/student-profiles/{id}/dashboard` → `subject_bn_name`
- `GET /api/v1/guardians/me/children` → `data.0.user.bn_name`
- `GET /api/v1/attendances/mine?...` → a `holiday_bn_name` on a seeded
  holiday date
- `GET /api/v1/academic-exam-marks/mine?...` → `subject_name_en`,
  `grade_name_en`

- [ ] **Step 6: Final commit note**

No code change — this task is verification-only. If every check above
passes, the plan is complete.
