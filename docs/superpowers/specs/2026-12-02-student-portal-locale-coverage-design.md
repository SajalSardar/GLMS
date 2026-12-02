# Student Portal EN/BN Locale Coverage — Design

## Problem Statement

The student portal has a working EN/BN toggle (`useLocale()` / `LocaleProvider`,
`frontend/apps/student/src/lib/locale.tsx`), but it only ever affects static UI
chrome — menu labels, button text, page titles (the `t[...]` dictionary from
`@ttla/i18n`'s `getCommonStrings()`). Every piece of bilingual *database*
content (subject names, class/section/shift/version names, book/chapter
titles, student names, grade names, holiday names, exam names, etc.) ignores
the toggle entirely.

An audit of `frontend/apps/student/src/**` and the backend endpoints it calls
found three different existing behaviors, not one:

1. **Most pages** (class routine, books, chapters, exams metadata, holidays
   calendar, video lecture) — the frontend already receives both `name` and
   `bn_name` from the backend, but hardcodes `field.bn_name ?? field.name`:
   Bangla is always shown when present, the toggle is never consulted.
2. **Some student-only backend responses** (`StudentDashboardBuilder`'s
   `chapter_name`/`exam_name`/`subject_name`, `AttendanceController::mine()`'s
   `holiday_name`) — the backend only ever sends the plain English name.
   There is no Bangla value on the wire to switch to at all.
3. **The Results-page marksheet header** (added in a prior session) — already
   sends both `*_name` and `*_bn_name` per field, ready for the frontend to
   pick. This is the target shape for everything else.

Additionally:
- The default locale is `'bn'` (a deliberate choice made when the toggle was
  first introduced, to match the app's prior all-Bangla-hardcoded behavior —
  see the comment in `locale.tsx`). The user now wants the default to be
  `'en'`.
- The language switcher button shows "বাং" / "EN". The user wants "BN" / "EN".

## Goals

- Student portal defaults to English on first load (no stored preference).
- Switching to BN shows Bangla for **both** UI chrome and bilingual database
  content, everywhere in the student portal; switching back to EN reverts
  both.
- The switcher button reads "BN" / "EN" (both the dashboard header
  `StudentAppShell` and the public header `SiteShell`).
- A single shared helper resolves "which name to show" consistently,
  replacing every hardcoded `bn_name ?? name` read in `frontend/apps/student`.
- Backend responses the student portal consumes **exclusively** gain a
  `*_bn_name` sibling wherever only the English name exists today.
- The one shared backend computation also used by teacher/management staff
  screens (`MarksheetBuilder`'s `subject_name`/`grade_name` inside
  `academic-exam-marks/marksheet` and `/mine`) is **not changed in place** —
  staff screens must keep seeing exactly what they see today. New sibling
  fields are added instead, for the student portal's exclusive use.

## Non-Goals

- Teacher portal and Management portal are untouched. Their own screens keep
  reading whatever fields they already read, unchanged in meaning.
- `MyProfilePage.tsx`'s own-profile bn_name field is **data entry**, not a
  display toggle — out of scope.
- No change to how `t[...]` common strings work — that mechanism already
  correctly follows `locale`. This is only about database content.
- No new persistence, no new migrations, no new routes.

## Design

### 1. Shared resolver helper

Add to `frontend/packages/i18n/src/index.ts` (next to `getCommonStrings`/
`Locale`):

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

Symmetric fallback: if the preferred language's value is missing, fall back
to the other rather than showing nothing (e.g. `school_bn_name` is `null` for
several seeded schools today — BN mode must still show the English name
rather than a blank).

### 2. Default locale + switcher label

`frontend/apps/student/src/lib/locale.tsx`:
- `getStoredLocale()`'s fallback becomes `'en'` instead of `'bn'`.
- Update/remove the now-stale comment explaining the old `'bn'` default.

`frontend/apps/student/src/components/StudentAppShell.tsx` and
`frontend/apps/student/src/components/SiteShell.tsx` (both define their own
near-identical `LanguageSwitcher`): change the Bangla button's label from
`বাং` to `BN`.

### 3. Backend — student-only endpoints gain `*_bn_name` siblings

These feed **only** the student portal (confirmed during the audit — no
teacher/management consumer), so the existing field keeps its exact current
meaning (plain English name) and a new sibling is added alongside it. No
consumer anywhere reads a changed shape.

- `app/Support/StudentDashboardBuilder.php` — `chapter_name`, `exam_name`,
  `subject_name` (lines ~98, 132, 145 per the audit) each gain a
  `*_bn_name` sibling, sourced the same way the existing `*_name` is (the
  underlying model's `bn_name` column).
- `app/Http/Controllers/Api/V1/AttendanceController.php::mine()` —
  `holiday_name` gains `holiday_bn_name`.

Update the corresponding `api-client` TS types (`StudentDashboard*`,
`MyAttendance*` or equivalent) to add the new optional fields.

### 4. Backend — the one shared computation gets new sibling fields, old ones untouched

`app/Support/MarksheetBuilder.php::subjectResults()` currently computes:
- `subject_name` = `$mark->subject?->bn_name ?? $mark->subject?->name ?? ''`
- `grade_name` = `$grade?->bn_grade_name ?? $grade?->grade_name`

Both endpoints that expose this (`academic-exam-marks/marksheet`,
`academic-exam-marks/mine`) are shared with teacher/management marksheet
lookups. **Leave these two fields exactly as they are.** Add two new fields
to the same subject row:
- `subject_name_en` = `$mark->subject?->name ?? ''`
- `grade_name_en` = `$grade?->grade_name`

Update `AcademicExamMarksheetSubject` (api-client) to add
`subject_name_en: string` and `grade_name_en: string | null`.

`ResultsPage.tsx` then resolves per-subject names as:
`locale === 'en' ? subject.subject_name_en : subject.subject_name` (same
idea for grade), rather than using `pickLocalized` here — these two fields
are each already fully resolved for one language, not a raw name/bn_name
pair, so the helper doesn't apply to this one case.

### 5. Frontend — mechanical replacement of hardcoded bn-first reads

Every file below currently reads a type that **already exposes both**
`name`/`bn_name` (plain Eloquent/Resource serialization) — no backend change
needed, just swap the hardcoded `x.bn_name ?? x.name` for
`pickLocalized(locale, x.name, x.bn_name)`, pulling `locale` from
`useLocale()` (already imported in every one of these files for `t`):

- `pages/VideoPlaylistPage.tsx`
- `pages/VideoLecturePage.tsx` and `pages/dashboard/VideoLecturePage.tsx`
  (separate duplicate files — fix both independently)
- `pages/BooksPage.tsx` and `pages/dashboard/BooksPage.tsx`
- `pages/BookDetailPage.tsx`
- `pages/ExamsPage.tsx` and `pages/dashboard/ExamsPage.tsx`
- `pages/ExamRunnerPage.tsx`
- `pages/dashboard/ClassMaterialsPage.tsx`
- `pages/dashboard/ClassRoutinePage.tsx`
- `pages/dashboard/HolidayCalendarPage.tsx`
- `pages/dashboard/ResultsPage.tsx` (the header block fields — same helper;
  the per-subject `subject_name_en`/`grade_name_en` fields from §4 are a
  separate, simpler resolution as noted above)
- `pages/SelectChildPage.tsx` — currently `child.user?.name` only even
  though `StudentUser` already exposes `bn_name`; switch to
  `pickLocalized(locale, child.user?.name, child.user?.bn_name)`

Once §3 lands, these also switch from a plain field read to
`pickLocalized`:
- `pages/dashboard/DashboardHomePage.tsx` (holiday name, chapter/exam names
  wherever rendered)
- `pages/dashboard/ClassExamsPage.tsx` (subject/exam names from the dashboard
  payload)
- `pages/dashboard/AttendancePage.tsx` (holiday name)

### 6. Out of scope confirmation

`pages/dashboard/MyProfilePage.tsx` is untouched (editing own `bn_name`, not
a display read).

## Testing

- Backend: existing feature tests for `StudentDashboardBuilder`-backed
  endpoints, `AttendanceController::mine()`, and the marksheet endpoints must
  keep passing unchanged (the shared marksheet fields are additive only).
  Add/extend assertions that the new `*_bn_name`/`*_name_en` fields are
  present and correctly sourced.
- Frontend: `tsc -b` across the student app; manual verification (no browser
  automation available in this environment) that default locale is `en`,
  and that toggling to `bn` changes both UI chrome and at least one piece of
  database content per page touched, via direct API response inspection
  (`curl`) cross-checked against each page's render logic.
- Pint on touched PHP files.

## Rollout

Single cohesive change, executed as one plan (not split into sub-projects) —
touches many files but each file's edit is small and independent; no shared
state between them beyond the one new `pickLocalized` helper and the locale
default.
