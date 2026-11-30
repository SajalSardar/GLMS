# Teacher Portal Mobile-First Retrofit Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Bring every Teacher Portal page and shared component up to the same mobile-first responsive standard already applied to the Student Portal, with no change to visual branding or business logic.

**Architecture:** CSS/layout-only retrofit of existing React + Tailwind components — no new functionality, no new components, no API changes. Tailwind's mobile-first convention applies throughout: the unprefixed class is the mobile layout; `sm:`/`md:`/`lg:` widen it.

**Tech Stack:** React 19, TypeScript, Tailwind CSS v4, Vite, react-router-dom v7, `@dnd-kit/*` (drag-and-drop, used by `QuestionBuilderPage`), `@tiptap/*` + `dompurify` (rich text, used by `RichTextEditor`). Workspace: `frontend/apps/teacher` (consumes `@ttla/ui`, `@ttla/auth`, `@ttla/i18n`, `@ttla/api-client` from `frontend/packages/*`).

**Spec:** `docs/superpowers/specs/2026-11-30-mobile-first-responsive-design.md` (Teacher Portal sub-project section)

## Global Constraints

- **Checklist (every task applies all 8 items to every file it touches):**
  1. No horizontal page scroll at 320–375px width. Wide content scrolls in its own `overflow-x-auto` container, or restructures — never the page body.
  2. Multi-column grids/flex rows are single-column by default (unprefixed Tailwind class = the 1-column/mobile layout), widening only at `sm:`/`md:`/`lg:`.
  3. Tap targets (buttons, links, form controls) are at least 44×44px on touch — icon-only buttons need padding, not just icon size.
  4. Forms stack one field per row on mobile; inputs are `w-full`, never a fixed pixel width.
  5. Body text is never smaller than ~12px (`text-xs` is the floor); no truncation that hides the only copy of information.
  6. Modals/dialogs/dropdowns are full-width (or near it) with safe margins on mobile, never a fixed desktop pixel width wider than ~360px.
  7. Images/icons/avatars scale or are capped with `max-w-full`, never a fixed width wider than a narrow viewport.
  8. No visual redesign — fix layout/spacing/sizing only; keep existing colors, copy, icons, and component structure otherwise unchanged.
