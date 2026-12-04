# Teacher Portal EN/BN Locale Toggle Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Give the Teacher Portal a working EN/BN language toggle, identical in behavior to the Student Portal's, defaulting to English, with every piece of UI text and bilingual database content following it.

**Architecture:** Port the Student Portal's proven `LocaleProvider`/`useLocale()` React Context pattern into `frontend/apps/teacher` as its own local copy (own `localStorage` key), then mechanically convert every page from a hardcoded module-level `const t = getCommonStrings('en')` to a per-component `useLocale()` call, and replace every hardcoded `x.bn_name ?? x.name` read with the shared `pickLocalized(locale, x.name, x.bn_name)` helper (already exists, unchanged).

**Tech Stack:** React 19, TypeScript, Vite, Tailwind — `frontend/apps/teacher` (React Context, no new dependencies).

**Spec:** `docs/superpowers/specs/2026-12-04-teacher-portal-locale-toggle-design.md`

## Global Constraints

Every task below edits files under `frontend/apps/teacher/src/`. Three conventions apply everywhere a file currently reads the module-level `t`:

- **Convention A (components):** A top-level `function Foo(...)` that is rendered as JSX (`<Foo />`) and reads `t[...]` directly gets its own `const { t, locale } = useLocale()` (or `const { t } = useLocale()` if it never reads bilingual database content) as the very first line of its body — independent of any other component in the same file. Do not thread `t`/`locale` down as props; every component calls the hook itself.
- **Convention B (custom hooks):** A top-level function whose name starts with `use` (e.g. `useSectionCascadeFilter`) and reads `t[...]` gets the same treatment — hooks may call other hooks.
- **Convention C (plain helper functions):** A top-level function that is neither a component nor a hook (e.g. `dayLabel`, `shiftLabel`, `typeLabel`) and reads `t[...]` CANNOT call `useLocale()` (not a component/hook). Instead, add a `t: CommonStrings` parameter as its **last** parameter, use that parameter instead of the module `t` inside the function body, and update every call site to pass the caller's own local `t`. Import `CommonStrings` as a type from `@ttla/i18n`.

A module-level `Record<X, string>` built from `t` (e.g. `STATUS_LABEL`) is **not** itself a component/hook, so it can't survive as a module constant once `t` is gone. If it's read by exactly one component, move the object literal inline into that component's body (rebuilt each render — these are tiny, this is not a perf concern, same reasoning `TeacherAppShell`'s `navItems` already needs). If it's read by more than one component in the same file, convert it to a Convention C helper function instead (e.g. `statusLabel(status, t)`), called from each consuming component with that component's own local `t`.

Import path for every page file (all directly under `src/pages/`): `import { useLocale } from '../lib/locale'`.

---

### Task 1: Locale provider infrastructure

**Files:**
- Create: `frontend/apps/teacher/src/lib/locale.tsx`
- Modify: `frontend/apps/teacher/src/App.tsx`

**Interfaces:**
- Produces: `useLocale(): { locale: Locale, setLocale: (locale: Locale) => void, t: CommonStrings }` and `LocaleProvider({ children }: { children: ReactNode })`, both exported from `../lib/locale` — every subsequent task imports these.

- [ ] **Step 1: Create the locale provider, ported from the Student Portal**

Create `frontend/apps/teacher/src/lib/locale.tsx`:

```tsx
import { createContext, useCallback, useContext, useMemo, useState, type ReactNode } from 'react'
import { getCommonStrings, type CommonStrings, type Locale } from '@ttla/i18n'

const LOCALE_STORAGE_KEY = 'ttla.teacherLocale'

function isLocale(value: string | null): value is Locale {
  return value === 'en' || value === 'bn'
}

function getStoredLocale(): Locale {
  const stored = localStorage.getItem(LOCALE_STORAGE_KEY)
  return isLocale(stored) ? stored : 'en'
}

function storeLocale(locale: Locale): void {
  localStorage.setItem(LOCALE_STORAGE_KEY, locale)
}

export interface LocaleContextValue {
  locale: Locale
  setLocale: (locale: Locale) => void
  t: CommonStrings
}

const LocaleContext = createContext<LocaleContextValue | null>(null)

export function LocaleProvider({ children }: { children: ReactNode }) {
  const [locale, setLocaleState] = useState<Locale>(() => getStoredLocale())

  const setLocale = useCallback((next: Locale) => {
    storeLocale(next)
    setLocaleState(next)
  }, [])

  const value = useMemo<LocaleContextValue>(
    () => ({ locale, setLocale, t: getCommonStrings(locale) }),
    [locale, setLocale],
  )

  return <LocaleContext.Provider value={value}>{children}</LocaleContext.Provider>
}

export function useLocale(): LocaleContextValue {
  const context = useContext(LocaleContext)
  if (!context) {
    throw new Error('useLocale must be used within a LocaleProvider')
  }
  return context
}
```

This is identical to `frontend/apps/student/src/lib/locale.tsx` except `LOCALE_STORAGE_KEY`, which is `'ttla.teacherLocale'` here (the student app uses `'ttla.studentLocale'`) so the two portals' stored preference never collide, even if served from the same browser profile.

- [ ] **Step 2: Wrap the app tree in `LocaleProvider`**

Read `frontend/apps/teacher/src/App.tsx` first (it currently wraps the tree in `<AuthProvider><BrowserRouter>...`). Add the import and wrap:

```tsx
import { LocaleProvider } from './lib/locale'
```

Wrap the existing `<AuthProvider>...</AuthProvider>` (the whole current return value of `App()`) in `<LocaleProvider>...</LocaleProvider>` as the new outermost element, matching `frontend/apps/student/src/App.tsx`'s own `<LocaleProvider><AuthProvider>...` ordering.

- [ ] **Step 3: Verify the build**

Run: `cd frontend && npm run build --workspace=apps/teacher`
Expected: Succeeds — `TeacherAppShell.tsx` and every page still use `getCommonStrings('en')` unchanged at this point, so nothing consumes `useLocale()` yet; this step only proves the new file and the `App.tsx` wrap compile cleanly.

- [ ] **Step 4: Commit**

```bash
git add frontend/apps/teacher/src/lib/locale.tsx frontend/apps/teacher/src/App.tsx
git commit -m "Add LocaleProvider/useLocale to the Teacher Portal"
```

---

### Task 2: `TeacherAppShell.tsx` — language switcher + wiring

**Files:**
- Modify: `frontend/apps/teacher/src/components/TeacherAppShell.tsx`
- Modify: `frontend/packages/i18n/src/common/en.json`
- Modify: `frontend/packages/i18n/src/common/bn.json`

**Interfaces:**
- Consumes: `useLocale()` from Task 1.
- Produces: the language switcher UI other tasks don't need to know about (self-contained in this one file).

- [ ] **Step 1: Add the new i18n key to both locale files**

In `frontend/packages/i18n/src/common/en.json`, add this entry near the other `teacher.nav.*` keys (e.g. next to `"teacher.nav.dashboard"`):

```json
  "teacher.nav.languageSwitcher": "Change language",
```

In `frontend/packages/i18n/src/common/bn.json`, add the matching entry at the same relative location:

```json
  "teacher.nav.languageSwitcher": "ভাষা পরিবর্তন করো",
```

- [ ] **Step 2: Read the current file, then rewrite it**

