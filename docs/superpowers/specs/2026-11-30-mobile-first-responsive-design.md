# Mobile-first responsive design — program overview + portal sub-projects

**PROGRAM STATUS: COMPLETE.** All 3 portal sub-projects (Student, Teacher, Management) are done and merged. See each section below for details and lessons carried forward. One cross-portal follow-up remains open outside this program's own scope — see the Management Portal section's final note.

## Why

The platform will also ship as a mobile app. All three frontend portals
(student, teacher, management) need to be fully responsive and mobile-friendly,
not just "doesn't break" on a phone. This is a program of 3 sequential
sub-projects — one per portal — run in this order: **Student → Teacher →
Management**. Each sub-project gets its own audit-and-fix pass, review, and
merge, using the shared checklist below.

The shared layout (`packages/ui/src/layout/AppShell.tsx` + `Sidebar.tsx`),
used by all three apps, was checked first and already has solid mobile
handling: a slide-in drawer sidebar with overlay + close button on mobile, a
hamburger toggle, a sticky header, and a separate desktop-only collapse
toggle. No changes needed there. The work is page-by-page content.

## Mobile-first checklist

Every page/component is checked against this list and brought up to it:

1. **No horizontal page scroll** at 320–375px viewport width. Wide content
   (tables, code blocks, long rows) scrolls inside its own `overflow-x-auto`
   container, or restructures (e.g. a table that becomes a stacked card list
   below `sm`), never the page body.
2. **Single-column stacking below `sm` (640px)**: multi-column grids/flex
   rows collapse to one column by default, widening at `sm:`/`md:`/`lg:`
   breakpoints — i.e. the unprefixed Tailwind class is the mobile layout, not
   the desktop one forced to shrink.
3. **Tap targets ≥ 44×44px** for buttons, links, and form controls on
   touch — icon-only buttons get adequate padding, not just icon size.
4. **Forms stack vertically** on mobile (label above input, one field per
   row) and inputs are `w-full` rather than fixed pixel widths.
5. **Text stays legible without zooming** — no font smaller than ~12px for
   body content, no text truncation that hides the only copy of information.
6. **Modals/dialogs/dropdowns** are full-width (or near it) with safe margins
   on mobile, not a fixed desktop pixel width that overflows the viewport.
7. **Images/icons/avatars** scale or are capped with `max-w-full`, never a
   fixed width wider than a narrow viewport.
8. **Dense admin tables** (mainly a Management-portal concern) at minimum
   scroll horizontally in their own container; where practical, prefer a
   responsive stacked/card view below `sm`.

## Student Portal sub-project

**Status: complete.** Implemented via `docs/superpowers/plans/2026-11-30-student-portal-mobile-first.md`, all 7 tasks done, final whole-branch review clean after one fix wave (1 Critical + 3 Important findings fixed: an attendance-strip hide-by-index bug that emptied the dashboard card on mobile for the first 3 days of every month, `DatePickerField` tap-target/truncation gaps, and a `LandingLogin` banner row that never stacked). 10 Minor findings parked as deferred follow-ups — see the plan's ledger for details. Carry these checks forward into the Teacher and Management sub-projects: `DatePickerField` is duplicated in the management portal and likely has the same gaps; watch for root `overflow-x-hidden` masking real overflow; watch for count-dependent `hidden`/`index <` className logic; decide deliberately whether tap-target bumps apply unconditionally or only below `sm:`.

### Scope — 23 pages, 8 shared components

**Foundation (fixed first, sequentially, since other pages depend on them):**
- `components/{GuardianChildSwitcher,Pagination,SiteFooter,SiteShell,StudentAppShell}.tsx`
- `pages/dashboard/components/{DatePickerField,Pagination,SearchableSelect}.tsx`

**Batch 1 — Public/Auth:** `LandingLogin`, `LoginPage`, `SelectChildPage`, `NotFoundPage`

**Batch 2 — Dashboard home & profile:** `dashboard/DashboardHomePage`, `dashboard/MyProfilePage`

**Batch 3 — Books, materials & video:** `BooksPage`, `BookDetailPage`,
`dashboard/BooksPage`, `dashboard/ClassMaterialsPage`, `VideoLecturePage`,
`VideoPlaylistPage`, `dashboard/VideoLecturePage`

**Batch 4 — Exams & certificate:** `ExamsPage`, `ExamRunnerPage`,
`CertificatePage`, `dashboard/ExamsPage`, `dashboard/ClassExamsPage`

