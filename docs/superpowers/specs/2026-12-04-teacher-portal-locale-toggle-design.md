# Teacher Portal EN/BN Locale Toggle — Design

## Problem Statement

The Teacher Portal has no language toggle at all. Every page hardcodes
`const t = getCommonStrings('en')` at module scope, and several pages
additionally hardcode `field.bn_name ?? field.name` for bilingual database
content (class/section/shift/version names, subjects, chapters, books,
holidays, exam terms, training course levels) — Bangla is shown whenever
present, with no way to switch to English, which is what produces the
"mixture of Bengali and English" the user sees today.

The Student Portal already solved this exact problem (see
`2026-12-02-student-portal-locale-coverage-design.md`): a `LocaleProvider`/
`useLocale()` context, a shared `pickLocalized(locale, name, bnName)` helper
in `@ttla/i18n`, and a small "BN / EN" pill toggle in the header. Every
backend field the Teacher Portal needs already carries both `name` and
`bn_name` (or, for the one shared marksheet computation, `subject_name`/
`subject_name_en` and `grade_name`/`grade_name_en`, added during the Student
Portal work) — confirmed by direct inspection of `api-client`'s types. **This
is a pure frontend wiring task: no backend changes.**

## Goals

- Teacher Portal defaults to English on first load (no stored preference).
- A "BN / EN" toggle appears at the top-right of the header, matching the
  Student Portal's switcher exactly (same markup/behavior, teacher-local
  copy — see Non-Goals).
- Switching to BN shows Bangla for both UI chrome (`t[...]` strings) and
  every piece of bilingual database content currently hardcoded to
  Bangla-first; switching back to EN reverts both, everywhere in the portal.
- Every hardcoded `x.bn_name ?? x.name` read in the Teacher Portal is
  replaced with `pickLocalized(locale, x.name, x.bn_name)`.
- The teacher's chosen language persists across reloads, independently of
  the Student Portal's own stored preference (separate `localStorage` key).

## Non-Goals

- Student Portal and Management Portal are untouched.
- No shared `LanguageSwitcher` component extracted into `@ttla/ui` — the
  Student Portal itself duplicates this component between its two shells
  rather than sharing one; the Teacher Portal gets its own local copy,
  matching that existing convention (confirmed choice, not a gap to fix).
- No backend changes, no new migrations, no new routes, no new translation
  strings beyond one aria-label key (`teacher.nav.languageSwitcher`) — every
  `teacher.*` UI string already has full Bangla coverage in
  `common/bn.json`.