Read `frontend/apps/teacher/src/components/TeacherAppShell.tsx` in full first. Replace its entire contents with:

```tsx
import { useNavigate } from 'react-router-dom'
import { logout as apiLogout } from '@ttla/api-client'
import { useAuth } from '@ttla/auth'
import { AppShell, type SidebarItem } from '@ttla/ui'
import { useLocale } from '../lib/locale'
import type { Locale } from '@ttla/i18n'

function LanguageSwitcher({
  locale,
  setLocale,
  ariaLabel,
}: {
  locale: Locale
  setLocale: (locale: Locale) => void
  ariaLabel: string
}) {
  return (
    <div
      className="flex items-center overflow-hidden rounded-full border border-gray-200 text-xs font-semibold"
      role="group"
      aria-label={ariaLabel}
    >
      <button
        type="button"
        onClick={() => setLocale('bn')}
        aria-pressed={locale === 'bn'}
        className={`flex min-h-11 cursor-pointer items-center px-2.5 py-1 transition-colors ${
          locale === 'bn' ? 'bg-primary-500 text-white' : 'text-gray-600 hover:bg-primary-50'
        }`}
      >
        BN
      </button>
      <button
        type="button"
        onClick={() => setLocale('en')}
        aria-pressed={locale === 'en'}
        className={`flex min-h-11 cursor-pointer items-center px-2.5 py-1 transition-colors ${
          locale === 'en' ? 'bg-primary-500 text-white' : 'text-gray-600 hover:bg-primary-50'
        }`}
      >
        EN
      </button>
    </div>
  )
}

function formatRole(role: string): string {
  return role
    .split('_')
    .map((word) => word.charAt(0).toUpperCase() + word.slice(1))
    .join(' ')
}

export default function TeacherAppShell() {
  const { token, name, role, clearToken } = useAuth()
  const { t, locale, setLocale } = useLocale()
  const navigate = useNavigate()

  const navItems: SidebarItem[] = [
    { to: '/dashboard', label: t['teacher.nav.dashboard'], icon: 'dashboard', end: true },
    { to: '/class-routine', label: t['teacher.nav.classRoutine'], icon: 'calendar_month' },
    {
      label: t['teacher.nav.attendance'],
      icon: 'fact_check',
      children: [
        { to: '/attendance/take', label: t['teacher.attendance.tabTake'], icon: 'edit_calendar' },
        { to: '/attendance/list', label: t['teacher.attendance.tabList'], icon: 'list_alt' },
        { to: '/attendance/report', label: t['teacher.attendance.tabReport'], icon: 'summarize' },
      ],
    },
    { to: '/marks-entry', label: t['teacher.nav.marksEntry'], icon: 'edit_note' },
    { to: '/marksheets', label: t['teacher.nav.marksheets'], icon: 'description' },
    { to: '/class-materials', label: t['teacher.nav.classMaterials'], icon: 'folder_open' },
    { to: '/students', label: t['teacher.nav.students'], icon: 'groups' },
    { to: '/training', label: t['teacher.nav.training'], icon: 'school' },
    { to: '/student-leave', label: t['teacher.nav.leaveApplications'], icon: 'event_busy' },
    { to: '/teacher-leave', label: t['teacher.nav.teacherLeave'], icon: 'work_off' },
    { to: '/question-builder', label: t['teacher.nav.questionBuilder'], icon: 'quiz' },
    { to: '/my-question-papers', label: t['teacher.nav.myQuestionPapers'], icon: 'description' },
    { to: '/class-exams', label: t['teacher.nav.classExams'], icon: 'fact_check' },
    { to: '/holidays', label: t['teacher.nav.holidays'], icon: 'celebration' },
    { to: '/my-attendance', label: t['teacher.nav.myAttendance'], icon: 'badge' },
  ]

  // Revokes the token server-side before dropping it locally — same
  // reasoning as the student/management portals' own handleLogout: a
  // Sanctum token never expires on its own, so clearToken() alone would
  // leave it valid indefinitely.
  function handleLogout() {
    if (token) {
      apiLogout(token).catch(() => {})
    }
    clearToken()
    navigate('/', { replace: true })
  }

  return (
    <AppShell
      title={t['teacher.login.portalName']}
      navItems={navItems}
      logoSrc="/logo.webp"
      userName={name ?? undefined}
      userRole={role ? formatRole(role) : undefined}
      profileTo="/profile"
      profileLabel={t['teacher.nav.profile']}
      notificationsLabel={t['teacher.nav.notifications']}
      noNotificationsLabel={t['teacher.nav.noNotifications']}
      onLogout={handleLogout}
      logoutLabel={t['teacher.nav.logout']}
      mainClassName="flex-1"
      headerExtra={<LanguageSwitcher locale={locale} setLocale={setLocale} ariaLabel={t['teacher.nav.languageSwitcher']} />}
    />
  )
}
```

(This is the full original file with: the module-level `const t = getCommonStrings('en')` and `getCommonStrings` import removed; `navItems` moved inside the component body; `useLocale` imported and called; the `LanguageSwitcher` component added; `headerExtra` added to the `<AppShell>` call. The `/students` nav entry present here already existed before this plan — carried over unchanged.)

- [ ] **Step 2: Verify the build**

Run: `cd frontend && npm run build --workspace=apps/teacher`
Expected: Succeeds, no type errors.

- [ ] **Step 3: Manual browser check**

Start the teacher app dev server if not already running (`npm run dev --workspace=apps/teacher` from `frontend/`), log in, and confirm: a "BN / EN" pill appears at the top-right of the header (left of the notifications bell), "EN" is active by default, clicking "BN" immediately re-labels every sidebar nav item in Bangla, clicking "EN" reverts them.

- [ ] **Step 4: Commit**

```bash
git add frontend/apps/teacher/src/components/TeacherAppShell.tsx frontend/packages/i18n/src/common/en.json frontend/packages/i18n/src/common/bn.json
git commit -m "Add the BN/EN language switcher to the Teacher Portal header"
```

---

### Task 3: `TrainingExamRunnerPage.tsx`

**Files:**
- Modify: `frontend/apps/teacher/src/pages/TrainingExamRunnerPage.tsx`

- [ ] **Step 1: Read the file in full, then apply these changes**

1. Remove the `import { getCommonStrings } from '@ttla/i18n'` line and the `const t = getCommonStrings('en')` line (currently lines 14, 16).
2. Add `import { useLocale } from '../lib/locale'` and `import { pickLocalized } from '@ttla/i18n'`.
3. Inside `export default function TrainingExamRunnerPage()`, add `const { t, locale } = useLocale()` as the first line of its body.
4. At line 220, replace:
   ```tsx
   <p className="font-semibold text-primary-800">{question.bn_question_text ?? question.question_text}</p>
   ```
   with:
   ```tsx
   <p className="font-semibold text-primary-800">{pickLocalized(locale, question.question_text, question.bn_question_text)}</p>
   ```
5. At line 231, replace:
   ```tsx
   {option.bn_option_text ?? option.option_text}
   ```
   with:
   ```tsx
   {pickLocalized(locale, option.option_text, option.bn_option_text)}
   ```

`messageFromApiError` (a plain helper, no `t` reference) is untouched.

- [ ] **Step 2: Verify the build**