**Batch 5 — Attendance, routine, leave, holidays, results:**
`dashboard/AttendancePage`, `dashboard/ClassRoutinePage`,
`dashboard/LeaveApplicationPage`, `dashboard/HolidayCalendarPage`,
`dashboard/ResultsPage`

### Approach

1. Fix the foundation batch myself first (shared primitives other pages reuse).
2. Dispatch one subagent per remaining batch (2–5) in parallel to audit and
   fix every file in that batch against the checklist above.
3. I review the whole diff as one piece (not batch-by-batch) — past programs
   on this project have consistently found cross-cutting issues only visible
   at that stage.
4. Spot-verify a representative page from each batch in a real browser at
   phone (375px), tablet (768px), and desktop widths.
5. One commit for the Student Portal sub-project; move to the Teacher Portal
   sub-project next.

### Out of scope

- Visual redesign / rebranding — this is a responsiveness retrofit, not a
  new visual design.
- Backend changes.
- The shared `AppShell`/`Sidebar` layout (already verified fine).

## Teacher Portal sub-project

**Status: complete.** Implemented via `docs/superpowers/plans/2026-11-30-teacher-portal-mobile-first.md`, all 7 tasks done (2 needed one fix round each, both clean after). Final whole-branch review found 1 Critical bug — `TeacherAppShell.tsx` never overrode `@ttla/ui`'s `AppShell` default padding the way `StudentAppShell.tsx` does, so every one of the 20 pages was being double-padded (shell's `p-4 lg:p-6` plus each page's own `px-4 py-6 lg:px-6`), shrinking real mobile content width from the assumed 288px to 256px and quietly undermining width-math justifications made throughout the sub-project. Also fixed: 4 Important findings (a drag-and-drop canvas heading-card whose controls overlay outgrew the card after a tap-target fix, a flex row missing `shrink-0` that could compress 44px buttons, MCQ option inputs that became full-width-stacked but stayed under 44px, and a print-padding reset missing on one page). 5 Minor findings parked as deferred follow-ups — see the plan's ledger for details.

