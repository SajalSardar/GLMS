# Mobile-first responsive design — program overview + portal sub-projects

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