Run: `cd frontend && npm run build --workspace=apps/teacher`
Expected: Succeeds.

- [ ] **Step 3: Commit**

```bash
git add frontend/apps/teacher/src/pages/TrainingExamRunnerPage.tsx
git commit -m "Wire TrainingExamRunnerPage to the locale toggle"
```

---

### Task 4: `TrainingCourseDetailPage.tsx`

**Files:**
- Modify: `frontend/apps/teacher/src/pages/TrainingCourseDetailPage.tsx`

- [ ] **Step 1: Read the file in full, then apply these changes**

1. Remove the `import { getCommonStrings } from '@ttla/i18n'` line and `const t = getCommonStrings('en')` (lines 5, 8).
2. Add `import { useLocale } from '../lib/locale'` and `import { pickLocalized } from '@ttla/i18n'`.
3. Inside `export default function TrainingCourseDetailPage()`, add `const { t, locale } = useLocale()` as the first line of its body.
4. At line 60, replace:
   ```tsx
   <h1 className="text-2xl font-bold text-primary-800">{course.bn_title ?? course.title}</h1>
   ```
   with:
   ```tsx
   <h1 className="text-2xl font-bold text-primary-800">{pickLocalized(locale, course.title, course.bn_title)}</h1>
   ```
5. At line 104, replace:
   ```tsx
   <span>{video.bn_title ?? video.title}</span>
   ```
   with:
   ```tsx
   <span>{pickLocalized(locale, video.title, video.bn_title)}</span>
   ```

`messageFromApiError` (plain helper, no `t`) is untouched.

- [ ] **Step 2: Verify the build**

Run: `cd frontend && npm run build --workspace=apps/teacher`
Expected: Succeeds.

- [ ] **Step 3: Commit**

```bash
git add frontend/apps/teacher/src/pages/TrainingCourseDetailPage.tsx
git commit -m "Wire TrainingCourseDetailPage to the locale toggle"
```

---

### Task 5: `TrainingCertificatesPage.tsx` and `TrainingCertificatePage.tsx`

**Files:**
- Modify: `frontend/apps/teacher/src/pages/TrainingCertificatesPage.tsx`
- Modify: `frontend/apps/teacher/src/pages/TrainingCertificatePage.tsx`

Neither file has any `bn_`-pattern database content (confirmed) — plain swap only, each is a single exported component with no other top-level components.

- [ ] **Step 1: `TrainingCertificatesPage.tsx`**

Remove `import { getCommonStrings } from '@ttla/i18n'` and `const t = getCommonStrings('en')`. Add `import { useLocale } from '../lib/locale'`. Add `const { t } = useLocale()` as the first line inside `export default function TrainingCertificatesPage()`.

- [ ] **Step 2: `TrainingCertificatePage.tsx`**

Same treatment: remove the two module-level lines, add the import, add `const { t } = useLocale()` as the first line inside `export default function TrainingCertificatePage()`. `messageFromApiError` (plain helper, no `t`) is untouched.

- [ ] **Step 3: Verify the build**

Run: `cd frontend && npm run build --workspace=apps/teacher`
Expected: Succeeds.

- [ ] **Step 4: Commit**

```bash
git add frontend/apps/teacher/src/pages/TrainingCertificatesPage.tsx frontend/apps/teacher/src/pages/TrainingCertificatePage.tsx
git commit -m "Wire TrainingCertificatesPage and TrainingCertificatePage to the locale toggle"
```

---

### Task 6: `TeacherLogin.tsx`

**Files:**
- Modify: `frontend/apps/teacher/src/pages/TeacherLogin.tsx`

No `bn_`-pattern content. `EyeIcon` (a component) doesn't read `t` at all — untouched.

- [ ] **Step 1: Apply the swap**