- **No business logic changes.** Do not touch data fetching, state, validation, drag-and-drop behavior, rich-text editing behavior, or API calls in any file — if a file needs no layout changes, leave it untouched.
- **No new npm dependencies.**
- **Verify with:** `cd frontend && npm run build --workspace=apps/teacher` (type-check + build) and `npm run lint` (plain — run from `frontend/`; it's oxlint scanning the whole monorepo. `npm run lint --workspace=apps/teacher` does NOT exist in this repo — confirmed during the Student Portal sub-project, same fix applies here) must both stay clean after every task.
- **i18n:** Do not add new user-visible strings. If a fix needs new markup with text (it shouldn't), existing `t['...']` keys from `@ttla/i18n` must be reused — never hardcode new copy.
- **Known precedent from the Student Portal sub-project (apply from the start, don't wait for a reviewer to flag it):**
  - A literal `grid-cols-N` (N>1) at the unprefixed breakpoint is a Constraint #2 violation even if width math happens not to overflow — fix to an explicit single-column base, restoring the wider pattern only at `sm:`/`md:`/`lg:`. This applies to flex rows too, not just grids.
  - Any interactive element (button/link/select/input) under 44px tall/wide needs a fix, even if a step's own text didn't name it explicitly — sweep every file fully, don't just fix the elements a step calls out.
  - Prefer restructuring (`overflow-x-auto`, grid-column changes) over hiding content with `hidden` to solve a space problem. If you must hide content, the hide condition must be relative to the data's own length (e.g. `Math.max(0, arr.length - N)`), never a hardcoded absolute index compared against a variable-length array — that exact bug (hiding ALL elements when the array is shorter than expected) was a Critical, user-visible production bug in the Student Portal sub-project.
  - `DatePickerField.tsx` in this app is confirmed (by direct comparison) to be a near-verbatim duplicate of the Student Portal's own `DatePickerField.tsx` — before this plan's Task 1, it almost certainly has the same under-sized month-select, year-select, day-cell, and Clear/Today-button tap targets that took two fix rounds to close there. Fix all of it in one pass this time instead of discovering it piecemeal.
  - Check for root-level `overflow-x-hidden` on any page, which would make Constraint #1 unfalsifiable by browser observation (it silently clips overflow instead of scrolling) — rely on width math in that case, same as the Student Portal's `LandingLogin.tsx` had to.
  - Decide and apply consistently within this plan whether the 44px tap-target floor applies unconditionally (changes desktop too) or only below `sm:` — the Student Portal chose unconditional; match that choice here for consistency across portals unless there's a concrete reason not to (note it in your report if you deviate).

---

### Task 1: Foundation — shared Teacher Portal primitives

**Files:**
- Modify: `frontend/apps/teacher/src/components/TeacherAppShell.tsx`
- Modify: `frontend/apps/teacher/src/components/DatePickerField.tsx`
- Modify: `frontend/apps/teacher/src/components/DateTimePickerField.tsx`
- Modify: `frontend/apps/teacher/src/components/Pagination.tsx`
- Modify: `frontend/apps/teacher/src/components/RichTextEditor.tsx`
- Modify: `frontend/apps/teacher/src/components/Toast.tsx`
- Modify: `frontend/apps/teacher/src/components/TeacherTrainingVideoPlayer.tsx`

**Interfaces:**
- Consumes: nothing new — these are shared/leaf components already imported across the app; their existing prop signatures must not change.
- Produces: nothing new — most other tasks' files render one or more of these. Fixing them first means later batches inherit correct behavior.

Pure audit-and-fix: open each file, check it against the Global Constraints checklist (plus the known precedents above), fix any violation, move on.

- [ ] **Step 1: Audit and fix `components/TeacherAppShell.tsx`**

Open the file. Unlike the Student Portal's `StudentAppShell`, this file has no custom `headerExtra` (no language switcher, no guardian-style switcher) — it's a thin wrapper passing `navItems` and account-menu props straight to `@ttla/ui`'s `AppShell` (already confirmed mobile-solid). Confirm there is genuinely nothing else in this file to fix (no inline JSX beyond the `navItems` array and the `AppShell` call) — if so, document "no change needed" rather than inventing one. If anything else is present beyond what's described here, audit it against the checklist.

- [ ] **Step 2: Audit and fix `components/DatePickerField.tsx`**

Open the file. This is confirmed to be a near-verbatim duplicate of the Student Portal's `pages/dashboard/components/DatePickerField.tsx` (the Student Portal's own file-head comment says so). After the Student Portal's full fix history (an initial Task 1 pass, a fix round for chevron buttons, and a final-review fix wave for the month/year selects, day cells, and Clear/Today buttons), that file's current (fixed) state is the reference — compare directly rather than re-deriving each fix from scratch:
  - Chevron (prev/next month) buttons: should end up `flex min-h-11 min-w-11 items-center justify-center` (44×44px).
  - Month `<select>`: `min-h-11` (44px min height; width stays `flex-1`).
  - Year `<select>`: `min-h-11 w-16` (44px min height; narrowed from whatever this file currently has, to leave the month select enough width — verify the actual available width in THIS file's popover/panel sizing, since it may differ slightly from the Student Portal's; don't blindly copy a width value without checking the surrounding layout math in this file).
  - Day-cell `<button>`s in the calendar grid: `h-11` (44px height only — 44px width is not achievable in a 7-column grid inside a narrow popover; don't force it).
  - "Clear" and "Today" buttons: `min-h-11` added if they currently have no padding/height control.
  - If this file has a popover-positioning bug like the Student Portal's original "always anchors left" issue (check: does the popover ever get placed inside a `flex`/grid row with another field beside it, risking an off-screen right edge at narrow viewports?), fix it the same way — measure the trigger's position and anchor the popover `left-0` or `right-0` accordingly. Only add this complexity if an actual multi-field-row consumer of this component exists in this app; if `DatePickerField` is always used standalone (one per row), the simpler fix (just the viewport-width clamp) is sufficient — check how it's actually used across this app's pages before deciding.

- [ ] **Step 3: Audit and fix `components/DateTimePickerField.tsx`**

Open the file. This is new relative to the Student Portal's components (no direct equivalent there) — audit it fresh against the full Global Constraints checklist. Pay particular attention to: is the popover panel's width safe at 320px (checklist #6)? Are all interactive controls (date picker internals, time `<select>`s or inputs, any AM/PM toggle) at least 44px (checklist #3)? Is the trigger input `w-full` (checklist #4)? Fix any violations found.

- [ ] **Step 4: Audit and fix `components/Pagination.tsx`**

Open the file. Check: do page-number/prev-next buttons wrap or scroll rather than overflow at 320px, and is each control at least 44×44px? Fix using `flex-wrap`, `gap`, and `min-h-11`/`h-11 w-11` as needed, matching the file's existing style conventions. If already compliant, make no change.

- [ ] **Step 5: Audit and fix `components/RichTextEditor.tsx`**

Open the file. This wraps Tiptap (`@tiptap/react`, `@tiptap/starter-kit`) with a toolbar. Do NOT touch any editor configuration, extension list, `onUpdate`/`onChange` handlers, or sanitization (`dompurify`) logic — those are business logic, out of scope. Audit only the toolbar's layout: do toolbar buttons wrap (`flex-wrap`) rather than overflow horizontally at 320px? Is each toolbar button at least 44×44px (icon buttons especially)? Is the editable content area's container `w-full` with no fixed pixel width? Fix layout/sizing only.

- [ ] **Step 6: Audit and fix `components/Toast.tsx`**

Open the file. Check: is the toast's width safe at 320px (not a fixed desktop pixel width that overflows), does it position correctly without causing horizontal page scroll, and if it has a dismiss button, is that button at least 44×44px? Fix if needed.

- [ ] **Step 7: Audit and fix `components/TeacherTrainingVideoPlayer.tsx`**

Open the file. Check: is the player itself responsive (`aspect-video w-full` or equivalent, not a fixed pixel width/height — matches the pattern already used correctly by the Student Portal's `VideoPlaylistPage.tsx`)? Are any player controls (play/pause, fullscreen, progress bar) at least 44×44px where they're custom-built rather than native browser controls? Fix if needed.

- [ ] **Step 8: Verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/teacher
npm run lint
```
Expected: both complete with no errors (pre-existing warnings elsewhere in the monorepo are fine; confirm none are new in the 7 files you touched).

- [ ] **Step 9: Commit**

```bash
git add frontend/apps/teacher/src/components/TeacherAppShell.tsx \
        frontend/apps/teacher/src/components/DatePickerField.tsx \
        frontend/apps/teacher/src/components/DateTimePickerField.tsx \
        frontend/apps/teacher/src/components/Pagination.tsx \
        frontend/apps/teacher/src/components/RichTextEditor.tsx \
        frontend/apps/teacher/src/components/Toast.tsx \
        frontend/apps/teacher/src/components/TeacherTrainingVideoPlayer.tsx
git commit -m "Make teacher portal shared primitives mobile-first"
```

---

### Task 2: Auth & dashboard

**Files:**
- Modify: `frontend/apps/teacher/src/pages/TeacherLogin.tsx`
- Modify: `frontend/apps/teacher/src/pages/DashboardHomePage.tsx`
- Modify: `frontend/apps/teacher/src/pages/MyProfilePage.tsx`

**Interfaces:**
- Consumes: `TeacherAppShell` (Task 1) as the surrounding shell for the two authenticated pages; `TeacherLogin` renders standalone (no shell — it's the pre-auth route).
- Produces: nothing other tasks depend on.

- [ ] **Step 1: Audit and fix `pages/TeacherLogin.tsx`**

Open the file. This is the only unauthenticated page in the whole app. Check the login form: fields stack one per row, inputs `w-full`, submit button meets the 44px tap target, and the card/container doesn't force a fixed width wider than ~340px that would need horizontal scroll at 320px. Fix violations found.

- [ ] **Step 2: Audit and fix `pages/DashboardHomePage.tsx`**

Open the file. Check every grid/flex row for single-column-by-default compliance (checklist #2), every interactive element for the 44px floor (checklist #3), and any stat-tile or summary-card layout for the same patterns already fixed on the Student Portal's equivalent dashboard. If there's any day-strip, calendar-strip, or similar fixed-column widget here, apply the length-safe hiding rule from Global Constraints (never a hardcoded absolute index against a variable-length array) if it hides content on mobile — or avoid hiding entirely if restructuring (`overflow-x-auto`, fewer columns) is simpler.

- [ ] **Step 3: Audit and fix `pages/MyProfilePage.tsx`**

Open the file. Check: profile/account fields stack vertically on mobile, any avatar/image is capped with `max-w-full`, form inputs are `w-full`, and the Save/submit button meets the 44px floor. Also check whether this page's root container has the padding convention this app uses for pages rendered under `TeacherAppShell` (check a couple of sibling pages first to confirm what that convention actually is in this app — it may or may not match the Student Portal's exact `px-4 py-6 lg:px-6`, since `TeacherAppShell` might pass a different `mainClassName` than `StudentAppShell` did; don't assume, verify). Fix if missing.

- [ ] **Step 4: Verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/teacher
npm run lint
```
Expected: both complete with no errors.

- [ ] **Step 5: Commit**

```bash
git add frontend/apps/teacher/src/pages/TeacherLogin.tsx \
        frontend/apps/teacher/src/pages/DashboardHomePage.tsx \
        frontend/apps/teacher/src/pages/MyProfilePage.tsx
git commit -m "Make teacher portal auth and dashboard pages mobile-first"
```

---

### Task 3: Attendance, leave & routine

**Files:**
- Modify: `frontend/apps/teacher/src/pages/AttendancePage.tsx` (handles `take`/`list`/`report` tabs via a `tab` prop)
- Modify: `frontend/apps/teacher/src/pages/MyAttendancePage.tsx`
- Modify: `frontend/apps/teacher/src/pages/LeaveApplicationsPage.tsx` (teacher reviewing students' leave applications)
- Modify: `frontend/apps/teacher/src/pages/TeacherLeavePage.tsx` (the teacher's own leave application)
- Modify: `frontend/apps/teacher/src/pages/HolidaysPage.tsx`
- Modify: `frontend/apps/teacher/src/pages/ClassRoutinePage.tsx`

**Interfaces:**
- Consumes: `TeacherAppShell`, `DatePickerField`/`DateTimePickerField`, `Pagination` (all Task 1) wherever used for filters/paging/date entry.
- Produces: nothing other tasks depend on.

- [ ] **Step 1: Audit and fix `pages/AttendancePage.tsx`**

Open the file — it's the largest single page in this portal (confirmed large via lint output referencing line numbers past 900). It renders three tabs (`take`, `list`, `report`) via a `tab` prop; audit all three tab bodies, not just the first one you see. For the "take attendance" tab specifically: if it renders a per-student row with a present/absent/leave toggle, make sure each toggle control meets the 44px tap target and the row list is single-column (no forced multi-column grid of student rows at mobile width). For the "report" tab, if there's a calendar-style or table-style view, apply the same `overflow-x-auto`/restructure rule used throughout the Student Portal's own `AttendancePage.tsx`. Do NOT touch any attendance-marking state/logic, date-range filtering logic, or API calls — layout only.

- [ ] **Step 2: Audit and fix `pages/MyAttendancePage.tsx`**

Open the file (the teacher's own attendance record, parallel to the Student Portal's `dashboard/AttendancePage.tsx`). If it has a calendar-grid view, apply the same `overflow-x-auto`-or-restructure rule, and check text sizes inside calendar cells don't fall below the 12px floor (the Student Portal's equivalent had exactly this bug — `text-[10px]`/`text-[8px]` cells — check for it here too). Fix violations found.

- [ ] **Step 3: Audit and fix `pages/LeaveApplicationsPage.tsx`**

Open the file. Check any filter controls (stack/full-width on mobile per checklist #4), the applications list/table (`overflow-x-auto` or restructure per checklist #1), and any approve/reject action buttons (44px tap target). Fix violations found.

- [ ] **Step 4: Audit and fix `pages/TeacherLeavePage.tsx`**

Open the file. Check the leave-application form (fields stack, date pickers full-width via the Task-1-fixed `DatePickerField`, submit button 44px) and any history list/table of past applications. Fix violations found.

- [ ] **Step 5: Audit and fix `pages/HolidaysPage.tsx`**

Open the file. If it's a calendar grid, apply the overflow-x-auto/restructure rule; if it's a plain list/table (like the Student Portal's `HolidayCalendarPage.tsx` turned out to be, despite its name), audit it as a table instead. Fix violations found.

- [ ] **Step 6: Audit and fix `pages/ClassRoutinePage.tsx`**

Open the file — a days×periods timetable, "the classic case that breaks on mobile." Check it's wrapped in its own `overflow-x-auto` container (acceptable per checklist #1) rather than overflowing the page body. If there's a print-layout spacer pattern like the Student Portal's `ClassRoutinePage.tsx` had (print-only centering spacers that ate most of the mobile content width), check whether the same pattern exists here and, if so, make it `hidden` on screen and `print:block` only (one-line fix, don't leave it consuming mobile width needlessly). Fix any Print-button tap-target issue (44px) too.

- [ ] **Step 7: Verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/teacher
npm run lint
```
Expected: both complete with no errors.

- [ ] **Step 8: Commit**

```bash
git add frontend/apps/teacher/src/pages/AttendancePage.tsx \
        frontend/apps/teacher/src/pages/MyAttendancePage.tsx \
        frontend/apps/teacher/src/pages/LeaveApplicationsPage.tsx \
        frontend/apps/teacher/src/pages/TeacherLeavePage.tsx \
        frontend/apps/teacher/src/pages/HolidaysPage.tsx \
        frontend/apps/teacher/src/pages/ClassRoutinePage.tsx
git commit -m "Make teacher portal attendance/leave/routine pages mobile-first"
```

---

### Task 4: Academics

**Files:**
- Modify: `frontend/apps/teacher/src/pages/ClassExamsPage.tsx`
- Modify: `frontend/apps/teacher/src/pages/MarksEntryPage.tsx`
- Modify: `frontend/apps/teacher/src/pages/MarksheetsPage.tsx`
- Modify: `frontend/apps/teacher/src/pages/ClassMaterialsPage.tsx`

**Interfaces:**
- Consumes: `TeacherAppShell`, `Pagination` (Task 1) wherever used.
- Produces: nothing other tasks depend on.

- [ ] **Step 1: Audit and fix `pages/ClassExamsPage.tsx`**

Open the file. Check the exam list/table (overflow-x-auto or restructure), any filter controls (full-width stacking on mobile), and action buttons (44px). Fix violations found.

- [ ] **Step 2: Audit and fix `pages/MarksEntryPage.tsx`**

Open the file carefully — a marks-entry grid (students × subjects/criteria, likely one numeric input per cell) is exactly the kind of dense grid that breaks hardest on mobile. Do NOT touch the marks-saving logic, validation, or any auto-calculation of totals/grades — layout only. Check: is the whole grid wrapped in `overflow-x-auto` so it scrolls horizontally in its own container rather than breaking the page? Are the numeric `<input>`s inside each cell still reasonably tappable (even a narrow input needs enough height — check against the 44px floor on height at minimum, width may legitimately be narrower for a grid cell as long as it doesn't force page overflow)? Are any save/submit buttons 44px? Fix layout/sizing only.

- [ ] **Step 3: Audit and fix `pages/MarksheetsPage.tsx`**

Open the file. Likely a report/table view of computed results — apply the same table-pattern checks (overflow-x-auto, no fixed-pixel-width cells wider than viewport) and action-button tap-target checks. Check for a Print button and whether it needs the same `print:px-0`-style spacer treatment as `ClassRoutinePage.tsx` if applicable. Fix violations found.

- [ ] **Step 4: Audit and fix `pages/ClassMaterialsPage.tsx`**

Open the file. Check the materials list/table (overflow-x-auto or restructure), any upload form (fields stack, file input full-width), and download/delete action buttons (44px). Fix violations found.

- [ ] **Step 5: Verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/teacher
npm run lint
```
Expected: both complete with no errors.

- [ ] **Step 6: Commit**

```bash
git add frontend/apps/teacher/src/pages/ClassExamsPage.tsx \
        frontend/apps/teacher/src/pages/MarksEntryPage.tsx \
        frontend/apps/teacher/src/pages/MarksheetsPage.tsx \
        frontend/apps/teacher/src/pages/ClassMaterialsPage.tsx
git commit -m "Make teacher portal academics pages mobile-first"
```

---

### Task 5: Question bank

**Files:**
- Modify: `frontend/apps/teacher/src/pages/QuestionBuilderPage.tsx`
- Modify: `frontend/apps/teacher/src/pages/MyQuestionPapersPage.tsx`

**Interfaces:**
- Consumes: `TeacherAppShell`, `RichTextEditor` (Task 1) wherever used for question text entry.
- Produces: nothing other tasks depend on.

- [ ] **Step 1: Audit and fix `pages/QuestionBuilderPage.tsx`**

Open the file carefully — this is the highest-logic-risk file in this portal. It uses `@dnd-kit/core`/`@dnd-kit/sortable` for drag-and-drop question ordering and has its own dedicated unit test file (`questionBuilderCanvas.test.ts` — do not touch that test file or whatever logic it covers). Do NOT change any drag-and-drop configuration, sensors, collision detection, sortable context setup, or the reordering/save logic — layout only. Check: does the canvas/question-list area force a fixed multi-column layout that should be single-column on mobile (checklist #2)? Are drag handles and action buttons (add/delete/duplicate question) at least 44×44px — drag handles especially, since a touch drag needs an easy-to-grab target? Does any side panel (e.g. a question-type picker or settings panel) overflow or need to stack below the main canvas on mobile rather than sit beside it? If you're unsure whether something is layout or drag-and-drop configuration, treat it as drag-and-drop and leave it alone, documenting the uncertainty in your report instead of guessing.

- [ ] **Step 2: Audit and fix `pages/MyQuestionPapersPage.tsx`**

Open the file. Check the question-papers list/table (overflow-x-auto or restructure), any filter controls, and action buttons (edit/delete/view — 44px each). Fix violations found.

- [ ] **Step 3: Verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/teacher
npm run lint
```
Expected: both complete with no errors.

- [ ] **Step 4: Commit**

```bash
git add frontend/apps/teacher/src/pages/QuestionBuilderPage.tsx \
        frontend/apps/teacher/src/pages/MyQuestionPapersPage.tsx
git commit -m "Make teacher portal question bank pages mobile-first"
```

---

### Task 6: Training

**Files:**
- Modify: `frontend/apps/teacher/src/pages/MyTrainingCoursesPage.tsx`
- Modify: `frontend/apps/teacher/src/pages/TrainingCourseDetailPage.tsx`
- Modify: `frontend/apps/teacher/src/pages/TrainingExamRunnerPage.tsx`
- Modify: `frontend/apps/teacher/src/pages/TrainingCertificatesPage.tsx`
- Modify: `frontend/apps/teacher/src/pages/TrainingCertificatePage.tsx`

**Interfaces:**
- Consumes: `TeacherAppShell`, `TeacherTrainingVideoPlayer` (Task 1) wherever used.
- Produces: nothing other tasks depend on.

- [ ] **Step 1: Audit and fix `pages/MyTrainingCoursesPage.tsx`**

Open the file. Check the course-list/card grid for single-column-by-default compliance (checklist #2), and any progress indicators or "continue"/"start" buttons for the 44px floor. Fix violations found.

- [ ] **Step 2: Audit and fix `pages/TrainingCourseDetailPage.tsx`**

Open the file. If it has tabs (videos/exam/progress, similar to the management portal's `TeacherTrainingCourseDetailPage.tsx`), audit each tab body. Check video/material lists are single-column, and action buttons meet 44px. Fix violations found.

- [ ] **Step 3: Audit and fix `pages/TrainingExamRunnerPage.tsx`**

Open the file carefully — this is the highest-stakes file in this task, same class of risk as the Student Portal's `ExamRunnerPage.tsx`: a teacher may be actively taking a timed training exam. Do NOT change anything about timer state, answer-submission logic, attempt tracking, or any `sessionStorage`/guard logic — layout only. Check: do answer options stack vertically with adequate tap-target height per option row (the Student Portal's equivalent had answer-option `<label>`s with literally zero padding, under 20px tap height — check for the identical pattern here)? Is the timer display safe at 320px? Are Submit/Start buttons 44px? If you're unsure whether something is a layout change or a logic change, treat it as logic and leave it alone, documenting the uncertainty in your report instead of guessing.

- [ ] **Step 4: Audit and fix `pages/TrainingCertificatesPage.tsx`**

Open the file. Check the certificates list (single-column or responsive grid per checklist #2) and any download/view action buttons (44px). Fix violations found.

- [ ] **Step 5: Audit and fix `pages/TrainingCertificatePage.tsx`**

Open the file. Check the certificate render itself scales with `max-w-full` inside its container (not a fixed pixel width wider than the viewport — matches the Student Portal's `CertificatePage.tsx` pattern, which needed no change there since the certificate was already a responsive block element, not a fixed-width image), and any Print/Download/Back buttons meet 44px. Fix violations found.

- [ ] **Step 6: Verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/teacher
npm run lint
```
Expected: both complete with no errors.

- [ ] **Step 7: Commit**

```bash
git add frontend/apps/teacher/src/pages/MyTrainingCoursesPage.tsx \
        frontend/apps/teacher/src/pages/TrainingCourseDetailPage.tsx \
        frontend/apps/teacher/src/pages/TrainingExamRunnerPage.tsx \
        frontend/apps/teacher/src/pages/TrainingCertificatesPage.tsx \
        frontend/apps/teacher/src/pages/TrainingCertificatePage.tsx
git commit -m "Make teacher portal training pages mobile-first"
```

---

### Task 7: Whole-portal review and browser verification

**Files:**
- No new file changes expected; this task reviews the cumulative diff from Tasks 1–6 and fixes anything the per-batch passes missed.

**Interfaces:**
- Consumes: the full set of files from Tasks 1–6.
- Produces: nothing — this is the program's quality gate before moving to the Management Portal sub-project.

- [ ] **Step 1: Review the full diff since the sub-project started**

Run:
```bash
git log --oneline <commit-before-task-1>..HEAD
git diff <commit-before-task-1>..HEAD -- frontend/apps/teacher
```
Read every changed file as a whole (not just diff hunks) and re-check each against the 8-item checklist plus the known precedents in Global Constraints, with special attention to: (a) whether the `DatePickerField.tsx` fix in Task 1 actually closed every gap its Student Portal counterpart needed two rounds to close; (b) whether any hidden-content fix anywhere uses the length-safe pattern, not a hardcoded absolute index; (c) consistency of the tap-target-floor decision (unconditional vs. `sm:`-scoped) across all 6 tasks; (d) whether `TrainingExamRunnerPage.tsx` and `QuestionBuilderPage.tsx` genuinely received zero logic changes — read their diffs line-by-line specifically.

- [ ] **Step 2: Start the dev server and verify in a real browser**

Run:
```bash
cd frontend
npm run dev:teacher
```
Open the app and check at minimum 375px (phone), 768px (tablet), and 1280px (desktop) widths. Walk through one representative page from each task — login, dashboard home, the attendance "take" tab, marks entry, the question builder (drag a question if a sample paper is available), and the training exam runner (start a sample attempt if available). Confirm no horizontal page scroll, no clipped/overlapping content, and all primary actions are reachable and tappable at 375px. Note in your report if authenticated pages can't be reached (e.g. no working seeded credentials in the environment) — don't claim a check was done that wasn't.

- [ ] **Step 3: Fix any issues found**

If Step 1 or Step 2 surfaced a problem, fix it directly in the relevant file(s) now.

- [ ] **Step 4: Final verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/teacher
npm run lint
```
Expected: both complete with no errors.

- [ ] **Step 5: Commit (only if Step 3 produced changes)**

```bash
git add -A frontend/apps/teacher
git commit -m "Fix cross-page mobile-first issues found in whole-portal review"
```

- [ ] **Step 6: Mark the Teacher Portal sub-project done**

Update `docs/superpowers/specs/2026-11-30-mobile-first-responsive-design.md`'s Teacher Portal section with a one-line "Status: complete" note (matching the Student Portal section's format), then start the Management Portal sub-project (new spec section + new plan) next.