- `MyProfilePage.tsx`'s and `ClassExamsPage.tsx`'s own `bn_name` form fields
  are data entry (editing a record's Bangla name), not a display toggle —
  untouched.
- `StudentsPage.tsx`'s detail modal, which shows English name and Bangla
  name as two separate always-visible labeled fields (not a locale-driven
  switch), is untouched — that's a deliberate design from the prior Student
  List feature, not a locale bug.
- `MyQuestionPapersPage.tsx`'s `english`/`isEnglishSubjectPaper()` logic is
  **not a locale bug and must not be touched**: a printed exam paper's
  language is deliberately tied to the subject being examined (an English
  paper prints in English, a Bangla/Math/Science paper prints in Bangla —
  see the function's own comment), independent of whatever language the
  portal's chrome is currently in. Converting it to follow `locale` would
  be a regression — a Bangla-subject paper must keep printing in Bangla
  even when the teacher's UI is set to English. Only this page's ordinary
  `t[...]` UI strings (toasts, buttons, column headers) get the normal
  `useLocale()` swap; `PrintableQuestionPaper` and `isEnglishSubjectPaper`
  are untouched.

## Design

### 1. Locale provider — ported from the Student Portal

New file `frontend/apps/teacher/src/lib/locale.tsx`, identical to
`frontend/apps/student/src/lib/locale.tsx` except the storage key:

```ts
const LOCALE_STORAGE_KEY = 'ttla.teacherLocale'
```

Same shape: `LocaleProvider`, `useLocale(): { locale, setLocale, t }`,
default `'en'`, lazy `localStorage` read on mount, synchronous write in
`setLocale` before the state update.

`frontend/apps/teacher/src/App.tsx` wraps the existing tree in
`<LocaleProvider>` as the outermost provider (same position as the student
app's `App.tsx`, outside `AuthProvider`/`BrowserRouter`).

### 2. Language switcher — teacher-local copy

New component in `frontend/apps/teacher/src/components/TeacherAppShell.tsx`
(or a small local file next to it), copied from
`StudentAppShell.tsx`'s `LanguageSwitcher`: a `role="group"` pill with two
buttons (`BN`, `EN`), `aria-pressed` on the active one, instant switch on
click, no dropdown. Tailwind classes copied as-is (`border-gray-200`/
`text-gray-600` variant, matching the dashboard-shell version since the
Teacher Portal has no public/guest shell equivalent to `SiteShell`).

### 3. `TeacherAppShell.tsx` wiring

- Remove the module-level `const t = getCommonStrings('en')` and the
  module-level `navItems` array.
- Inside `TeacherAppShell()`: `const { t, locale, setLocale } = useLocale()`
  as the first line.
- Move the `navItems` array literal into the component body (same 14
  entries, same `t['teacher.nav.*']` keys) so labels update live when
  `locale` changes.
- Pass `headerExtra={<LanguageSwitcher locale={locale} setLocale={setLocale} ariaLabel={t['teacher.nav.languageSwitcher']} />}`
  to `<AppShell>` — this prop already exists and already renders at the
  start of the right-aligned header cluster (left of notifications/account
  menu), identical position to the Student Portal. No changes needed to
  `@ttla/ui`'s `AppShell`.

### 4. Mechanical rollout — module-scope `t` → `useLocale()`

Every one of the following 21 page files currently has, at module scope:

```ts
import { getCommonStrings } from '@ttla/i18n'
const t = getCommonStrings('en')
```

Each gets: drop both lines, add `import { useLocale } from '../lib/locale'`,
and add `const { t, locale } = useLocale()` (or just `{ t }` if the page
never reads bilingual database content) as the first line inside its
exported component function.

```
pages/TrainingExamRunnerPage.tsx
pages/TrainingCourseDetailPage.tsx
pages/TrainingCertificatesPage.tsx
pages/TrainingCertificatePage.tsx
pages/TeacherLogin.tsx
pages/TeacherLeavePage.tsx
pages/StudentsPage.tsx
pages/QuestionBuilderPage.tsx
pages/ClassExamsPage.tsx
pages/MyAttendancePage.tsx
pages/HolidaysPage.tsx
pages/MarksheetsPage.tsx
pages/AttendancePage.tsx
pages/DashboardHomePage.tsx
pages/MarksEntryPage.tsx
pages/MyTrainingCoursesPage.tsx
pages/LeaveApplicationsPage.tsx
pages/ClassRoutinePage.tsx
pages/MyProfilePage.tsx
pages/MyQuestionPapersPage.tsx
pages/ClassMaterialsPage.tsx
```

`TeacherLogin.tsx` is pre-auth (no `LocaleProvider`-gated content issue,
`LocaleProvider` wraps the whole app including the login route) — same
treatment, `t` still comes from `useLocale()`.

### 5. Bilingual database content — `bn_name ?? name` → `pickLocalized`

These files have hardcoded Bangla-first reads that need converting to
`pickLocalized(locale, x.name, x.bn_name)` (importing `pickLocalized` from
`@ttla/i18n`):

- `pages/ClassMaterialsPage.tsx` — subject/chapter/book names (7 sites:
  filter-option labels, search text, and the edit-form read-only display
  fields).
- `pages/ClassRoutinePage.tsx` — shift/subject/class/section names (5
  sites).
- `pages/LeaveApplicationsPage.tsx` — class/section/shift/version names (two
  near-identical blocks of 4 sites each, one per tab/view).
- `pages/MarksheetsPage.tsx` — exam term dropdown option label.
- `pages/MarksEntryPage.tsx` — exam term dropdown option label.
- `pages/HolidaysPage.tsx` — holiday name in the calendar table.
- `pages/MyTrainingCoursesPage.tsx` — training course level name.

### 6. Pre-resolved per-language fields — ternary, not `pickLocalized`

`pages/MarksheetsPage.tsx`'s per-subject grades table already reads
`subject.subject_name`/`subject.grade_name` from `AcademicExamMarksheetSubject`,
which (per the Student Portal locale work) already carries
`subject_name_en`/`grade_name_en` siblings — these are **pre-resolved
per-language fields**, not a raw name/bn_name pair, so they use the same
direct ternary `ResultsPage.tsx` already established:

```tsx
{(locale === 'en' ? subject.subject_name_en : subject.subject_name) || subject.subject_name}
...
{(locale === 'en' ? subject.grade_name_en : subject.grade_name) ?? '—'}
```

No type changes needed — both fields already exist on the shared type.

### 7. New i18n key

Add `teacher.nav.languageSwitcher` to both `common/en.json` and
`common/bn.json` (same English text as the Student Portal's
`student.nav.languageSwitcher`: "Change language" / "ভাষা পরিবর্তন করো"),
placed near the other `teacher.nav.*` keys.

## Testing

- `tsc -b` across the teacher app (`npm run build --workspace=apps/teacher`).
- `npm test` for the monorepo (existing `api-client`/`i18n` unit tests must
  keep passing unchanged — no type/behavior changes to `pickLocalized` or
  any shared package).
- Manual verification in a real browser (this project's established
  convention for frontend changes): default locale is `en` on first load;
  toggling to `bn` changes both the sidebar/header UI chrome and at least
  one piece of bilingual database content per page touched; toggling back
  to `en` reverts both; the stored preference survives a reload and is
  independent of the Student Portal's own toggle (verified via
  `localStorage` keys).
- No backend tests affected (no backend changes).

## Rollout

Single cohesive change, executed as one plan — every file's edit is small,
mechanical, and independent (replace module-scope `t` with `useLocale()`;
swap a handful of `bn_name ?? name` reads for `pickLocalized`). No shared
state between files beyond the one new `lib/locale.tsx` and the existing
`pickLocalized` helper (unchanged). Not split into sub-projects.