Remove `import { getCommonStrings } from '@ttla/i18n'` and `const t = getCommonStrings('en')` (lines 5, 8 — `const currentYear = new Date().getFullYear()` on line 9 stays, it's unrelated). Add `import { useLocale } from '../lib/locale'`. Add `const { t } = useLocale()` as the first line inside `export default function TeacherLogin()`.

- [ ] **Step 2: Verify the build**

Run: `cd frontend && npm run build --workspace=apps/teacher`
Expected: Succeeds.

- [ ] **Step 3: Manual check**

Load the login page (logged out) in a browser and confirm it still renders correctly — this route is reachable before `LocaleProvider`'s default locale would ever have been changed by anything else, so it's a good smoke test that `LocaleProvider` wraps the login route too (per Task 1).

- [ ] **Step 4: Commit**

```bash
git add frontend/apps/teacher/src/pages/TeacherLogin.tsx
git commit -m "Wire TeacherLogin to the locale toggle"
```

---

### Task 7: `TeacherLeavePage.tsx`

**Files:**
- Modify: `frontend/apps/teacher/src/pages/TeacherLeavePage.tsx`

Single exported component. `STATUS_BADGE`/`STATUS_LABEL` are module-level Records, `STATUS_LABEL` built from `t`, both read only inside this one component — move them inline into the component body.

- [ ] **Step 1: Apply the changes**

1. Remove `import { getCommonStrings } from '@ttla/i18n'` and `const t = getCommonStrings('en')` (lines 12, 16).
2. Remove the module-level `const STATUS_LABEL: Record<TeacherLeaveApplicationStatus, string> = { ... }` block (lines 26-30) — keep `STATUS_BADGE` (lines 20-24) at module scope, it has no `t` reference.
3. Add `import { useLocale } from '../lib/locale'`.
4. Inside `export default function TeacherLeavePage()`, add as the first two lines:
   ```tsx
   const { t } = useLocale()
   const STATUS_LABEL: Record<TeacherLeaveApplicationStatus, string> = {
     pending: t['teacher.leaveApplications.statusPending'],
     approved: t['teacher.leaveApplications.statusApproved'],
     rejected: t['teacher.leaveApplications.statusRejected'],
   }
   ```

Every other `t[...]`/`STATUS_LABEL[...]`/`STATUS_BADGE[...]` read in the file is unchanged — they're already inside this same component.

- [ ] **Step 2: Verify the build**

Run: `cd frontend && npm run build --workspace=apps/teacher`
Expected: Succeeds.

- [ ] **Step 3: Commit**

```bash
git add frontend/apps/teacher/src/pages/TeacherLeavePage.tsx
git commit -m "Wire TeacherLeavePage to the locale toggle"
```

---

### Task 8: `MyAttendancePage.tsx`

**Files:**
- Modify: `frontend/apps/teacher/src/pages/MyAttendancePage.tsx`

Single exported component. Same `STATUS_LABEL`-inline-move pattern as Task 7.

- [ ] **Step 1: Apply the changes**

1. Remove `import { getCommonStrings } from '@ttla/i18n'` and `const t = getCommonStrings('en')` (lines 4, 6).
2. Remove the module-level `const STATUS_LABEL: Record<AttendanceStatus, string> = { ... }` block (lines 10-14).
3. Add `import { useLocale } from '../lib/locale'`.
4. Inside `export default function MyAttendancePage()`, add as the first two lines:
   ```tsx
   const { t } = useLocale()
   const STATUS_LABEL: Record<AttendanceStatus, string> = {
     present: t['teacher.attendance.statusPresent'],
     absent: t['teacher.attendance.statusAbsent'],
     leave: t['teacher.attendance.statusLeave'],
   }
   ```

`STATUS_COLOR` (module scope, no `t` reference) stays untouched. `MONTH_NAMES` (if present at module scope, no `t` reference) stays untouched.

- [ ] **Step 2: Verify the build**

Run: `cd frontend && npm run build --workspace=apps/teacher`
Expected: Succeeds.

- [ ] **Step 3: Commit**

```bash
git add frontend/apps/teacher/src/pages/MyAttendancePage.tsx
git commit -m "Wire MyAttendancePage to the locale toggle"
```

---

### Task 9: `MyProfilePage.tsx`

**Files:**
- Modify: `frontend/apps/teacher/src/pages/MyProfilePage.tsx`

Three top-level components — `AccountInfoForm`, `ChangePasswordForm`, and the default `MyProfilePage` — each reads `t` directly. No shared Record objects. No `bn_`-pattern database content (the `bn_name` field here is a data-entry form field, per the spec's Non-Goals).

- [ ] **Step 1: Apply the changes**

1. Remove `import { getCommonStrings } from '@ttla/i18n'` and `const t = getCommonStrings('en')` (lines 4, 7).
2. Add `import { useLocale } from '../lib/locale'`.
3. Add `const { t } = useLocale()` as the first line inside each of these three function bodies: `AccountInfoForm({ me, onUpdated })`, `ChangePasswordForm()`, and `export default function MyProfilePage()`.

- [ ] **Step 2: Verify the build**

Run: `cd frontend && npm run build --workspace=apps/teacher`
Expected: Succeeds.

- [ ] **Step 3: Commit**

```bash
git add frontend/apps/teacher/src/pages/MyProfilePage.tsx
git commit -m "Wire MyProfilePage to the locale toggle"
```

---

### Task 10: `DashboardHomePage.tsx`

**Files:**
- Modify: `frontend/apps/teacher/src/pages/DashboardHomePage.tsx`

Six top-level functions; four read `t` directly: `AttendanceTrendStrip`, `UpcomingHolidaysCard`, `PendingLeaveReviewsCard`, and the default `DashboardHomePage`. `StatTile` and `DashboardCard` take already-resolved strings as props and don't reference `t` — untouched. `STATUS_LABEL` is read only inside `AttendanceTrendStrip` — move it inline there.

- [ ] **Step 1: Apply the changes**

1. Remove `import { getCommonStrings } from '@ttla/i18n'` and `const t = getCommonStrings('en')` (lines 13, 15).
2. Remove the module-level `const STATUS_LABEL: Record<AttendanceStatus, string> = { ... }` block (lines 17-21). Keep `STATUS_DOT` (lines 23-27) at module scope — no `t` reference.
3. Add `import { useLocale } from '../lib/locale'`.
4. Inside `function AttendanceTrendStrip({ days }: { days: MyTeacherAttendanceDay[] })`, add as the first two lines:
   ```tsx
   const { t } = useLocale()
   const STATUS_LABEL: Record<AttendanceStatus, string> = {
     present: t['teacher.attendance.statusPresent'],
     absent: t['teacher.attendance.statusAbsent'],
     leave: t['teacher.attendance.statusLeave'],
   }
   ```
5. Add `const { t } = useLocale()` as the first line inside `function UpcomingHolidaysCard({ holidays })`, inside `function PendingLeaveReviewsCard({ applications })`, and inside `export default function DashboardHomePage()`.

- [ ] **Step 2: Verify the build**

Run: `cd frontend && npm run build --workspace=apps/teacher`
Expected: Succeeds.

- [ ] **Step 3: Commit**

```bash
git add frontend/apps/teacher/src/pages/DashboardHomePage.tsx
git commit -m "Wire DashboardHomePage to the locale toggle"
```

---

### Task 11: `MyTrainingCoursesPage.tsx`

**Files:**
- Modify: `frontend/apps/teacher/src/pages/MyTrainingCoursesPage.tsx`

Single exported component. Two `bn_`-pattern sites.

- [ ] **Step 1: Apply the changes**

1. Remove `import { getCommonStrings } from '@ttla/i18n'` and `const t = getCommonStrings('en')` (lines 5, 7).
2. Add `import { useLocale } from '../lib/locale'` and `import { pickLocalized } from '@ttla/i18n'`.
3. Add `const { t, locale } = useLocale()` as the first line inside `export default function MyTrainingCoursesPage()`.
4. At line 48, replace:
   ```tsx
   <p className="font-semibold text-gray-900">{course.bn_title ?? course.title}</p>
   ```
   with:
   ```tsx
   <p className="font-semibold text-gray-900">{pickLocalized(locale, course.title, course.bn_title)}</p>
   ```
5. At line 49, replace:
   ```tsx
   <p className="mt-1 text-xs text-gray-500">{course.level.bn_name ?? course.level.name}</p>
   ```
   with:
   ```tsx
   <p className="mt-1 text-xs text-gray-500">{pickLocalized(locale, course.level.name, course.level.bn_name)}</p>
   ```

- [ ] **Step 2: Verify the build**

Run: `cd frontend && npm run build --workspace=apps/teacher`
Expected: Succeeds.

- [ ] **Step 3: Commit**

```bash
git add frontend/apps/teacher/src/pages/MyTrainingCoursesPage.tsx
git commit -m "Wire MyTrainingCoursesPage to the locale toggle"
```

---

### Task 12: `HolidaysPage.tsx`

**Files:**
- Modify: `frontend/apps/teacher/src/pages/HolidaysPage.tsx`

Single exported component. `dayOrDateLabel` and `typeLabel` are plain helper functions (Convention C) reading the module `DAY_LABEL`/`t` directly; `DAY_LABEL` itself is built from `t`. One `bn_`-pattern site.

- [ ] **Step 1: Apply the changes**

1. Remove `import { getCommonStrings } from '@ttla/i18n'` and `const t = getCommonStrings('en')` (lines 3, 6).
2. Add `import { useLocale } from '../lib/locale'`, `import { pickLocalized } from '@ttla/i18n'`, and `import type { CommonStrings } from '@ttla/i18n'`.
3. Remove the module-level `const DAY_LABEL: Record<string, string> = { ... }` block (lines 10-18).
4. Replace `function dayOrDateLabel(holiday: Holiday): string { ... }` (lines 20-27) with a version taking `t` as its last parameter and building `DAY_LABEL` internally:
   ```tsx
   function dayOrDateLabel(holiday: Holiday, t: CommonStrings): string {
     if (holiday.type === 'weekly') {
       const dayLabel: Record<string, string> = {
         saturday: t['management.days.saturday'],
         sunday: t['management.days.sunday'],
         monday: t['management.days.monday'],
         tuesday: t['management.days.tuesday'],
         wednesday: t['management.days.wednesday'],
         thursday: t['management.days.thursday'],
         friday: t['management.days.friday'],
       }
       return holiday.day_of_week ? (dayLabel[holiday.day_of_week] ?? holiday.day_of_week) : '—'
     }

     if (!holiday.start_date || !holiday.end_date) return '—'
     return holiday.start_date === holiday.end_date ? holiday.start_date : `${holiday.start_date} – ${holiday.end_date}`
   }
   ```
5. Replace `function typeLabel(holiday: Holiday): string { ... }` (lines 29-33) with:
   ```tsx
   function typeLabel(holiday: Holiday, t: CommonStrings): string {
     if (holiday.type === 'weekly') return t['management.fields.holidayTypeWeekly']
     if (holiday.type === 'government') return t['management.fields.holidayTypeGovernment']
     return t['management.fields.holidayTypeOther']
   }
   ```
6. Add `const { t, locale } = useLocale()` as the first line inside `export default function HolidaysPage()`.
7. Update the two call sites inside the JSX (inside the `.map((holiday, index) => ...)` row rendering) from `dayOrDateLabel(holiday)` to `dayOrDateLabel(holiday, t)`, and from `typeLabel(holiday)` to `typeLabel(holiday, t)`.
8. At line 95, replace:
   ```tsx
   {holiday.bn_name ?? holiday.name}
   ```
   with:
   ```tsx
   {pickLocalized(locale, holiday.name, holiday.bn_name)}
   ```

- [ ] **Step 2: Verify the build**

Run: `cd frontend && npm run build --workspace=apps/teacher`
Expected: Succeeds.

- [ ] **Step 3: Commit**

```bash
git add frontend/apps/teacher/src/pages/HolidaysPage.tsx
git commit -m "Wire HolidaysPage to the locale toggle"
```

---

### Task 13: `StudentsPage.tsx`

**Files:**
- Modify: `frontend/apps/teacher/src/pages/StudentsPage.tsx`

Seven top-level functions. `StudentDetailModal` and the default `StudentsPage` read `t` directly; `GuardianRow` reads the module-level `RELATION_LABEL`. `GENDER_LABEL` is read only inside `StudentsPage` itself (the table's gender column). `Field`, `SectionCard`, `uniqueByKey` take no `t`/locale-dependent values — untouched. The `student.bn_name` field in `StudentDetailModal` (both-fields display) and `guardian.bn_name` in `GuardianRow` (both-fields display) are **intentionally untouched** per the spec's Non-Goals — do not convert them.

- [ ] **Step 1: Apply the changes**

1. Remove `import { getCommonStrings } from '@ttla/i18n'` and `const t = getCommonStrings('en')` (lines 4, 7).
2. Add `import { useLocale } from '../lib/locale'`.
3. Remove the module-level `const GENDER_LABEL: Record<string, string> = { ... }` block and the module-level `const RELATION_LABEL: Record<string, string> = { ... }` block (both currently right after the `t` constant).
4. Add `const { t } = useLocale()` as the first line inside `export default function StudentsPage()`, followed immediately by:
   ```tsx
   const GENDER_LABEL: Record<string, string> = {
     male: t['teacher.students.genderMale'],
     female: t['teacher.students.genderFemale'],
     other: t['teacher.students.genderOther'],
   }
   ```
5. Add `const { t } = useLocale()` as the first line inside `function GuardianRow({ guardian }: { guardian: TeacherStudentGuardian })`, followed immediately by:
   ```tsx
   const RELATION_LABEL: Record<string, string> = {
     father: t['management.relation.father'],
     mother: t['management.relation.mother'],
     guardian: t['management.relation.guardian'],
     other: t['management.relation.other'],
   }
   ```
6. Add `const { t } = useLocale()` as the first line inside `function StudentDetailModal({ student, onClose }: { student: TeacherStudent; onClose: () => void })`.

(`StudentsPage` passes `TeacherStudent` rows into the table; since `GENDER_LABEL` now lives inside `StudentsPage`'s own body, the existing `row.gender ? GENDER_LABEL[row.gender] ?? row.gender : '—'` read in its table JSX needs no further change — it already closes over the now-local `GENDER_LABEL`.)

- [ ] **Step 2: Verify the build**

Run: `cd frontend && npm run build --workspace=apps/teacher`
Expected: Succeeds.

- [ ] **Step 3: Commit**

```bash
git add frontend/apps/teacher/src/pages/StudentsPage.tsx
git commit -m "Wire StudentsPage to the locale toggle"
```

---

### Task 14: `LeaveApplicationsPage.tsx`

**Files:**
- Modify: `frontend/apps/teacher/src/pages/LeaveApplicationsPage.tsx`

Three top-level functions — `DetailModal`, `ReviewModal`, default `LeaveApplicationsPage` — all read `t` directly. `STATUS_LABEL` (built from `t`) is read inside both `DetailModal` and the default component's table rows — two consumers, so convert to a Convention C helper function. `STATUS_BADGE` has no `t` reference — stays at module scope. Eight `bn_`-pattern sites across two near-identical blocks (one inside `DetailModal`, one inside the default component's row map).

- [ ] **Step 1: Apply the changes**

1. Remove `import { getCommonStrings } from '@ttla/i18n'` and `const t = getCommonStrings('en')` (lines 10, 13).
2. Add `import { useLocale } from '../lib/locale'`, `import { pickLocalized } from '@ttla/i18n'`, and `import type { CommonStrings } from '@ttla/i18n'`.
3. Remove the module-level `const STATUS_LABEL: Record<StudentLeaveApplicationStatus, string> = { ... }` block (lines 23-27). Keep `STATUS_BADGE` (lines 17-21) at module scope.
4. Add this Convention C helper function at module scope (where `STATUS_LABEL` used to be):
   ```tsx
   function statusLabel(status: StudentLeaveApplicationStatus, t: CommonStrings): string {
     const labels: Record<StudentLeaveApplicationStatus, string> = {
       pending: t['teacher.leaveApplications.statusPending'],
       approved: t['teacher.leaveApplications.statusApproved'],
       rejected: t['teacher.leaveApplications.statusRejected'],
     }
     return labels[status]
   }
   ```
5. Inside `function DetailModal({ application, onClose })`, add `const { t, locale } = useLocale()` as the first line of its body (it already has 5 `const` lines reading `application.*` right after — put the hook call before them). Then replace its 4 `bn_name ??`-pattern lines:
   ```tsx
   const className = application.class ? (application.class.bn_name ?? application.class.name) : '—'
   const sectionName = application.section ? (application.section.bn_name ?? application.section.name) : '—'
   const shiftName = application.shift ? (application.shift.bn_name ?? application.shift.name) : '—'
   const versionName = application.class_version ? (application.class_version.bn_name ?? application.class_version.name) : '—'
   ```
   with:
   ```tsx
   const className = application.class ? pickLocalized(locale, application.class.name, application.class.bn_name) : '—'
   const sectionName = application.section ? pickLocalized(locale, application.section.name, application.section.bn_name) : '—'
   const shiftName = application.shift ? pickLocalized(locale, application.shift.name, application.shift.bn_name) : '—'
   const versionName = application.class_version ? pickLocalized(locale, application.class_version.name, application.class_version.bn_name) : '—'
   ```
   Then update its one `STATUS_LABEL[application.status]` read to `statusLabel(application.status, t)`.
6. `ReviewModal` doesn't read `STATUS_LABEL`/`bn_name` fields at all — add `const { t } = useLocale()` as the first line of its body anyway, since it reads plain `t[...]` strings throughout.
7. Inside `export default function LeaveApplicationsPage()`, add `const { t, locale } = useLocale()` as the first line of its body. Inside the `visibleApplications.map((application, index) => { ... })` callback, replace the same 4 `bn_name ??`-pattern lines (duplicated there) the same way as step 5, and replace its `STATUS_LABEL[application.status]` read with `statusLabel(application.status, t)`.

- [ ] **Step 2: Verify the build**

Run: `cd frontend && npm run build --workspace=apps/teacher`
Expected: Succeeds.

- [ ] **Step 3: Commit**

```bash
git add frontend/apps/teacher/src/pages/LeaveApplicationsPage.tsx
git commit -m "Wire LeaveApplicationsPage to the locale toggle"
```

---

### Task 15: `ClassRoutinePage.tsx`

**Files:**
- Modify: `frontend/apps/teacher/src/pages/ClassRoutinePage.tsx`

Single exported component plus `InfoAlert` (a component, but takes an already-resolved `message` prop — no `t` reference, untouched). `dayLabel` and `shiftLabel` are plain helper functions (Convention C). Five `bn_`-pattern sites.

- [ ] **Step 1: Apply the changes**

1. Remove `import { getCommonStrings } from '@ttla/i18n'` and `const t = getCommonStrings('en')` (lines 4, 6).
2. Add `import { useLocale } from '../lib/locale'`, `import { pickLocalized } from '@ttla/i18n'`, and `import type { CommonStrings, Locale } from '@ttla/i18n'`.
3. Replace `function dayLabel(dayOfWeek: string): string { ... }` (lines 10-22) with:
   ```tsx
   function dayLabel(dayOfWeek: string, t: CommonStrings): string {
     const labels: Record<string, string> = {
       saturday: t['management.days.saturday'],
       sunday: t['management.days.sunday'],
       monday: t['management.days.monday'],
       tuesday: t['management.days.tuesday'],
       wednesday: t['management.days.wednesday'],
       thursday: t['management.days.thursday'],
       friday: t['management.days.friday'],
     }
     return labels[dayOfWeek] ?? dayOfWeek
   }
   ```
4. Replace `function shiftLabel(routine: ClassRoutine): string { ... }` (lines 35-37) with:
   ```tsx
   function shiftLabel(routine: ClassRoutine, locale: Locale): string {
     return routine.shift ? pickLocalized(locale, routine.shift.name, routine.shift.bn_name) : `#${routine.shift_id}`
   }
   ```
5. Add `const { t, locale } = useLocale()` as the first line inside `export default function ClassRoutinePage()`.
6. Update every call site of `shiftLabel(...)` inside this component (there are 3: inside the first `useEffect`'s `.find()`/`setShiftFilter` callback, inside the `shiftOptions` loop, and inside the `shiftRoutines` filter) from `shiftLabel(routine)`/`shiftLabel(firstWithShift)` to `shiftLabel(routine, locale)`/`shiftLabel(firstWithShift, locale)` — pass `locale` as the second argument at each of the 3 call sites.
7. Update the `dayLabel(day)` call site (inside the `days.map((day, dayIndex) => ...)` table body) to `dayLabel(day, t)`.
8. At (originally) line 177, replace:
   ```tsx
   const shiftName = first?.shift ? (first.shift.bn_name ?? first.shift.name) : ''
   ```
   with:
   ```tsx
   const shiftName = first?.shift ? pickLocalized(locale, first.shift.name, first.shift.bn_name) : ''
   ```
9. At (originally) lines 295-297, replace:
   ```tsx
   <div className="font-medium text-primary-900">{entry.subject ? (entry.subject.bn_name ?? entry.subject.name) : ''}</div>
   {entry.class && <div className="text-xs text-gray-500">{entry.class.bn_name ?? entry.class.name}</div>}
   {entry.section && <div className="text-xs text-gray-500">{entry.section.bn_name ?? entry.section.name}</div>}
   ```
   with:
   ```tsx
   <div className="font-medium text-primary-900">{entry.subject ? pickLocalized(locale, entry.subject.name, entry.subject.bn_name) : ''}</div>
   {entry.class && <div className="text-xs text-gray-500">{pickLocalized(locale, entry.class.name, entry.class.bn_name)}</div>}
   {entry.section && <div className="text-xs text-gray-500">{pickLocalized(locale, entry.section.name, entry.section.bn_name)}</div>}
   ```

- [ ] **Step 2: Verify the build**

Run: `cd frontend && npm run build --workspace=apps/teacher`
Expected: Succeeds.

- [ ] **Step 3: Commit**

```bash
git add frontend/apps/teacher/src/pages/ClassRoutinePage.tsx
git commit -m "Wire ClassRoutinePage to the locale toggle"
```

---

### Task 16: `MarksEntryPage.tsx`

**Files:**
- Modify: `frontend/apps/teacher/src/pages/MarksEntryPage.tsx`

Single exported component. `uniqueByKey`/`toNullableInt` are plain helpers with no `t` reference — untouched. One `bn_`-pattern site (the exam term dropdown).

- [ ] **Step 1: Apply the changes**

1. Remove `import { getCommonStrings } from '@ttla/i18n'` and `const t = getCommonStrings('en')` (lines 15, 18).
2. Add `import { useLocale } from '../lib/locale'` and `import { pickLocalized } from '@ttla/i18n'`.
3. Add `const { t, locale } = useLocale()` as the first line inside `export default function MarksEntryPage()`.
4. At (originally) line 198, replace:
   ```tsx
   {term.bn_name ?? term.name}
   ```
   with:
   ```tsx
   {pickLocalized(locale, term.name, term.bn_name)}
   ```

- [ ] **Step 2: Verify the build**

Run: `cd frontend && npm run build --workspace=apps/teacher`
Expected: Succeeds.

- [ ] **Step 3: Commit**

```bash
git add frontend/apps/teacher/src/pages/MarksEntryPage.tsx
git commit -m "Wire MarksEntryPage to the locale toggle"
```

---

### Task 17: `MarksheetsPage.tsx`

**Files:**
- Modify: `frontend/apps/teacher/src/pages/MarksheetsPage.tsx`

Single exported component. One `bn_`-pattern site (exam term dropdown) plus one pre-resolved-field ternary fix for the per-subject grades table (`subject_name`/`subject_name_en`, `grade_name`/`grade_name_en` — these already both exist on `AcademicExamMarksheetSubject`, no type changes needed).

- [ ] **Step 1: Apply the changes**

1. Remove `import { getCommonStrings } from '@ttla/i18n'` and `const t = getCommonStrings('en')` (lines 15, 17).
2. Add `import { useLocale } from '../lib/locale'` and `import { pickLocalized } from '@ttla/i18n'`.
3. Add `const { t, locale } = useLocale()` as the first line inside `export default function MarksheetsPage()`.
4. At line 170, replace:
   ```tsx
   {term.bn_name ?? term.name}
   ```
   with:
   ```tsx
   {pickLocalized(locale, term.name, term.bn_name)}
   ```
5. In the per-subject table body, replace:
   ```tsx
   <td className="px-4 py-3 whitespace-nowrap font-medium text-gray-900">{subject.subject_name}</td>
   ```
   with:
   ```tsx
   <td className="px-4 py-3 whitespace-nowrap font-medium text-gray-900">
     {(locale === 'en' ? subject.subject_name_en : subject.subject_name) || subject.subject_name}
   </td>
   ```
   and replace:
   ```tsx
   <td className="px-4 py-3 whitespace-nowrap text-gray-600">{subject.grade_name ?? '—'}</td>
   ```
   with:
   ```tsx
   <td className="px-4 py-3 whitespace-nowrap text-gray-600">
     {(locale === 'en' ? subject.grade_name_en : subject.grade_name) ?? '—'}
   </td>
   ```
   This mirrors `ResultsPage.tsx`'s own comment: these are two already-resolved, per-language fields, not a raw name/bn_name pair, so `pickLocalized` doesn't apply here.

- [ ] **Step 2: Verify the build**

Run: `cd frontend && npm run build --workspace=apps/teacher`
Expected: Succeeds.

- [ ] **Step 3: Commit**

```bash
git add frontend/apps/teacher/src/pages/MarksheetsPage.tsx
git commit -m "Wire MarksheetsPage to the locale toggle"
```

---

### Task 18: `ClassMaterialsPage.tsx`

**Files:**
- Modify: `frontend/apps/teacher/src/pages/ClassMaterialsPage.tsx`

Seven top-level functions. `FileDropZone`, `StatusBadge`, and the default `ClassMaterialsPage` read `t` directly. `Field` and `DetailRow` take already-resolved props — untouched. `fileTypeIcon`/`uniqueByKey` are plain helpers with no `t` reference — untouched. Seven `bn_`-pattern sites, all inside the default component.

- [ ] **Step 1: Apply the changes**

1. Remove `import { getCommonStrings } from '@ttla/i18n'` and `const t = getCommonStrings('en')` (lines 20, 23).
2. Add `import { useLocale } from '../lib/locale'` and `import { pickLocalized } from '@ttla/i18n'`.
3. Add `const { t } = useLocale()` as the first line inside `function FileDropZone({ file, placeholderName, onFileChange, label })` and inside `function StatusBadge({ status, onClick, busy })`.
4. Add `const { t, locale } = useLocale()` as the first line inside `export default function ClassMaterialsPage()`.
5. At line 342, replace:
   ```tsx
   name: material.chapter!.book!.subject!.bn_name ?? material.chapter!.book!.subject!.name,
   ```
   with:
   ```tsx
   name: pickLocalized(locale, material.chapter!.book!.subject!.name, material.chapter!.book!.subject!.bn_name),
   ```
6. At line 360, replace:
   ```tsx
   name: material.chapter!.bn_name ?? material.chapter!.name,
   ```
   with:
   ```tsx
   name: pickLocalized(locale, material.chapter!.name, material.chapter!.bn_name),
   ```
7. At line 767, replace:
   ```tsx
   {book.bn_name ?? book.name}
   ```
   with:
   ```tsx
   {pickLocalized(locale, book.name, book.bn_name)}
   ```
8. At line 783, replace:
   ```tsx
   {chapter.bn_name ?? chapter.name}
   ```
   with:
   ```tsx
   {pickLocalized(locale, chapter.name, chapter.bn_name)}
   ```
9. At line 840, replace:
   ```tsx
   value={editingMaterial.chapter?.book?.subject?.bn_name ?? editingMaterial.chapter?.book?.subject?.name ?? '—'}
   ```
   with:
   ```tsx
   value={pickLocalized(locale, editingMaterial.chapter?.book?.subject?.name, editingMaterial.chapter?.book?.subject?.bn_name) || '—'}
   ```
10. At line 849, replace:
    ```tsx
    value={editingMaterial.chapter?.book?.bn_name ?? editingMaterial.chapter?.book?.name ?? '—'}
    ```
    with:
    ```tsx
    value={pickLocalized(locale, editingMaterial.chapter?.book?.name, editingMaterial.chapter?.book?.bn_name) || '—'}
    ```
11. At line 858, replace:
    ```tsx
    value={editingMaterial.chapter?.bn_name ?? editingMaterial.chapter?.name ?? '—'}
    ```
    with:
    ```tsx
    value={pickLocalized(locale, editingMaterial.chapter?.name, editingMaterial.chapter?.bn_name) || '—'}
    ```

(`pickLocalized` returns `''` rather than `undefined`/`null` when both inputs are missing, so `|| '—'` — not `?? '—'` — is the correct fallback operator here, since `''` is falsy but not nullish.)

- [ ] **Step 2: Verify the build**

Run: `cd frontend && npm run build --workspace=apps/teacher`
Expected: Succeeds.

- [ ] **Step 3: Commit**

```bash
git add frontend/apps/teacher/src/pages/ClassMaterialsPage.tsx
git commit -m "Wire ClassMaterialsPage to the locale toggle"
```

---

### Task 19: `ClassExamsPage.tsx`

**Files:**
- Modify: `frontend/apps/teacher/src/pages/ClassExamsPage.tsx`

Two top-level functions read `t` directly: `ManageExamQuestionsModal` and the default `ClassExamsPage`. `Field`, `uniqueAssignments`, `assignmentLabel`, `messageFromApiError`, `useAssignmentChapters` have no `t` reference — untouched. No `bn_`-pattern content (the `bn_name` field here is a data-entry form field for creating/editing an exam, out of scope per the spec).

- [ ] **Step 1: Apply the changes**

1. Remove `import { getCommonStrings } from '@ttla/i18n'` and `const t = getCommonStrings('en')` (lines 25, 29).
2. Add `import { useLocale } from '../lib/locale'`.
3. Add `const { t } = useLocale()` as the first line inside `function ManageExamQuestionsModal({ examId, onClose })` and inside `export default function ClassExamsPage()`.

- [ ] **Step 2: Verify the build**

Run: `cd frontend && npm run build --workspace=apps/teacher`
Expected: Succeeds.

- [ ] **Step 3: Commit**

```bash
git add frontend/apps/teacher/src/pages/ClassExamsPage.tsx
git commit -m "Wire ClassExamsPage to the locale toggle"
```

---

### Task 20: `QuestionBuilderPage.tsx`

**Files:**
- Modify: `frontend/apps/teacher/src/pages/QuestionBuilderPage.tsx`

Five top-level functions read `t` directly: `BankQuestionCard`, `IndentControls`, `CanvasItemCard`, `CanvasDropZone`, and the default `QuestionBuilderPage`. `RemoveButton` has no `t` reference — untouched. No `bn_`-pattern content in this file.

- [ ] **Step 1: Apply the changes**

1. Remove `import { getCommonStrings } from '@ttla/i18n'` and `const t = getCommonStrings('en')` (lines 25, 43).
2. Add `import { useLocale } from '../lib/locale'`.
3. Add `const { t } = useLocale()` as the first line inside each of: `function BankQuestionCard({ question })`, `function IndentControls({ onIndent, onOutdent, indentLevel })`, `function CanvasItemCard({ item, index, onRemove, onMarksChange, onSerialChange, onQuestionTextChange, onOptionChange, onIndent, onOutdent })`, `function CanvasDropZone({ items, onRemove, onMarksChange, onSerialChange, onQuestionTextChange, onOptionChange, onIndent, onOutdent })`, and `export default function QuestionBuilderPage()`.

- [ ] **Step 2: Verify the build**

Run: `cd frontend && npm run build --workspace=apps/teacher`
Expected: Succeeds.

- [ ] **Step 3: Commit**

```bash
git add frontend/apps/teacher/src/pages/QuestionBuilderPage.tsx
git commit -m "Wire QuestionBuilderPage to the locale toggle"
```

---

### Task 21: `MyQuestionPapersPage.tsx`

**Files:**
- Modify: `frontend/apps/teacher/src/pages/MyQuestionPapersPage.tsx`

Single exported component (`PrintableQuestionPaper` is the second top-level function, but see below). **`isEnglishSubjectPaper()`/`PrintableQuestionPaper`'s `english` flag must NOT be changed** — it is deliberate domain logic (a paper prints in its subject's own medium, independent of UI locale), not a locale bug. Only `MyQuestionPapersPage`'s own ordinary `t[...]` UI strings (toasts, buttons, column headers) get the swap. `PrintableQuestionPaper` reads no `t` at all (confirmed — it uses hardcoded `english ? 'Time' : 'সময়'`-style literals tied to `isEnglishSubjectPaper`, not `t`), so it needs no `useLocale()` call and nothing in it changes.

- [ ] **Step 1: Apply the changes**

1. Remove `import { getCommonStrings } from '@ttla/i18n'` and `const t = getCommonStrings('en')` (lines 6, 9).
2. Add `import { useLocale } from '../lib/locale'`.
3. Add `const { t } = useLocale()` as the first line inside `export default function MyQuestionPapersPage()`.

Do not touch `isEnglishSubjectPaper`, `optionLetter`, or `PrintableQuestionPaper` in any way.

- [ ] **Step 2: Verify the build**

Run: `cd frontend && npm run build --workspace=apps/teacher`
Expected: Succeeds.

- [ ] **Step 3: Manual check**

Open this page, switch the portal to BN, and confirm: the page's own UI strings (title, buttons, column headers) switch to Bangla, while any already-printed/preview paper for a non-English subject still reads in Bangla and an English-subject paper still reads in English — unaffected by the toggle either way.

- [ ] **Step 4: Commit**

```bash
git add frontend/apps/teacher/src/pages/MyQuestionPapersPage.tsx
git commit -m "Wire MyQuestionPapersPage's own UI strings to the locale toggle"
```

---

### Task 22: `AttendancePage.tsx`

**Files:**
- Modify: `frontend/apps/teacher/src/pages/AttendancePage.tsx`

The largest file — nine top-level functions read `t` directly: `RosterTable`, `RosterModal`, `SmartCalendar`, `TakeAttendanceTab`, `useSectionCascadeFilter` (a hook), `AttendanceListPage`, `AttendanceReportPage`, `TakeAttendancePage`, and the default `AttendancePage`. `uniqueByKey`, `today`, `parseLocalDate` have no `t` reference — untouched. `STATUS_LABEL` is read only inside `RosterTable` — move inline there. `REPORT_LETTER` is read only inside `AttendanceReportPage` — move inline there. `STATUS_BADGE`/`REPORT_COLOR` have no `t` reference — stay at module scope. No `bn_`-pattern content in this file.

- [ ] **Step 1: Apply the changes**

1. Remove `import { getCommonStrings } from '@ttla/i18n'` and `const t = getCommonStrings('en')` (lines 17, 20).
2. Add `import { useLocale } from '../lib/locale'`.
3. Remove the module-level `const STATUS_LABEL: Record<AttendanceStatus, string> = { ... }` block (currently right after `STATUS_OPTIONS`). Remove the module-level `const REPORT_LETTER: Record<AttendanceStatus, string> = { ... }` block. Keep `STATUS_OPTIONS`, `STATUS_BADGE`, and `REPORT_COLOR` at module scope — none reference `t`.
4. Inside `function RosterTable({ students, pending, canEdit, onChange })`, add as the first two lines:
   ```tsx
   const { t } = useLocale()
   const STATUS_LABEL: Record<AttendanceStatus, string> = {
     present: t['teacher.attendance.statusPresent'],
     absent: t['teacher.attendance.statusAbsent'],
     leave: t['teacher.attendance.statusLeave'],
   }
   ```
5. Inside `function AttendanceReportPage()`, add as the first two lines:
   ```tsx
   const { t } = useLocale()
   const REPORT_LETTER: Record<AttendanceStatus, string> = {
     present: t['teacher.attendance.reportStatusP'],
     absent: t['teacher.attendance.reportStatusA'],
     leave: t['teacher.attendance.reportStatusL'],
   }
   ```
6. Add `const { t } = useLocale()` as the first line inside each of the remaining six: `function RosterModal({ sectionId, date, mode, canRecord, onClose })`, `function SmartCalendar({ sectionId, selectedDate, onSelect })`, `function TakeAttendanceTab({ sections, sectionId, onSectionChange })`, `function useSectionCascadeFilter()`, `function AttendanceListPage()`, `function TakeAttendancePage()`, and `export default function AttendancePage({ tab })`.

- [ ] **Step 2: Verify the build**

Run: `cd frontend && npm run build --workspace=apps/teacher`
Expected: Succeeds.

- [ ] **Step 3: Commit**

```bash
git add frontend/apps/teacher/src/pages/AttendancePage.tsx
git commit -m "Wire AttendancePage to the locale toggle"
```

---

### Task 23: Final verification

**Files:** None (verification only).

- [ ] **Step 1: Full typecheck and lint**

Run: `cd frontend && npm run build --workspace=apps/teacher`
Expected: Succeeds, zero type errors.

Run: `cd frontend && npx oxlint apps/teacher/src`
Expected: No new warnings beyond the pre-existing `react(set-state-in-effect)` pattern already present throughout this app (unrelated to this change).

- [ ] **Step 2: Full monorepo test suite**

Run: `cd frontend && npm test`
Expected: All existing tests pass unchanged (`packages/i18n`, `packages/api-client`, `packages/auth`, and the teacher app's own `questionBuilderCanvas.test.ts`) — this change adds no new automated tests of its own (no backend changes, and this codebase has no component-level test convention for React Context providers or page components).

- [ ] **Step 3: Manual browser walkthrough**

Using a real logged-in teacher session (reuse an existing teacher test account), verify:
1. On first load (clear `localStorage` first, or use a private window), the portal is in English and the header toggle shows "EN" active.
2. Click "BN": the sidebar nav, header, and every page's UI strings switch to Bangla. Spot-check at least: Dashboard, Class Routine (shift/subject/class/section names switch), Class Materials (book/chapter/subject names switch), Holidays (holiday names switch), Marksheets (exam term dropdown + per-subject grade/subject names switch), Students (list stays as designed — both languages shown, unaffected by toggle), My Question Papers (own UI strings switch; print preview language stays tied to subject, not toggle), My Training Courses (course title/level switch).
3. Click "EN": everything reverts.
4. Reload the page: the last-chosen language persists.
5. In the browser console, confirm `localStorage.getItem('ttla.teacherLocale')` holds the current choice and is a different key from `localStorage.getItem('ttla.studentLocale')` (open the Student Portal in another tab to confirm its own toggle is unaffected).

- [ ] **Step 4: Clean up any local test state**

If any temporary data was created in the database for verification (e.g. assigning a teacher to a section not otherwise assigned, mirroring the pattern used earlier in this project's Teacher Portal Student List feature work), revert it the same way — `php artisan tinker` to null out the temporary assignment — so the dev database is left as found.

No commit for this task (verification only) unless Step 4 required a revert that itself needs no commit (it's a database change, not a code change).
