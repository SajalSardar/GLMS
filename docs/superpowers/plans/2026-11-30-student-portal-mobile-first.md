# Student Portal Mobile-First Retrofit Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Bring every Student Portal page and shared component up to a consistent mobile-first responsive standard, with no change to visual branding or business logic.

**Architecture:** This is a CSS/layout retrofit of existing React + Tailwind components, not new functionality. Each task audits a fixed list of files against the checklist below and fixes any violation in place, using Tailwind's mobile-first convention (unprefixed class = mobile layout; `sm:`/`md:`/`lg:` widen it). No new dependencies, no new components, no API changes.

**Tech Stack:** React 19, TypeScript, Tailwind CSS v4, Vite, react-router-dom v7. Workspace: `frontend/apps/student` (consumes `@ttla/ui`, `@ttla/auth`, `@ttla/i18n`, `@ttla/api-client` from `frontend/packages/*`).

**Spec:** `docs/superpowers/specs/2026-11-30-mobile-first-responsive-design.md`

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
- **No business logic changes.** Do not touch data fetching, state, validation, or API calls in any file — if a file needs no layout changes, leave it untouched.
- **No new npm dependencies.**
- **Verify with:** `cd frontend && npx tsc -b --noEmit -p apps/student` (type-check) and `npm run lint --workspace=apps/student` must both stay clean after every task. (If `tsc -b` already exists as part of `npm run build --workspace=apps/student`, prefer that — it is the authoritative check.)
- **i18n:** Do not add new user-visible strings. If a fix needs new markup with text (it shouldn't), existing `t['...']` keys from `@ttla/i18n` must be reused — never hardcode new copy.

---

### Task 1: Foundation — shared Student Portal primitives

**Files:**
- Modify: `frontend/apps/student/src/components/GuardianChildSwitcher.tsx`
- Modify: `frontend/apps/student/src/components/Pagination.tsx`
- Modify: `frontend/apps/student/src/components/SiteFooter.tsx`
- Modify: `frontend/apps/student/src/components/SiteShell.tsx`
- Modify: `frontend/apps/student/src/components/StudentAppShell.tsx`
- Modify: `frontend/apps/student/src/pages/dashboard/components/DatePickerField.tsx`
- Modify: `frontend/apps/student/src/pages/dashboard/components/Pagination.tsx`
- Modify: `frontend/apps/student/src/pages/dashboard/components/SearchableSelect.tsx`

**Interfaces:**
- Consumes: nothing new — these are leaf/shared components already imported across the app; their existing prop signatures must not change.
- Produces: nothing new — nearly every other task's files render one or more of these. Fixing them first means later batches inherit correct behavior instead of each re-fixing the same primitive.

This task is pure audit-and-fix: there is no new interface, so there is no "write a failing test, then implement" cycle the way a feature task would have. Instead, each step is "open file → check against the Global Constraints checklist → fix any violation → move on."

- [ ] **Step 1: Audit and fix `components/GuardianChildSwitcher.tsx`**

Open the file. This renders a dropdown/switcher used in the student app's topbar `headerExtra` (see `StudentAppShell.tsx`). Check specifically: does its dropdown panel use a fixed pixel width that would overflow a 375px-wide header? Does the trigger button meet the 44px tap-target minimum? Fix any violation found using Tailwind utilities consistent with the rest of the file (e.g. swap a fixed `w-[XXXpx]` for `w-full max-w-[XXXpx]` inside a `relative` wrapper, or add `min-h-11` / adequate `px`/`py` padding to the trigger). If the file already satisfies every checklist item, make no change.

- [ ] **Step 2: Audit and fix `components/Pagination.tsx`**

Open the file. Check: do the page-number buttons wrap or scroll horizontally instead of overflowing on narrow widths? Is each button at least 44×44px? Does the whole control stack or wrap to multiple lines on 320px rather than clipping? Fix using `flex-wrap`, `gap`, and adequate button padding as needed, matching the file's existing style conventions. If compliant, make no change.

- [ ] **Step 3: Audit and fix `components/SiteFooter.tsx`**

Open the file. Check: do footer columns/links stack to a single column below `sm` instead of forcing a multi-column grid that squeezes text? Fix with `grid-cols-1 sm:grid-cols-N` (or the equivalent `flex-col sm:flex-row`) if the current markup forces multi-column at all widths. If compliant, make no change.

- [ ] **Step 4: Audit and fix `components/SiteShell.tsx`**

Open the file. This is the public (guest) top-nav shell, the counterpart to `StudentAppShell` for unauthenticated routes. Check: does its top nav collapse to a hamburger/stacked menu on mobile (it should not assume desktop-width nav items fit in one row), and do any nav links meet the 44px tap-target minimum? Fix if needed, following the same mobile-drawer pattern already used by `@ttla/ui`'s `AppShell`/`Sidebar` (fixed/translate-x drawer + overlay) if SiteShell doesn't already have an equivalent, or a simpler `flex-wrap`/stacked nav if the content is short enough not to need a drawer. If compliant, make no change.

- [ ] **Step 5: Audit and fix `components/StudentAppShell.tsx`**

Open the file (already reviewed once during spec-writing: it wraps `@ttla/ui`'s `AppShell`, which is already mobile-solid). Check only the two custom pieces it adds in `headerExtra`: the `LanguageSwitcher` function and the wrapping `flex items-center gap-2` row. Confirm the language toggle buttons meet the 44px tap target and that `headerExtra`'s row doesn't overflow a narrow header when `GuardianChildSwitcher` is also present (guardian case: switcher + language toggle + the `AppShell`'s own fullscreen/notifications/account icons, all in one header row). If the combination is tight at 375px, allow it to wrap (`flex-wrap`) rather than overflow. If compliant, make no change.

- [ ] **Step 6: Audit and fix `pages/dashboard/components/DatePickerField.tsx`**

Open the file. Check: is the input `w-full` (not a fixed pixel width), and does any calendar popover panel it renders stay within the viewport on a 320px-wide screen (no fixed width wider than ~280px, or it repositions/scrolls instead of clipping off-screen)? Fix if needed. If compliant, make no change.

- [ ] **Step 7: Audit and fix `pages/dashboard/components/Pagination.tsx`**

Open the file (this is a separate component from `components/Pagination.tsx` — likely used by dashboard list pages). Apply the same check as Step 2: wrapping/scrolling instead of overflow, 44px tap targets. Fix if needed. If compliant, make no change.

- [ ] **Step 8: Audit and fix `pages/dashboard/components/SearchableSelect.tsx`**

Open the file. Check: is the trigger `w-full` rather than fixed-width, does its dropdown options panel stay within viewport width on mobile, and are option rows tall enough to tap accurately? Fix if needed. If compliant, make no change.

- [ ] **Step 9: Verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/student
npm run lint --workspace=apps/student
```
Expected: both complete with no errors.

- [ ] **Step 10: Commit**

```bash
git add frontend/apps/student/src/components/GuardianChildSwitcher.tsx \
        frontend/apps/student/src/components/Pagination.tsx \
        frontend/apps/student/src/components/SiteFooter.tsx \
        frontend/apps/student/src/components/SiteShell.tsx \
        frontend/apps/student/src/components/StudentAppShell.tsx \
        frontend/apps/student/src/pages/dashboard/components/DatePickerField.tsx \
        frontend/apps/student/src/pages/dashboard/components/Pagination.tsx \
        frontend/apps/student/src/pages/dashboard/components/SearchableSelect.tsx
git commit -m "Make student portal shared primitives mobile-first"
```

---

### Task 2: Public / Auth pages

**Files:**
- Modify: `frontend/apps/student/src/pages/LandingLogin.tsx`
- Modify: `frontend/apps/student/src/pages/LoginPage.tsx`
- Modify: `frontend/apps/student/src/pages/SelectChildPage.tsx`
- Modify: `frontend/apps/student/src/pages/NotFoundPage.tsx`

**Interfaces:**
- Consumes: `SiteShell` (Task 1) as the surrounding shell for `LandingLogin`/`LoginPage`/`NotFoundPage`; `SelectChildPage` may render standalone (check its own file for which shell, if any, wraps it).
- Produces: nothing other tasks depend on — these are route leaves.

- [ ] **Step 1: Audit and fix `pages/LandingLogin.tsx`**

Open the file. This is the marketing/landing + login entry point for guests. Check every checklist item, with particular attention to: hero/marketing sections using multi-column grids that must collapse to one column below `sm`; any login form fields that must be `w-full` and stack; any fixed-width imagery that must scale with `max-w-full`. Fix violations found, preserving existing copy/icons/structure.

- [ ] **Step 2: Audit and fix `pages/LoginPage.tsx`**

Open the file. Check the login form specifically: fields stack one per row, inputs `w-full`, submit button meets the 44px tap target, and the whole form/card doesn't force a fixed width wider than ~340px that would need horizontal scroll on a 320px screen. Fix violations found.

- [ ] **Step 3: Audit and fix `pages/SelectChildPage.tsx`**

Open the file. This lets a guardian pick which child/student profile to act as. Check: does the list of children render as a single-column stack on mobile (likely already a list, but confirm no fixed-width multi-column grid), and are each child's selectable rows/cards at least 44px tall. Fix violations found.

- [ ] **Step 4: Audit and fix `pages/NotFoundPage.tsx`**

Open the file. Simple page; check text doesn't overflow and any "back home" link/button meets the tap-target minimum. Fix violations found.

- [ ] **Step 5: Verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/student
npm run lint --workspace=apps/student
```
Expected: both complete with no errors.

- [ ] **Step 6: Commit**

```bash
git add frontend/apps/student/src/pages/LandingLogin.tsx \
        frontend/apps/student/src/pages/LoginPage.tsx \
        frontend/apps/student/src/pages/SelectChildPage.tsx \
        frontend/apps/student/src/pages/NotFoundPage.tsx
git commit -m "Make student portal public/auth pages mobile-first"
```

---

### Task 3: Dashboard home & profile

**Files:**
- Modify: `frontend/apps/student/src/pages/dashboard/DashboardHomePage.tsx`
- Modify: `frontend/apps/student/src/pages/dashboard/MyProfilePage.tsx`

**Interfaces:**
- Consumes: `StudentAppShell` (Task 1) as the surrounding shell.
- Produces: nothing other tasks depend on.

- [ ] **Step 1: Audit and fix `pages/dashboard/DashboardHomePage.tsx`**

Open the file. Note: this page was already reviewed during spec-writing and is largely compliant already (`grid-cols-1 sm:grid-cols-2`, `grid-cols-1 lg:grid-cols-5`, `grid-cols-1 sm:grid-cols-2 lg:grid-cols-3` — all mobile-first). Specifically re-check the `AttendanceTrendStrip` component's `grid-cols-7 gap-2` row (7 fixed columns, no responsive variant): at 320–375px width, 7 columns of day-strip content (date label + dot + status text) may be too cramped to read — verify by checking rendered column width (viewport width ÷ 7, minus gaps/padding) against the text it must hold; if too cramped, reduce to showing fewer days on narrow screens (e.g. `hidden` on the oldest 2–3 of the 7 at the `max-sm` width, via a `sm:[&:nth-child(-n+2)]:hidden`-style utility or by passing a shorter slice on narrow viewports) or shrink the per-cell text/padding. Leave everything else in the file unchanged if already compliant.

- [ ] **Step 2: Audit and fix `pages/dashboard/MyProfilePage.tsx`**

Open the file. Check: profile fields/rows stack vertically on mobile, any avatar/image is capped with `max-w-full`, and any edit form follows the stacked-field convention from the Global Constraints. Fix violations found.

- [ ] **Step 3: Verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/student
npm run lint --workspace=apps/student
```
Expected: both complete with no errors.

- [ ] **Step 4: Commit**

```bash
git add frontend/apps/student/src/pages/dashboard/DashboardHomePage.tsx \
        frontend/apps/student/src/pages/dashboard/MyProfilePage.tsx
git commit -m "Make student dashboard home and profile pages mobile-first"
```

---

### Task 4: Books, materials & video

**Files:**
- Modify: `frontend/apps/student/src/pages/BooksPage.tsx`
- Modify: `frontend/apps/student/src/pages/BookDetailPage.tsx`
- Modify: `frontend/apps/student/src/pages/dashboard/BooksPage.tsx`
- Modify: `frontend/apps/student/src/pages/dashboard/ClassMaterialsPage.tsx`
- Modify: `frontend/apps/student/src/pages/VideoLecturePage.tsx`
- Modify: `frontend/apps/student/src/pages/VideoPlaylistPage.tsx`
- Modify: `frontend/apps/student/src/pages/dashboard/VideoLecturePage.tsx`

**Interfaces:**
- Consumes: `SiteShell` (guest variants) or `StudentAppShell` (dashboard variants) from Task 1; `pages/dashboard/components/{SearchableSelect,Pagination}.tsx` from Task 1 if used for filtering/paging book/material lists.
- Produces: nothing other tasks depend on.

- [ ] **Step 1: Audit and fix `pages/BooksPage.tsx`**

Open the file. Check: the book grid/list collapses to 1–2 columns on mobile (not a fixed multi-column grid), book cover images scale with `max-w-full`, and any filter controls stack on mobile. Fix violations found.

- [ ] **Step 2: Audit and fix `pages/BookDetailPage.tsx`**

Open the file. Check: cover image + metadata layout stacks vertically on mobile instead of a fixed side-by-side layout, and any chapter/download list is single-column with adequate tap targets. Fix violations found.

- [ ] **Step 3: Audit and fix `pages/dashboard/BooksPage.tsx`**

Open the file. Apply the same checks as Step 1 to this authenticated-dashboard variant.

- [ ] **Step 4: Audit and fix `pages/dashboard/ClassMaterialsPage.tsx`**

Open the file. Check: the materials list is single-column (or a responsive card grid) on mobile, each material's download/open action is a 44px tap target, and any file-type icon/size metadata doesn't force a fixed-width row that overflows. Fix violations found.

- [ ] **Step 5: Audit and fix `pages/VideoLecturePage.tsx`**

Open the file. Check: the video/lecture list collapses to one column on mobile and thumbnail images scale with `max-w-full`. Fix violations found.

- [ ] **Step 6: Audit and fix `pages/VideoPlaylistPage.tsx`**

Open the file. Check: the player (if embedded here) is responsive (e.g. `aspect-video w-full` rather than a fixed pixel width/height), and the playlist sidebar/list below or beside it stacks under the player on mobile rather than squeezing beside it. Fix violations found.

- [ ] **Step 7: Audit and fix `pages/dashboard/VideoLecturePage.tsx`**

Open the file. Apply the same checks as Step 5 to this authenticated-dashboard variant.

- [ ] **Step 8: Verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/student
npm run lint --workspace=apps/student
```
Expected: both complete with no errors.

- [ ] **Step 9: Commit**

```bash
git add frontend/apps/student/src/pages/BooksPage.tsx \
        frontend/apps/student/src/pages/BookDetailPage.tsx \
        frontend/apps/student/src/pages/dashboard/BooksPage.tsx \
        frontend/apps/student/src/pages/dashboard/ClassMaterialsPage.tsx \
        frontend/apps/student/src/pages/VideoLecturePage.tsx \
        frontend/apps/student/src/pages/VideoPlaylistPage.tsx \
        frontend/apps/student/src/pages/dashboard/VideoLecturePage.tsx
git commit -m "Make student books/materials/video pages mobile-first"
```

---

### Task 5: Exams & certificate

**Files:**
- Modify: `frontend/apps/student/src/pages/ExamsPage.tsx`
- Modify: `frontend/apps/student/src/pages/ExamRunnerPage.tsx`
- Modify: `frontend/apps/student/src/pages/CertificatePage.tsx`
- Modify: `frontend/apps/student/src/pages/dashboard/ExamsPage.tsx`
- Modify: `frontend/apps/student/src/pages/dashboard/ClassExamsPage.tsx`

**Interfaces:**
- Consumes: `SiteShell`/`StudentAppShell` from Task 1.
- Produces: nothing other tasks depend on.

- [ ] **Step 1: Audit and fix `pages/ExamsPage.tsx`**

Open the file. Check: the exam list collapses to one column on mobile and each exam's "start"/"view result" action is a 44px tap target. Fix violations found.

- [ ] **Step 2: Audit and fix `pages/ExamRunnerPage.tsx`**

Open the file carefully — this is the live exam-taking UI, the highest-stakes page for mobile usability since a student may sit an exam on a phone. Check specifically: question text and answer options are full-width and stack vertically (never a fixed-width multi-column answer grid that cramps on 320px); any timer/progress bar in the header doesn't overflow or get clipped at narrow widths; "Next"/"Submit"/"Previous" navigation buttons are each a 44px tap target and don't overlap or require horizontal scrolling to reach; if there's a question-number palette/jump-to-question grid, it wraps (`flex-wrap`/`grid` with enough columns for the width) rather than overflowing. Fix violations found.

- [ ] **Step 3: Audit and fix `pages/CertificatePage.tsx`**

Open the file. Check: the certificate image/render scales with `max-w-full` inside its container rather than a fixed pixel width wider than the viewport, and any download/print button is a 44px tap target. Fix violations found.

- [ ] **Step 4: Audit and fix `pages/dashboard/ExamsPage.tsx`**

Open the file. Apply the same checks as Step 1 to this authenticated-dashboard variant.

- [ ] **Step 5: Audit and fix `pages/dashboard/ClassExamsPage.tsx`**

Open the file. Apply the same checks as Step 1.

- [ ] **Step 6: Verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/student
npm run lint --workspace=apps/student
```
Expected: both complete with no errors.

- [ ] **Step 7: Commit**

```bash
git add frontend/apps/student/src/pages/ExamsPage.tsx \
        frontend/apps/student/src/pages/ExamRunnerPage.tsx \
        frontend/apps/student/src/pages/CertificatePage.tsx \
        frontend/apps/student/src/pages/dashboard/ExamsPage.tsx \
        frontend/apps/student/src/pages/dashboard/ClassExamsPage.tsx
git commit -m "Make student exam and certificate pages mobile-first"
```

---

### Task 6: Attendance, routine, leave, holidays, results

**Files:**
- Modify: `frontend/apps/student/src/pages/dashboard/AttendancePage.tsx`
- Modify: `frontend/apps/student/src/pages/dashboard/ClassRoutinePage.tsx`
- Modify: `frontend/apps/student/src/pages/dashboard/LeaveApplicationPage.tsx`
- Modify: `frontend/apps/student/src/pages/dashboard/HolidayCalendarPage.tsx`
- Modify: `frontend/apps/student/src/pages/dashboard/ResultsPage.tsx`

**Interfaces:**
- Consumes: `StudentAppShell` and `pages/dashboard/components/{DatePickerField,Pagination,SearchableSelect}.tsx` from Task 1 where used for filters/paging.
- Produces: nothing other tasks depend on.

- [ ] **Step 1: Audit and fix `pages/dashboard/AttendancePage.tsx`**

Open the file. This likely renders a calendar-style or table-style monthly attendance view. Check: a calendar grid of up to 7 columns/31 cells either shrinks its per-cell padding/text to fit 320px or scrolls horizontally in its own container rather than overflowing the page; any month-switcher controls are 44px tap targets. Fix violations found.

- [ ] **Step 2: Audit and fix `pages/dashboard/ClassRoutinePage.tsx`**

Open the file. A class routine/timetable is usually a grid (days × periods) — the classic case that breaks on mobile. Check: does it wrap the whole page in `overflow-x-auto` so the grid can scroll horizontally without breaking page layout, or does it restructure to a per-day stacked list below `sm`? Either satisfies the checklist; fix if the grid currently overflows the page body instead of scrolling in its own container.

- [ ] **Step 3: Audit and fix `pages/dashboard/LeaveApplicationPage.tsx`**

Open the file. Check: the leave-application form stacks fields vertically, date pickers are full-width, and the list of past applications (if shown) is single-column with legible status badges. Fix violations found.

- [ ] **Step 4: Audit and fix `pages/dashboard/HolidayCalendarPage.tsx`**

Open the file. Apply the same calendar-grid check as Step 1/2 (overflow-x-auto or restructure, never page-level overflow). Fix violations found.

- [ ] **Step 5: Audit and fix `pages/dashboard/ResultsPage.tsx`**

Open the file. Results are commonly tabular (subject × marks). Check: the table either scrolls in its own `overflow-x-auto` container or collapses to a stacked card-per-subject layout below `sm`. Fix violations found.

- [ ] **Step 6: Verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/student
npm run lint --workspace=apps/student
```
Expected: both complete with no errors.

- [ ] **Step 7: Commit**

```bash
git add frontend/apps/student/src/pages/dashboard/AttendancePage.tsx \
        frontend/apps/student/src/pages/dashboard/ClassRoutinePage.tsx \
        frontend/apps/student/src/pages/dashboard/LeaveApplicationPage.tsx \
        frontend/apps/student/src/pages/dashboard/HolidayCalendarPage.tsx \
        frontend/apps/student/src/pages/dashboard/ResultsPage.tsx
git commit -m "Make student attendance/routine/leave/holidays/results pages mobile-first"
```

---

### Task 7: Whole-portal review and browser verification

**Files:**
- No new file changes expected; this task reviews the cumulative diff from Tasks 1–6 and fixes anything the per-batch passes missed (cross-page inconsistencies are only visible once everything is viewed together).

**Interfaces:**
- Consumes: the full set of files from Tasks 1–6.
- Produces: nothing — this is the program's quality gate before moving to the Teacher Portal sub-project.

- [ ] **Step 1: Review the full diff since the sub-project started**

Run:
```bash
git log --oneline <commit-before-task-1>..HEAD
git diff <commit-before-task-1>..HEAD -- frontend/apps/student frontend/packages/ui
```
Read every changed file as a whole (not just the diff hunks) and re-check each against the 8-item checklist in the Global Constraints section, with special attention to consistency: are similar elements (e.g. every "add/stacked-field form," every "table," every "list of cards") fixed the same way across pages, not six different ad-hoc solutions to the same problem?

- [ ] **Step 2: Start the dev server and verify in a real browser**

Run:
```bash
cd frontend
npm run dev:student
```
Open the app and resize the browser (or use device emulation) to check at minimum: 375px (phone), 768px (tablet), and 1280px (desktop) widths. Walk through one representative page from each task — the login page, the dashboard home, a book/material list, the exam runner (most important — actually start a practice/sample exam if one is available), and the attendance or results page. Confirm no horizontal page scroll, no clipped/overlapping content, and all primary actions are reachable and tappable at 375px.

- [ ] **Step 3: Fix any issues found**

If Step 1 or Step 2 surfaced a problem, fix it directly in the relevant file(s) now.

- [ ] **Step 4: Final verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/student
npm run lint --workspace=apps/student
```
Expected: both complete with no errors.

- [ ] **Step 5: Commit (only if Step 3 produced changes)**

```bash
git add -A frontend/apps/student frontend/packages/ui
git commit -m "Fix cross-page mobile-first issues found in whole-portal review"
```

- [ ] **Step 6: Mark the Student Portal sub-project done**

Update `docs/superpowers/specs/2026-11-30-mobile-first-responsive-design.md`'s Student Portal section with a one-line "Status: complete" note, then start the Teacher Portal sub-project (new spec section + new plan) next.