Carry these lessons into the Management Portal sub-project: (1) check every app shell's `mainClassName` BEFORE adding any page padding — don't assume it already strips the shell's default the way the Student Portal's did; (2) icon-only buttons sitting in a non-wrapping flex row need `shrink-0`, or use `min-h-11 min-w-11` (a hard floor) instead of `h-11 w-11` (compressible); (3) codify the "short action-button-pair doesn't need forced stacking" exception explicitly as a checklist item (two short buttons only, combined width+gap must fit the narrowest container) rather than letting each task re-derive it; (4) `DatePickerField` is duplicated in the management portal too and likely needs the same tap-target/popover fixes already proven out in both the Student and Teacher Portals; (5) watch for root `overflow-x-hidden` masking real overflow, and for count-dependent `hidden`/`index <` className logic (the Student Portal's own Critical bug shape).

Unlike the Student Portal, the Teacher Portal has no guest/public layer —
every route except `TeacherLogin` sits behind `RequireAuth` + a single
`TeacherAppShell`, no `SiteShell` equivalent. `TeacherAppShell` itself is a
thin wrapper around `@ttla/ui`'s `AppShell` with no custom `headerExtra`
(no language switcher, no guardian-style switcher), so Task 1 here is
lighter on that one file than the Student Portal's was — but confirmed by
direct comparison that `components/DatePickerField.tsx` is a near-verbatim
duplicate of the Student Portal's (down to the same "deliberately
duplicated across apps" code comment), so it almost certainly carries the
same under-sized month/year-select, day-cell, and Clear/Today-button gaps
that took two fix rounds to fully close there. Same for the carried-forward
checks: watch for root `overflow-x-hidden` masking real overflow, and for
count-dependent `hidden`/`index <` className logic.

### Scope — 20 pages, 7 shared components

**Foundation (fixed first):**
`components/{TeacherAppShell,DatePickerField,DateTimePickerField,Pagination,RichTextEditor,Toast,TeacherTrainingVideoPlayer}.tsx`

**Batch 1 — Auth & dashboard:** `TeacherLogin`, `DashboardHomePage`, `MyProfilePage`

**Batch 2 — Attendance, leave & routine:** `AttendancePage` (take/list/report
tabs), `MyAttendancePage`, `LeaveApplicationsPage` (reviewing students'
leave), `TeacherLeavePage` (the teacher's own leave), `HolidaysPage`,
`ClassRoutinePage`

**Batch 3 — Academics:** `ClassExamsPage`, `MarksEntryPage`, `MarksheetsPage`,
`ClassMaterialsPage`

**Batch 4 — Question bank:** `QuestionBuilderPage` (canvas-based question
editor — has its own unit test file, `questionBuilderCanvas.test.ts`,
flagging it as a more complex, higher-logic-risk page than most in this
portal), `MyQuestionPapersPage`

**Batch 5 — Training:** `MyTrainingCoursesPage`, `TrainingCourseDetailPage`,
`TrainingExamRunnerPage` (same stakes as the Student Portal's
`ExamRunnerPage` — a live timed exam, treat with the same no-logic-changes
scrutiny), `TrainingCertificatesPage`, `TrainingCertificatePage`

### Approach

Same as the Student Portal: foundation fixed first, one subagent per
remaining batch, a task reviewer after each, a whole-portal review (most
capable model) at the end, then browser-verify a representative page per
batch before merging.

### Out of scope

Same as the Student Portal — no visual redesign, no backend changes, no
changes to the shared `AppShell`/`Sidebar`.

## Management Portal sub-project

**Status: complete.** Implemented via `docs/superpowers/plans/2026-12-01-management-portal-mobile-first.md`, all 12 tasks done (1 needed a fix round). Hit a pre-flight blocker before Task 1 even started — the app's build was already broken on master (an unrelated recharts Tooltip-formatter type error) — fixed separately first. The leverage bet on `styles.ts`/`GeoCrudTable.tsx` paid off exactly as planned: fixing those two files first resolved the majority of the portal's tap-target/pagination/modal issues before any of the 32 pages that consume them needed their own fixes.

The final whole-branch review found 1 Critical bug — 4 pages had their own page-level padding wrapper stacked on top of `AppShell`'s default, double-padding them (the opposite direction of the Teacher Portal's own Critical padding bug, same effect: reduced real mobile width, and on 2 of the 4 pages, zero slack left on a hard `min-width` floor — a live overflow risk, not just lost width) — and 1 cross-cutting Important finding that slipped past all 11 per-task reviews: **22-24 checkbox/radio label rows across ~17 files were left under the 44px tap-target floor**, even though the already-merged Teacher Portal correctly fixed the identical pattern everywhere it appears there. Every per-task reviewer in this sub-project independently read Global Constraint #3's "buttons, links, form controls" wording and judged a bare checkbox out of scope — nobody cross-checked against the other two already-merged portals. Also fixed: a `QuestionPapersPage.tsx` overflow-guard gap (rendering sanitized teacher-authored rich text with no `min-w-0`/`break-words`) and 5 minor polish items (sub-12px text on an on-screen print-preview form, an unwrapped header row, a dense-grid height floor, 2 missing `flex-wrap` safety nets).

**Open follow-up, outside this program's reach:** the Teacher Portal's already-merged `frontend/apps/teacher/src/pages/MyQuestionPapersPage.tsx` has the identical missing-`min-w-0`/`break-words` bug as this sub-project's `QuestionPapersPage.tsx` fix (the two files are a deliberately duplicated pair, per their own code comments) — needs the same 2-line fix applied directly to master in a small separate commit.

**Lesson for any future mobile-first program:** state explicitly, as its own checklist item, that a native `<input type="checkbox">`/`<input type="radio">` and its label row count as a "form control" under the tap-target rule — this was the one ambiguity that fooled every single reviewer in this sub-project, despite the other two portals already getting it right.

Unlike Student and Teacher, this app has no `XxxAppShell.tsx` wrapper
component — the shell (`DashboardLayout`) is defined inline in `App.tsx`,
and it also passes no `mainClassName` to `@ttla/ui`'s `AppShell`. Checked
per the carried-forward lesson from the Teacher Portal's Critical bug:
unlike Teacher, **no page here adds its own `px-4 py-6`-style padding** —
every page relies entirely on `AppShell`'s own default `p-4 lg:p-6`. This
is a different but equally valid pattern (one layer of padding, not two),
so the fix there is "do nothing," not "add `mainClassName="flex-1"`" —
confirm this holds for every page actually touched, don't assume it
holds everywhere just because it held for the few checked while planning.

Two files have outsized leverage and must be fixed first, carefully:

- **`components/styles.ts`**: `buttonBase` (`cursor-pointer rounded-md
  px-4 py-2 text-sm font-medium ...`, the classic ~36px-tall pattern) is
  the base for `buttonPrimary`/`buttonNeutral`, used directly in 20 files
  and indirectly by every `GeoCrudTable` consumer. One fix here raises
  the 44px tap-target floor for the majority of buttons in the entire
  portal in a single edit. `inputClass` is already `h-11` — no change
  needed there.
- **`components/GeoCrudTable.tsx`**: a single shared CRUD-table component
  (search/filter row, table, pagination, add/edit modal, delete-confirm
  modal, view-details modal) used by **32 of this portal's 46 pages**.
  Confirmed issues already visible on inspection: pagination buttons are
  `h-[31px] w-[31px]` (the exact bug the Student Portal's own dashboard
  pagination had); the view/edit/delete action icons and both modals'
  "×" close buttons have zero size classes at all (the single most common
  defect across the whole program); the filter row and table-overflow
  wrapper are already correctly mobile-first, no change needed there.
  Fixing this one component resolves the majority of the portal's page
  count before any page-specific work starts.

`components/DatePickerField.tsx` here is the ORIGINAL the Student and
Teacher Portals' copies were duplicated from (confirmed: it imports
`inputClass` from this app's own `styles.ts` directly, unlike the other
two apps' copies, which each define a local equivalent constant instead)
— apply the now-twice-proven fix pattern directly rather than
re-deriving it from scratch a third time.

### Scope — 46 pages, 13 shared components

**Foundation, Task 1 (highest leverage, fix first and carefully):**
`components/styles.ts`, `components/GeoCrudTable.tsx`,
`components/SearchableSelect.tsx`

**Foundation, Task 2:** `components/{DatePickerField,DateTimePickerField,
FileDropzone,PrintModal,RichTextEditor,Toast}.tsx`

**Foundation, Task 3:** `components/{StudentPrintViews,TeacherPrintViews,
TeacherTrainingExamTab,TeacherTrainingProgressTab,
TeacherTrainingVideosTab}.tsx`

**GeoCrudTable-page batches (lighter audit per file — verify Task 1's fix
covers the table/pagination/modal mechanics, focus each file's own review
on page-specific extras: custom header content, `renderFields` modal
layouts, any content before/after the table):**

- **Batch G1 — Geo & schools (5):** `DivisionsPage`, `DistrictsPage`,
  `UpazilasPage`, `SchoolsPage`, `SchoolDetailPage`
- **Batch G2 — School structure (6):** `ClassesPage`, `ClassVersionsPage`,
  `SectionsPage`, `ShiftsPage`, `SubjectsPage`, `AcademicYearsPage`
- **Batch G3 — Access & people (6):** `UsersPage`, `RolesPage`,
  `PermissionsPage`, `TeachersPage`, `TeacherDetailPage`,
  `TeacherTrainingCoursesPage`
- **Batch G4 — Students & assignments (5):** `StudentsPage`,
  `StudentDetailPage`, `SubjectTeacherAssignmentsPage`, `HolidaysPage`,
  `KioskDevicesPage`
- **Batch G5 — Content (4):** `BooksPage`, `ChaptersPage`,
  `AllChaptersPage`, `ClassVideosPage`
- **Batch G6 — Exam config (6):** `ExamsPage`, `ExamQuestionsPage`,
  `AcademicQuestionsPage`, `AcademicExamTermsPage`,
  `AcademicGradeConfiguresPage`, `AcademicSubjectMarkConfiguresPage`

**Standalone-page batches (don't use `GeoCrudTable` — full fresh audit,
same depth as every batch in the Student/Teacher sub-projects):**

- **Batch S1 (7):** `ManagementLogin`, `DashboardPage`, `MyProfilePage`,
  `RolePermissionsPage`, `PublishResultsPage`, `QuestionPapersPage`,
  `PromoteStudentsPage`
- **Batch S2 (7):** `AttendanceReportPage`, `TeacherAttendanceReportPage`,
  `TeacherLeaveApplicationsPage`, `TeachersOnLeavePage`,
  `TeacherRoutinePage`, `ManagementClassRoutinePage`,
  `TeacherTrainingCourseDetailPage`

### Approach

Same as Student and Teacher: foundation fixed first (in the 3-task order
above — Task 1's leverage means Tasks 2-3 and every page batch build on
an already-correct button/table baseline), one subagent per remaining
batch, a task reviewer after each, a whole-portal review (most capable
model) at the end, then browser-verify a representative page per batch
before merging. Given this portal's size (46 pages vs. 20-23 for the
other two), expect proportionally more tasks (12 total here vs. 7 each
for Student/Teacher) — this is a size difference, not a process change.

### Out of scope

Same as Student and Teacher — no visual redesign, no backend changes, no
changes to the shared `AppShell`/`Sidebar`.
