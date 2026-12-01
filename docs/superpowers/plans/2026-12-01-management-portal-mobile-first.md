# Management Portal Mobile-First Retrofit Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Bring every Management Portal page and shared component up to the same mobile-first responsive standard already applied to the Student and Teacher Portals, with no change to visual branding or business logic.

**Architecture:** CSS/layout-only retrofit of existing React + Tailwind components — no new functionality, no new components, no API changes. Tailwind's mobile-first convention applies throughout: the unprefixed class is the mobile layout; `sm:`/`md:`/`lg:` widen it. This portal is structured around two high-leverage shared files (`styles.ts`, `GeoCrudTable.tsx`) fixed first in Task 1, so every later task inherits a correct button/table/modal baseline.

**Tech Stack:** React 19, TypeScript, Tailwind CSS v4, Vite, react-router-dom v7, `recharts` (dashboard chart), `@tiptap/*` + `dompurify` (rich text — same as the Teacher Portal's `RichTextEditor`). Workspace: `frontend/apps/management` (consumes `@ttla/ui`, `@ttla/auth`, `@ttla/i18n`, `@ttla/api-client` from `frontend/packages/*`).

**Spec:** `docs/superpowers/specs/2026-11-30-mobile-first-responsive-design.md` (Management Portal sub-project section)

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
- **No business logic changes.** Do not touch data fetching, state, validation, chart configuration (`recharts`), rich-text editor configuration, or API calls in any file — if a file needs no layout changes, leave it untouched.
- **No new npm dependencies.**
- **Verify with:** `cd frontend && npm run build --workspace=apps/management` (type-check + build) and `npm run lint` (plain — run from `frontend/`; it's oxlint scanning the whole monorepo. `npm run lint --workspace=apps/management` does NOT exist in this repo, confirmed in both prior sub-projects) must both stay clean after every task.
- **i18n:** Do not add new user-visible strings. If a fix needs new markup with text (it shouldn't), existing `t['...']` keys from `@ttla/i18n` must be reused — never hardcode new copy.
- **Page padding — this app is DIFFERENT from Student/Teacher, do not blindly copy their fix:** `DashboardLayout` (this app's shell, defined inline in `App.tsx`) passes no `mainClassName` to `@ttla/ui`'s `AppShell`, so the shell's own default `p-4 lg:p-6` applies. Unlike the Teacher Portal, pages here do NOT additionally add their own `px-4 py-6`-style padding (confirmed by inspection of `DashboardPage.tsx` and `TeachersPage.tsx` before this plan was written) — so there is currently only ONE layer of padding, which is correct. Do not add page-level padding to "fix" this — that would recreate the Teacher Portal's double-padding bug in the opposite direction. If a task finds a page that already has its own padding wrapper (check before assuming none do), flag it in the report rather than guessing whether to remove it.
- **Known precedents from the Student and Teacher Portal sub-projects — apply from the start, don't wait for a reviewer to flag them:**
  - A literal `grid-cols-N` (N>1) at the unprefixed breakpoint, or a multi-column flex row, is a Constraint #2 violation even if width math happens not to overflow — fix to an explicit single-column base, restoring the wider pattern only at `sm:`/`md:`/`lg:`.
  - Icon-only buttons with ZERO size classes (not just "too small" — often literally no height/width/padding at all) have been the single most common defect across both prior sub-projects. Audit every `<button>` and clickable icon individually.
  - A button fixed to `h-11 w-11`/`min-h-11 min-w-11` sitting in a non-wrapping flex row next to other content (especially a `flex-1` text span of variable length) needs `shrink-0`, or it can still compress below 44px under flexbox's default shrink. Prefer `min-h-11 min-w-11` (a hard floor) over `h-11 w-11` (a compressible size) for icon buttons in tight rows; add `shrink-0` either way if the row doesn't wrap.
  - If you hide content on mobile to solve a space problem, the hide condition must be relative to the data's own length (e.g. `Math.max(0, arr.length - N)`), never a hardcoded absolute index compared against a variable-length array — that exact bug was a Critical, user-visible production bug in the Student Portal.
  - Apply the 44px tap-target floor unconditionally (not `sm:`-scoped) — matches both prior sub-projects' choice.
  - A short, independent 2-button pair (e.g. a modal footer's Cancel/Save, or a delete-confirmation's No/Yes) does not need forced single-column stacking if their combined width plus gap genuinely fits the narrowest container (320px viewport minus all enclosing padding) — verify the arithmetic and state it in your report; this does NOT extend to 3+ buttons or to a button beside an unpredictable-width sibling (see the `shrink-0` point above).
  - If any popover/panel has a hardcoded pixel width that could overflow a 320px viewport, clamp it with `w-[min(Nrem,calc(100vw-2rem))]`.
  - `components/DatePickerField.tsx` in THIS app is the ORIGINAL that the Student and Teacher Portals' own copies were duplicated from — it has the exact same gaps they did before their own fixes (under-sized month/year-select, day-cell, Clear/Today-button tap targets, and a popover that may clip when not the leftmost field in a row). Apply the now-twice-proven fix pattern directly.
  - Check for root-level `overflow-x-hidden` on any page, which would make Constraint #1 unfalsifiable by browser observation.

---

### Task 1: Foundation — `styles.ts` + `GeoCrudTable.tsx` + `SearchableSelect.tsx` (highest leverage, fix first and carefully)

**Files:**
- Modify: `frontend/apps/management/src/components/styles.ts`
- Modify: `frontend/apps/management/src/components/GeoCrudTable.tsx`
- Modify: `frontend/apps/management/src/components/SearchableSelect.tsx`

**Interfaces:**
- Consumes: nothing new — these are shared/leaf files already imported across the app; their existing exported signatures (constants from `styles.ts`, the `GeoCrudTableProps<T>`/`GeoColumn<T>`/`GeoFilters`/`GeoParentFilter` types and the `toSinglePage`/`GeoField` exports from `GeoCrudTable.tsx`, `SearchableSelect`'s own props) must not change.
- Produces: nothing new — `buttonPrimary`/`buttonNeutral`/`inputClass` from `styles.ts` are consumed directly by ~20 files and indirectly by every `GeoCrudTable` consumer (32 pages); `GeoCrudTable` itself is consumed by those same 32 pages. Fixing these three files first means Tasks 2-12 inherit a correct button/table/modal/select baseline instead of each re-fixing the same primitives.

This task is pure audit-and-fix: open each file, check it against the Global Constraints checklist (plus the known precedents), fix any violation, move on. Because of this task's outsized leverage, be especially careful not to change anything beyond className strings — a mistake here propagates everywhere.

- [ ] **Step 1: Audit and fix `components/styles.ts`**

Open the file. It exports `inputClass` (already `h-11` — confirmed compliant, no change), `buttonBase` (`cursor-pointer rounded-md px-4 py-2 text-sm font-medium transition-colors duration-150` — height math: `py-2` (8px×2=16px) + `text-sm` line-height (~20px) = 36px, under the 44px floor), `buttonNeutral` and `buttonPrimary` (both built from `buttonBase`). Fix `buttonBase` to guarantee a 44px floor — add `inline-flex min-h-11 items-center justify-center` to it (this makes every button built from it a flex container that centers its own content and never shrinks below 44px tall, regardless of text length or icon presence). Do not change `buttonNeutral`'s or `buttonPrimary`'s own additional classes (border/background/hover/disabled colors) — only `buttonBase` needs editing, and the other two inherit the fix automatically via template-string composition. After this edit, re-read a file that uses `buttonPrimary` with an icon + text (e.g. `GeoCrudTable.tsx`'s "Add New" button, which already has its own `inline-flex items-center gap-1.5` layered on top) to confirm no conflicting/duplicate `inline-flex`/`items-center` causes a visual problem — Tailwind classes are idempotent when repeated, so this should be safe, but verify by reading the actual composed className in context.

- [ ] **Step 2: Audit and fix `components/GeoCrudTable.tsx`**

Open the file. Known issues to fix (confirmed by inspection while writing this plan — verify the exact current line numbers/classes yourself, they may have shifted):
- `pageButtonBase` (used by every pagination prev/next/number button): `flex h-[31px] w-[31px] cursor-pointer items-center justify-center rounded-md border border-gray-100 text-sm transition-colors duration-150` — 31×31px, under the 44px floor. Change to `h-11 w-11`.
- The `<ol>` wrapping the pagination buttons (`flex items-center gap-[3px]`): with up to ~11 controls (prev + up to 7 page numbers/ellipses + next) at 44px each, this cannot fit in a 320px viewport on one line. Change to `flex flex-wrap items-center justify-center gap-1.5` (matching the exact fix already proven on the Student Portal's own near-identical `Pagination.tsx`).
- The three action icon buttons in each table row (view/edit/delete — `className="cursor-pointer leading-none text-gray-500 ..."` etc., no size classes at all): add `inline-flex h-11 w-11 shrink-0 items-center justify-center` to each (the `shrink-0` matters here — these sit in a `flex items-center gap-[9px]` row inside a table cell, and while a `<td>` doesn't itself compress the way a flex row does, the inner `div` wrapping the three buttons is a flex row and should not risk compression if a `rowActions` prop ever renders beside them).
- The two modal close "×" buttons (create/edit form modal, view-details modal — `className="cursor-pointer text-xl leading-none text-gray-400 ..."`, no size classes): add `flex min-h-11 min-w-11 items-center justify-center` to each.
- The delete-confirmation modal's No/Yes button pair (`flex justify-center gap-3`): verify the width math at a 320px viewport (modal is `max-w-sm`, backdrop has `p-5`) — if it genuinely fits with margin, this is the accepted short-button-pair exception and needs no stacking, just document the arithmetic in your report; if it's tight, add `flex-wrap` as a zero-cost safety net (same treatment used for several button pairs in the Teacher Portal).
- The create/edit form modal's footer (Cancel/Save, `flex justify-end gap-3`): same check as above.
- Everything else — the filter row (`flex flex-wrap items-center gap-3`, search input `flex-1`, each `SearchableSelect` wrapper already `w-full sm:w-56`), the table's `overflow-x-auto` wrapper, the "Add New" button (inherits the Step 1 fix via `buttonPrimary`) — is already confirmed mobile-first compliant; do not change it.

- [ ] **Step 3: Audit and fix `components/SearchableSelect.tsx`**

Open the file. This is almost certainly structurally similar to the Student Portal's `pages/dashboard/components/SearchableSelect.tsx` (already fixed there) — check for the same class of issues: is the trigger button `w-full` (not fixed-width)? Does the options dropdown panel stay within the viewport at 320px (no fixed pixel width wider than its trigger)? Are the trigger and each option row at least 44px tall? Is there a nested search `<input>` inside the dropdown panel, and if so, is it also ≥44px tall (the Student Portal's equivalent had exactly this miss — a nested `h-9` search input inside an otherwise-compliant file)? Fix any violations found.

- [ ] **Step 4: Verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/management
npm run lint
```
Expected: both complete with no errors (pre-existing warnings elsewhere in the monorepo are fine; confirm none are new in the 3 files you touched).

- [ ] **Step 5: Commit**

```bash
git add frontend/apps/management/src/components/styles.ts \
        frontend/apps/management/src/components/GeoCrudTable.tsx \
        frontend/apps/management/src/components/SearchableSelect.tsx
git commit -m "Make management portal styles, GeoCrudTable, and SearchableSelect mobile-first"
```

---

### Task 2: Foundation — remaining input/UI primitives

**Files:**
- Modify: `frontend/apps/management/src/components/DatePickerField.tsx`
- Modify: `frontend/apps/management/src/components/DateTimePickerField.tsx`
- Modify: `frontend/apps/management/src/components/FileDropzone.tsx`
- Modify: `frontend/apps/management/src/components/PrintModal.tsx`
- Modify: `frontend/apps/management/src/components/RichTextEditor.tsx`
- Modify: `frontend/apps/management/src/components/Toast.tsx`

**Interfaces:**
- Consumes: `inputClass` from `styles.ts` (Task 1, already fixed).
- Produces: nothing new — consumed by pages in later tasks.

- [ ] **Step 1: Audit and fix `components/DatePickerField.tsx`**

Open the file. This is the ORIGINAL both the Student and Teacher Portals' `DatePickerField.tsx` were duplicated from (confirmed: it imports `inputClass` from this app's own `styles.ts` directly). Apply the now-twice-proven fix pattern:
- Chevron (prev/next month) buttons → `flex min-h-11 min-w-11 items-center justify-center`.
- Month `<select>` → `min-h-11` (keep its existing `flex-1` width).
- Year `<select>` → `min-h-11`, and narrow its width if needed (check the current width value — in both other apps this ended up `w-16`, 64px) so the month select retains enough room; do the arithmetic for THIS file's own panel/padding/gap values, don't blindly copy another app's number.
- Day-cell `<button>`s in the calendar grid → `h-11` (height only; 44px width is geometrically impossible in a 7-column grid inside a narrow popover — don't force it).
- "Clear"/"Today" buttons → `min-h-11`.
- The popover panel itself: if it has a hardcoded pixel width (e.g. `w-72`/`w-[21rem]`), clamp it to `w-[min(18rem,calc(100vw-2rem))]` (or whatever its actual current width implies — compute the right clamp value from its own class, don't assume 18rem).
- Check whether this component is ever rendered in a side-by-side multi-field row anywhere in this app (grep its usages) — if so, port the `panelAlign` position-aware anchoring fix (measure the trigger's position via `getBoundingClientRect()`, switch between `left-0`/`right-0`) from either other app's already-fixed version; if it's always used standalone or the only multi-field case already stacks below `sm:`, the simpler viewport-width clamp alone is sufficient — check the actual usage before deciding, don't add unneeded complexity.

- [ ] **Step 2: Audit and fix `components/DateTimePickerField.tsx`**

Open the file. Audit fresh against the full checklist: is the paired time `<input type="time">` (if one exists, composed alongside a `DatePickerField`) a fixed pixel width (e.g. `w-32`) inside a non-stacking row? If so and the row doesn't already stack below `sm:`, apply the "stack below `sm:`, side-by-side at `sm:` and up" pattern already proven in both other apps: outer row → `flex flex-col gap-2 sm:flex-row`, date trigger wrapper → `w-full sm:flex-1`, time input → `w-full sm:w-32` (or whatever its actual current width is). Check its real call site(s) first — don't assume the shape without reading at least one consumer.

- [ ] **Step 3: Audit and fix `components/FileDropzone.tsx`**

Open the file. Check: is the click/drag area (and any "selected file" display state) at least 44px tall, full-width (`w-full` or naturally stretching via its flex-column parent, not a fixed pixel width), and does any remove/clear button inside it meet the 44px floor? Fix violations found.

- [ ] **Step 4: Audit and fix `components/PrintModal.tsx`**

Open the file. This is presumably a generic modal wrapper used for print-preview flows (check its actual props/usage first). Check: is the modal's content box full-width-with-safe-margins on mobile (not a fixed desktop pixel width wider than ~360px — checklist #6)? Are any close/print/cancel buttons inside it at least 44px? Fix violations found, being careful not to touch any print-specific CSS (`@page`, `print:` classes) beyond what's needed for on-screen tap-target/width fixes.

- [ ] **Step 5: Audit and fix `components/RichTextEditor.tsx`**

Open the file. Same component family as the Teacher Portal's already-fixed `RichTextEditor.tsx` (Tiptap-based) — apply the same fix shape: toolbar buttons get `min-h-11 min-w-11` (or `h-11 w-11` if already a fixed-size icon button elsewhere in this file's own convention), the toolbar container gets `flex-wrap` if it doesn't already have it, and the editable content area stays `w-full` with no fixed pixel width. Do NOT touch editor configuration (`useEditor`, extensions, `onUpdate`, sanitization) — layout/toolbar only.

- [ ] **Step 6: Audit and fix `components/Toast.tsx`**

Open the file. Same component family as the Teacher Portal's already-fixed `Toast.tsx` — check whether it's anchored with no width safety margin (e.g. `fixed top-4 right-4` with no `left-4`/`max-w` at mobile) and apply the same fix if so: stretch to near-full-width with safe margins below `sm:`, restore the original right-anchored content-width behavior at `sm:` and up. If it already has this (check first, don't assume it needs the identical fix), document "no change needed."

- [ ] **Step 7: Verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/management
npm run lint
```
Expected: both complete with no errors.

- [ ] **Step 8: Commit**

```bash
git add frontend/apps/management/src/components/DatePickerField.tsx \
        frontend/apps/management/src/components/DateTimePickerField.tsx \
        frontend/apps/management/src/components/FileDropzone.tsx \
        frontend/apps/management/src/components/PrintModal.tsx \
        frontend/apps/management/src/components/RichTextEditor.tsx \
        frontend/apps/management/src/components/Toast.tsx
git commit -m "Make management portal input/UI primitives mobile-first"
```

---

### Task 3: Foundation — print views & teacher-training widgets

**Files:**
- Modify: `frontend/apps/management/src/components/StudentPrintViews.tsx`
- Modify: `frontend/apps/management/src/components/TeacherPrintViews.tsx`
- Modify: `frontend/apps/management/src/components/TeacherTrainingExamTab.tsx`
- Modify: `frontend/apps/management/src/components/TeacherTrainingProgressTab.tsx`
- Modify: `frontend/apps/management/src/components/TeacherTrainingVideosTab.tsx`

**Interfaces:**
- Consumes: `PrintModal`/`Toast`/`FileDropzone` (Task 2) wherever used.
- Produces: nothing new — consumed by `StudentDetailPage`/`TeacherDetailPage` (print views) and `TeacherTrainingCourseDetailPage` (the three tab components) in later tasks.

- [ ] **Step 1: Audit and fix `components/StudentPrintViews.tsx`**

Open the file. These are presumably printable report layouts (ID cards, marksheets, or similar — check the actual content). Check: is any on-screen preview of this content (as opposed to purely `@page`-scoped print output) safe at 320px width (no fixed pixel widths, no horizontal overflow)? If this component ONLY ever renders inside an actual print context with no on-screen preview, note that and leave its internal fixed-width print layout untouched (print output has its own physical-page width, not a mobile-viewport concern) — check how/where it's rendered before deciding which case applies.

- [ ] **Step 2: Audit and fix `components/TeacherPrintViews.tsx`**

Same approach as Step 1, for this file.

- [ ] **Step 3: Audit and fix `components/TeacherTrainingExamTab.tsx`**

Open the file. This is a management-side admin view (configuring/reviewing a teacher-training course's exam), not the teacher-facing exam-taking UI — so there is no "no logic changes" stakes concern here comparable to the Student/Teacher Portals' exam runners, but still apply all 8 checklist items: any form fields stack and are `w-full`, any list/table of questions is single-column or wrapped in `overflow-x-auto`, every button meets 44px, any modal is width-safe. Fix violations found.

- [ ] **Step 4: Audit and fix `components/TeacherTrainingProgressTab.tsx`**

Open the file. Likely a progress table/summary (teachers' completion status for a training course) — apply the same checks as Step 3: table overflow handling, tap targets, grid/flex single-column defaults.

- [ ] **Step 5: Audit and fix `components/TeacherTrainingVideosTab.tsx`**

Open the file. Likely a video list/upload management view (admin side of what the Teacher Portal's `MyTrainingCoursesPage`/`TrainingCourseDetailPage` consume) — check for an upload form (fields stack, file input via `FileDropzone` already fixed in Task 2), a video list (single-column or table), and action buttons (44px). Fix violations found.

- [ ] **Step 6: Verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/management
npm run lint
```
Expected: both complete with no errors.

- [ ] **Step 7: Commit**

```bash
git add frontend/apps/management/src/components/StudentPrintViews.tsx \
        frontend/apps/management/src/components/TeacherPrintViews.tsx \
        frontend/apps/management/src/components/TeacherTrainingExamTab.tsx \
        frontend/apps/management/src/components/TeacherTrainingProgressTab.tsx \
        frontend/apps/management/src/components/TeacherTrainingVideosTab.tsx
git commit -m "Make management portal print views and teacher-training tabs mobile-first"
```

---

### Task 4: Batch G1 — Geo & schools

**Files:**
- Modify: `frontend/apps/management/src/pages/DivisionsPage.tsx`
- Modify: `frontend/apps/management/src/pages/DistrictsPage.tsx`
- Modify: `frontend/apps/management/src/pages/UpazilasPage.tsx`
- Modify: `frontend/apps/management/src/pages/SchoolsPage.tsx`
- Modify: `frontend/apps/management/src/pages/SchoolDetailPage.tsx`

**Interfaces:**
- Consumes: `GeoCrudTable` (Task 1, already fixed — covers table/pagination/modal mechanics for all 5 of these pages).
- Produces: nothing other tasks depend on.

Every file in this batch renders `GeoCrudTable` for its primary content — Task 1 already fixed the table, pagination, and the built-in add/edit/delete/view modals. Your job is NOT to re-fix those; it's to audit what each page adds AROUND `GeoCrudTable`: its `columns` render functions (any fixed-width cell content, truncated text?), its `renderFields` callback (the add/edit form's own field layout — do fields stack one-per-row? are inputs `w-full`?), any custom `rowActions`, and anything the page renders outside the `<GeoCrudTable>` call entirely (a page header, a breadcrumb, a side panel — `SchoolDetailPage.tsx` in particular may have more page-specific content than a simple list page, since "detail" pages often show tabs/sections beyond one table).

- [ ] **Step 1: Audit `pages/DivisionsPage.tsx`**

Open the file. Check its `columns` array for anything that would overflow or truncate information at a narrow table width (though the table is already in `GeoCrudTable`'s `overflow-x-auto`, so this is a legibility/UX check, not a hard overflow risk). Check its `renderFields` (if present) for the add/edit modal: do form fields stack single-column with `w-full` inputs? Fix any violations found; if the page is just `<GeoCrudTable columns={...} fetchPage={...} .../>` with simple fields and no other content, document "no change needed" once confirmed.

- [ ] **Step 2: Audit `pages/DistrictsPage.tsx`**

Same approach as Step 1.

- [ ] **Step 3: Audit `pages/UpazilasPage.tsx`**

Same approach as Step 1.

- [ ] **Step 4: Audit `pages/SchoolsPage.tsx`**

Same approach as Step 1. This page likely has more filter fields (division/district/upazila cascading filters via `parentFilter`/`secondaryFilter`/etc.) — confirm these are passed through to `GeoCrudTable`'s own filter row (already fixed in Task 1) rather than the page rendering its own separate filter UI; if the page does render its own additional filter controls outside `GeoCrudTable`, audit those against the full checklist.

- [ ] **Step 5: Audit `pages/SchoolDetailPage.tsx`**

Open the file carefully — a "detail" page is more likely than a simple list page to have its own substantial layout (tabs, info cards, nested tables/lists) beyond a single `GeoCrudTable` call. Audit the whole file against the full 8-item checklist, not just assuming it's GeoCrudTable-only. Check for any grid/flex rows at the unprefixed breakpoint, any icon buttons with zero sizing, any fixed-width content.

- [ ] **Step 6: Verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/management
npm run lint
```
Expected: both complete with no errors.

- [ ] **Step 7: Commit**

```bash
git add frontend/apps/management/src/pages/DivisionsPage.tsx \
        frontend/apps/management/src/pages/DistrictsPage.tsx \
        frontend/apps/management/src/pages/UpazilasPage.tsx \
        frontend/apps/management/src/pages/SchoolsPage.tsx \
        frontend/apps/management/src/pages/SchoolDetailPage.tsx
git commit -m "Make management portal geo and school pages mobile-first"
```

---

### Task 5: Batch G2 — School structure

**Files:**
- Modify: `frontend/apps/management/src/pages/ClassesPage.tsx`
- Modify: `frontend/apps/management/src/pages/ClassVersionsPage.tsx`
- Modify: `frontend/apps/management/src/pages/SectionsPage.tsx`
- Modify: `frontend/apps/management/src/pages/ShiftsPage.tsx`
- Modify: `frontend/apps/management/src/pages/SubjectsPage.tsx`
- Modify: `frontend/apps/management/src/pages/AcademicYearsPage.tsx`

**Interfaces:**
- Consumes: `GeoCrudTable` (Task 1, already fixed).
- Produces: nothing other tasks depend on.

Same approach as Task 4 for all 6 files: each renders `GeoCrudTable` as its primary content — audit `columns`, `renderFields`, any custom `rowActions`, and anything rendered outside the `<GeoCrudTable>` call. Apply the full checklist to whatever each page adds beyond the already-fixed shared component.

- [ ] **Step 1: Audit `pages/ClassesPage.tsx`**
- [ ] **Step 2: Audit `pages/ClassVersionsPage.tsx`**
- [ ] **Step 3: Audit `pages/SectionsPage.tsx`**
- [ ] **Step 4: Audit `pages/ShiftsPage.tsx`**
- [ ] **Step 5: Audit `pages/SubjectsPage.tsx`**
- [ ] **Step 6: Audit `pages/AcademicYearsPage.tsx`**

For each: open the file, check `columns`/`renderFields`/any extra content against the full 8-item checklist, fix violations, or document "no change needed" once genuinely confirmed (not assumed).

- [ ] **Step 7: Verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/management
npm run lint
```
Expected: both complete with no errors.

- [ ] **Step 8: Commit**

```bash
git add frontend/apps/management/src/pages/ClassesPage.tsx \
        frontend/apps/management/src/pages/ClassVersionsPage.tsx \
        frontend/apps/management/src/pages/SectionsPage.tsx \
        frontend/apps/management/src/pages/ShiftsPage.tsx \
        frontend/apps/management/src/pages/SubjectsPage.tsx \
        frontend/apps/management/src/pages/AcademicYearsPage.tsx
git commit -m "Make management portal school structure pages mobile-first"
```

---

### Task 6: Batch G3 — Access & people

**Files:**
- Modify: `frontend/apps/management/src/pages/UsersPage.tsx`
- Modify: `frontend/apps/management/src/pages/RolesPage.tsx`
- Modify: `frontend/apps/management/src/pages/PermissionsPage.tsx`
- Modify: `frontend/apps/management/src/pages/TeachersPage.tsx`
- Modify: `frontend/apps/management/src/pages/TeacherDetailPage.tsx`
- Modify: `frontend/apps/management/src/pages/TeacherTrainingCoursesPage.tsx`

**Interfaces:**
- Consumes: `GeoCrudTable` (Task 1), `TeacherTrainingExamTab`/`TeacherTrainingProgressTab`/`TeacherTrainingVideosTab` (Task 3, if `TeacherTrainingCoursesPage` or a course-detail flow uses them — check).
- Produces: nothing other tasks depend on.

Same audit-around-GeoCrudTable approach as Tasks 4-5, with two files needing extra care:

- [ ] **Step 1: Audit `pages/UsersPage.tsx`**
- [ ] **Step 2: Audit `pages/RolesPage.tsx`**
- [ ] **Step 3: Audit `pages/PermissionsPage.tsx`**
- [ ] **Step 4: Audit `pages/TeachersPage.tsx`**

For each of the 4 above: audit `columns`/`renderFields`/extra content against the full checklist, same as prior batches.

- [ ] **Step 5: Audit `pages/TeacherDetailPage.tsx`**

Open the file carefully — like `SchoolDetailPage.tsx` in Task 4, a "detail" page likely has substantially more layout than a simple list (tabs, profile info, embedded sub-tables for attendance/leave/assignments, possibly `TeacherPrintViews` from Task 3). Audit the whole file against the full 8-item checklist.

- [ ] **Step 6: Audit `pages/TeacherTrainingCoursesPage.tsx`**

Open the file. Check whether this page uses `GeoCrudTable` for a simple course list, or has its own custom layout (course cards, a creation form) — audit accordingly against the full checklist. If it links to/embeds the Task 3 teacher-training tab components, confirm their already-fixed state covers what's rendered here.

- [ ] **Step 7: Verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/management
npm run lint
```
Expected: both complete with no errors.

- [ ] **Step 8: Commit**

```bash
git add frontend/apps/management/src/pages/UsersPage.tsx \
        frontend/apps/management/src/pages/RolesPage.tsx \
        frontend/apps/management/src/pages/PermissionsPage.tsx \
        frontend/apps/management/src/pages/TeachersPage.tsx \
        frontend/apps/management/src/pages/TeacherDetailPage.tsx \
        frontend/apps/management/src/pages/TeacherTrainingCoursesPage.tsx
git commit -m "Make management portal access and people pages mobile-first"
```

---

### Task 7: Batch G4 — Students & assignments

**Files:**
- Modify: `frontend/apps/management/src/pages/StudentsPage.tsx`
- Modify: `frontend/apps/management/src/pages/StudentDetailPage.tsx`
- Modify: `frontend/apps/management/src/pages/SubjectTeacherAssignmentsPage.tsx`
- Modify: `frontend/apps/management/src/pages/HolidaysPage.tsx`
- Modify: `frontend/apps/management/src/pages/KioskDevicesPage.tsx`

**Interfaces:**
- Consumes: `GeoCrudTable` (Task 1), `StudentPrintViews` (Task 3, if `StudentDetailPage` uses it — check).
- Produces: nothing other tasks depend on.

- [ ] **Step 1: Audit `pages/StudentsPage.tsx`**

Audit `columns`/`renderFields`/extra content against the full checklist (same approach as prior GeoCrudTable batches).

- [ ] **Step 2: Audit `pages/StudentDetailPage.tsx`**

Open the file carefully — like the other "detail" pages, likely has substantial layout beyond a simple list (profile info, possibly `StudentPrintViews` from Task 3, embedded sub-tables). Audit the whole file against the full 8-item checklist.

- [ ] **Step 3: Audit `pages/SubjectTeacherAssignmentsPage.tsx`**

Open the file. This likely involves a more complex assignment UI (matching teachers to subjects/sections) beyond a simple GeoCrudTable list — audit carefully for any grid/matrix layout that needs single-column-by-default treatment, and any assignment form fields that need to stack.

- [ ] **Step 4: Audit `pages/HolidaysPage.tsx`**

Audit `columns`/`renderFields`/extra content against the full checklist.

- [ ] **Step 5: Audit `pages/KioskDevicesPage.tsx`**

Audit `columns`/`renderFields`/extra content against the full checklist.

- [ ] **Step 6: Verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/management
npm run lint
```
Expected: both complete with no errors.

- [ ] **Step 7: Commit**

```bash
git add frontend/apps/management/src/pages/StudentsPage.tsx \
        frontend/apps/management/src/pages/StudentDetailPage.tsx \
        frontend/apps/management/src/pages/SubjectTeacherAssignmentsPage.tsx \
        frontend/apps/management/src/pages/HolidaysPage.tsx \
        frontend/apps/management/src/pages/KioskDevicesPage.tsx
git commit -m "Make management portal student and assignment pages mobile-first"
```

---

### Task 8: Batch G5 — Content

**Files:**
- Modify: `frontend/apps/management/src/pages/BooksPage.tsx`
- Modify: `frontend/apps/management/src/pages/ChaptersPage.tsx`
- Modify: `frontend/apps/management/src/pages/AllChaptersPage.tsx`
- Modify: `frontend/apps/management/src/pages/ClassVideosPage.tsx`

**Interfaces:**
- Consumes: `GeoCrudTable` (Task 1), `FileDropzone` (Task 2, if any of these have upload forms).
- Produces: nothing other tasks depend on.

- [ ] **Step 1: Audit `pages/BooksPage.tsx`**

Audit `columns`/`renderFields`/extra content against the full checklist. If there's a cover-image upload or display, check it's capped with `max-w-full` (checklist #7), not a fixed width wider than a narrow viewport.

- [ ] **Step 2: Audit `pages/ChaptersPage.tsx`**

Audit `columns`/`renderFields`/extra content against the full checklist.

- [ ] **Step 3: Audit `pages/AllChaptersPage.tsx`**

Open the file. Per this app's naming convention (cf. the Student Portal's own `AllChaptersPage` equivalent, if any) this may be a read-only cross-school/cross-class view rather than a standard GeoCrudTable CRUD page — check its actual structure before assuming. Audit against the full checklist regardless.

- [ ] **Step 4: Audit `pages/ClassVideosPage.tsx`**

Audit `columns`/`renderFields`/extra content against the full checklist. If there's a video upload form, check file-input/dropzone usage (Task 2's `FileDropzone`, if used) and any video-list display.

- [ ] **Step 5: Verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/management
npm run lint
```
Expected: both complete with no errors.

- [ ] **Step 6: Commit**

```bash
git add frontend/apps/management/src/pages/BooksPage.tsx \
        frontend/apps/management/src/pages/ChaptersPage.tsx \
        frontend/apps/management/src/pages/AllChaptersPage.tsx \
        frontend/apps/management/src/pages/ClassVideosPage.tsx
git commit -m "Make management portal content pages mobile-first"
```

---

### Task 9: Batch G6 — Exam config

**Files:**
- Modify: `frontend/apps/management/src/pages/ExamsPage.tsx`
- Modify: `frontend/apps/management/src/pages/ExamQuestionsPage.tsx`
- Modify: `frontend/apps/management/src/pages/AcademicQuestionsPage.tsx`
- Modify: `frontend/apps/management/src/pages/AcademicExamTermsPage.tsx`
- Modify: `frontend/apps/management/src/pages/AcademicGradeConfiguresPage.tsx`
- Modify: `frontend/apps/management/src/pages/AcademicSubjectMarkConfiguresPage.tsx`

**Interfaces:**
- Consumes: `GeoCrudTable` (Task 1).
- Produces: nothing other tasks depend on.

All 6 files are config-style admin pages for exam-related entities — same audit-around-GeoCrudTable approach as prior batches.

- [ ] **Step 1: Audit `pages/ExamsPage.tsx`**
- [ ] **Step 2: Audit `pages/ExamQuestionsPage.tsx`**

Open the file. If question text/options are shown or edited here, check any options list isn't a forced multi-column grid at the unprefixed breakpoint, and that text areas are `w-full`.

- [ ] **Step 3: Audit `pages/AcademicQuestionsPage.tsx`**

Same check as Step 2 if applicable.

- [ ] **Step 4: Audit `pages/AcademicExamTermsPage.tsx`**
- [ ] **Step 5: Audit `pages/AcademicGradeConfiguresPage.tsx`**
- [ ] **Step 6: Audit `pages/AcademicSubjectMarkConfiguresPage.tsx`**

For each: audit `columns`/`renderFields`/extra content against the full checklist.

- [ ] **Step 7: Verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/management
npm run lint
```
Expected: both complete with no errors.

- [ ] **Step 8: Commit**

```bash
git add frontend/apps/management/src/pages/ExamsPage.tsx \
        frontend/apps/management/src/pages/ExamQuestionsPage.tsx \
        frontend/apps/management/src/pages/AcademicQuestionsPage.tsx \
        frontend/apps/management/src/pages/AcademicExamTermsPage.tsx \
        frontend/apps/management/src/pages/AcademicGradeConfiguresPage.tsx \
        frontend/apps/management/src/pages/AcademicSubjectMarkConfiguresPage.tsx
git commit -m "Make management portal exam config pages mobile-first"
```

---

### Task 10: Batch S1 — Standalone pages A (login, dashboard, profile, results/exams admin)

**Files:**
- Modify: `frontend/apps/management/src/pages/ManagementLogin.tsx`
- Modify: `frontend/apps/management/src/pages/DashboardPage.tsx`
- Modify: `frontend/apps/management/src/pages/MyProfilePage.tsx`
- Modify: `frontend/apps/management/src/pages/RolePermissionsPage.tsx`
- Modify: `frontend/apps/management/src/pages/PublishResultsPage.tsx`
- Modify: `frontend/apps/management/src/pages/QuestionPapersPage.tsx`
- Modify: `frontend/apps/management/src/pages/PromoteStudentsPage.tsx`

**Interfaces:**
- Consumes: `styles.ts` (Task 1), `Toast` (Task 2) wherever used.
- Produces: nothing other tasks depend on.

None of these 7 files use `GeoCrudTable` — each needs a full fresh audit against the 8-item checklist, the same depth as every standalone-page batch in the Student and Teacher Portal sub-projects.

- [ ] **Step 1: Audit and fix `pages/ManagementLogin.tsx`**

Open the file. This is the only unauthenticated page in this portal. Check the login form: fields stack one per row, inputs `w-full`, submit button meets the 44px tap target, and the card/container doesn't force a fixed width wider than ~340px that would need horizontal scroll at 320px.

- [ ] **Step 2: Audit and fix `pages/DashboardPage.tsx`**

Open the file. This renders a `recharts` `<AreaChart>` inside a `<ResponsiveContainer>` — do NOT touch the chart's data/config (margins, data keys, colors) or the `ResponsiveContainer` itself (it's already designed to be width-responsive by definition). Check everything else: the gradient header's `flex flex-wrap items-start justify-between gap-3` row, any stat-tile grid (`grid-cols-1 ...` pattern, same as every other dashboard in this program), the holidays/recent-students card lists, and any interactive elements (links, buttons) for the 44px floor. Fix violations found.

- [ ] **Step 3: Audit and fix `pages/MyProfilePage.tsx`**

Open the file. Likely structurally similar to the already-fixed Student/Teacher Portal equivalents — check: do form fields stack with `w-full` inputs, does the Save button meet 44px, is there a page-level padding convention to check (per this app's Global Constraints note — confirm this page doesn't add its own padding wrapper; if AppShell's default `p-4 lg:p-6` already applies with no page override, that's correct, don't add one).

- [ ] **Step 4: Audit and fix `pages/RolePermissionsPage.tsx`**

Open the file. This almost certainly renders a roles × permissions matrix/grid (a classic dense-table case) — check it's wrapped in its own `overflow-x-auto` container so it scrolls horizontally in its own box rather than breaking the page (checklist #1), and that any checkbox/toggle cells meet a reasonable tap target given the matrix's inherent density (apply the same "height floor even if width can't be 44px in a dense grid" exception already used for `DatePickerField`'s day cells elsewhere in this program, if the matrix genuinely can't afford 44px-wide cells).

- [ ] **Step 5: Audit and fix `pages/PublishResultsPage.tsx`**

Open the file. Check any filter/selection form (fields stack, `w-full`), any results-preview table (`overflow-x-auto`), and the publish action button (44px). Fix violations found — do not touch the publish logic/API call itself.

- [ ] **Step 6: Audit and fix `pages/QuestionPapersPage.tsx`**

Open the file. Likely similar in shape to the Student/Teacher Portal's own question-paper pages (a list/table plus a print-preview flow via `PrintModal` from Task 2) — check the list/table overflow handling, print-preview modal width safety, and action buttons (44px, with `shrink-0` if in a tight row).

- [ ] **Step 7: Audit and fix `pages/PromoteStudentsPage.tsx`**

Open the file. Check any class/section selection form (fields stack, `w-full`), any student-list-to-promote display (single-column or `overflow-x-auto` table), and the promote action button (44px). Fix violations found — do not touch the promotion logic/API call itself.

- [ ] **Step 8: Verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/management
npm run lint
```
Expected: both complete with no errors.

- [ ] **Step 9: Commit**

```bash
git add frontend/apps/management/src/pages/ManagementLogin.tsx \
        frontend/apps/management/src/pages/DashboardPage.tsx \
        frontend/apps/management/src/pages/MyProfilePage.tsx \
        frontend/apps/management/src/pages/RolePermissionsPage.tsx \
        frontend/apps/management/src/pages/PublishResultsPage.tsx \
        frontend/apps/management/src/pages/QuestionPapersPage.tsx \
        frontend/apps/management/src/pages/PromoteStudentsPage.tsx
git commit -m "Make management portal login, dashboard, profile, and results/papers pages mobile-first"
```

---

### Task 11: Batch S2 — Standalone pages B (attendance reports, teacher leave/routine, training detail)

**Files:**
- Modify: `frontend/apps/management/src/pages/AttendanceReportPage.tsx`
- Modify: `frontend/apps/management/src/pages/TeacherAttendanceReportPage.tsx`
- Modify: `frontend/apps/management/src/pages/TeacherLeaveApplicationsPage.tsx`
- Modify: `frontend/apps/management/src/pages/TeachersOnLeavePage.tsx`
- Modify: `frontend/apps/management/src/pages/TeacherRoutinePage.tsx`
- Modify: `frontend/apps/management/src/pages/ManagementClassRoutinePage.tsx`
- Modify: `frontend/apps/management/src/pages/TeacherTrainingCourseDetailPage.tsx`

**Interfaces:**
- Consumes: `styles.ts` (Task 1), `TeacherTrainingExamTab`/`TeacherTrainingProgressTab`/`TeacherTrainingVideosTab` (Task 3, almost certainly used by `TeacherTrainingCourseDetailPage`).
- Produces: nothing other tasks depend on.

None of these 7 files use `GeoCrudTable` — full fresh audit against the 8-item checklist for each.

- [ ] **Step 1: Audit and fix `pages/AttendanceReportPage.tsx`**

Open the file. Likely a report view with filters + a summary/chart + a detail table — check filter controls stack/are `w-full`, the table is `overflow-x-auto`, and any Print button is 44px with the appropriate `print:px-0 print:py-0`-style reset if the page has its own padding wrapper (check first — per this app's Global Constraints note, it may not have one at all, relying on `AppShell`'s default, in which case there's nothing to reset).

- [ ] **Step 2: Audit and fix `pages/TeacherAttendanceReportPage.tsx`**

Same approach as Step 1.

- [ ] **Step 3: Audit and fix `pages/TeacherLeaveApplicationsPage.tsx`**

Open the file. This is the management-side review of teacher leave applications (distinct from the Teacher Portal's own `TeacherLeaveApplicationsPage`, which is the teacher's self-service submission page — this one is admin-facing). Check any filter controls, the applications list/table, approve/reject action buttons (44px, `shrink-0` if beside variable-length content), and any review modal (width-safe per checklist #6).

- [ ] **Step 4: Audit and fix `pages/TeachersOnLeavePage.tsx`**

Open the file. Likely a simple filtered list/table of currently-on-leave teachers — check table overflow handling and any filter controls.

- [ ] **Step 5: Audit and fix `pages/TeacherRoutinePage.tsx`**

Open the file. A teacher's routine/timetable is the classic days×periods grid case — check it's wrapped in its own `overflow-x-auto` container rather than overflowing the page body (checklist #1 explicitly allows this pattern for timetables, already used correctly in both prior sub-projects' equivalent pages).

- [ ] **Step 6: Audit and fix `pages/ManagementClassRoutinePage.tsx`**

Same timetable-grid check as Step 5 — this is the admin view of a class's routine (as opposed to a single teacher's), likely the same grid shape.

- [ ] **Step 7: Audit and fix `pages/TeacherTrainingCourseDetailPage.tsx`**

Open the file. This almost certainly has tabs (videos/exam/progress) rendering the Task 3 components (`TeacherTrainingVideosTab`/`TeacherTrainingExamTab`/`TeacherTrainingProgressTab`, already fixed) — check the tab-switcher UI itself (tap targets on tab buttons, 44px) and anything else on this page outside the tab bodies (a course header, publish/status controls).

- [ ] **Step 8: Verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/management
npm run lint
```
Expected: both complete with no errors.

- [ ] **Step 9: Commit**

```bash
git add frontend/apps/management/src/pages/AttendanceReportPage.tsx \
        frontend/apps/management/src/pages/TeacherAttendanceReportPage.tsx \
        frontend/apps/management/src/pages/TeacherLeaveApplicationsPage.tsx \
        frontend/apps/management/src/pages/TeachersOnLeavePage.tsx \
        frontend/apps/management/src/pages/TeacherRoutinePage.tsx \
        frontend/apps/management/src/pages/ManagementClassRoutinePage.tsx \
        frontend/apps/management/src/pages/TeacherTrainingCourseDetailPage.tsx
git commit -m "Make management portal attendance reports, teacher leave/routine, and training detail pages mobile-first"
```

---

### Task 12: Whole-portal review and browser verification

**Files:**
- No new file changes expected; this task reviews the cumulative diff from Tasks 1–11 and fixes anything the per-batch passes missed.

**Interfaces:**
- Consumes: the full set of files from Tasks 1–11.
- Produces: nothing — this is the program's quality gate before the entire 3-portal mobile-first program is complete.

- [ ] **Step 1: Review the full diff since the sub-project started**

Run:
```bash
git log --oneline <commit-before-task-1>..HEAD
git diff <commit-before-task-1>..HEAD -- frontend/apps/management
```
Read every changed file as a whole (not just diff hunks) and re-check each against the 8-item checklist plus the known precedents in Global Constraints, with special attention to: (a) whether Task 1's `styles.ts`/`GeoCrudTable.tsx` fixes genuinely cascaded correctly to every one of the 32 pages that consume them (spot-check at least 5-6 across different batches); (b) whether this app's "no page-level padding" pattern held consistently across all 46 pages, or whether any task accidentally added page padding that would now double up with `AppShell`'s default; (c) consistency of the tap-target-floor decision and the short-button-pair exception across all 11 implementation tasks; (d) whether any `h-11 w-11`-without-`shrink-0` instance slipped through in a tight flex row (the exact defect class the Teacher Portal's final review caught in `ClassExamsPage.tsx`); (e) whether the "detail" pages (`SchoolDetailPage`, `TeacherDetailPage`, `StudentDetailPage`) — flagged in their own tasks as likely having more custom layout than simple list pages — actually got the full-checklist scrutiny they needed, not just a cursory GeoCrudTable-adjacent check.

- [ ] **Step 2: Start the dev server and verify in a real browser**

Run:
```bash
cd frontend
npm run dev:management
```
Open the app and check at minimum 375px (phone), 768px (tablet), and 1280px (desktop) widths. Walk through one representative page from each task — login, dashboard, a simple GeoCrudTable list page (e.g. Divisions), a "detail" page (e.g. TeacherDetailPage), the role-permissions matrix, a timetable page, and the teacher-training course detail tabs. Confirm no horizontal page scroll, no clipped/overlapping content, and all primary actions are reachable and tappable at 375px. Note in your report if authenticated pages can't be reached (e.g. no working seeded credentials in the environment) — don't claim a check was done that wasn't.

- [ ] **Step 3: Fix any issues found**

If Step 1 or Step 2 surfaced a problem, fix it directly in the relevant file(s) now.

- [ ] **Step 4: Final verify**

Run:
```bash
cd frontend
npm run build --workspace=apps/management
npm run lint
```
Expected: both complete with no errors.

- [ ] **Step 5: Commit (only if Step 3 produced changes)**

```bash
git add -A frontend/apps/management
git commit -m "Fix cross-page mobile-first issues found in whole-portal review"
```

- [ ] **Step 6: Mark the Management Portal sub-project done, and the whole 3-portal program complete**

Update `docs/superpowers/specs/2026-11-30-mobile-first-responsive-design.md`'s Management Portal section with a one-line "Status: complete" note (matching the Student and Teacher Portal sections' format), and add a one-line note at the top of the spec that the full 3-portal mobile-first program is now complete.
