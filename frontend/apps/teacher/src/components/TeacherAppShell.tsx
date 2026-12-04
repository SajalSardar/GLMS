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
