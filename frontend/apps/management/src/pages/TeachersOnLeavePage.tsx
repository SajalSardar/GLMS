import { useEffect, useMemo, useState } from 'react'
import { listTeacherLeaveApplications, type TeacherLeaveApplication } from '@nep/api-client'
import { useAuth } from '@nep/auth'
import { getCommonStrings } from '@nep/i18n'
import DatePickerField from '../components/DatePickerField'
import Pagination from '../components/Pagination'

const t = getCommonStrings('en')

const PAGE_SIZE = 15
const CURRENT_YEAR = new Date().getFullYear()

/**
 * First row carrying each distinct school id — same technique
 * StudentsPage/ClassMaterialsPage use to turn a flat list into cascading
 * filter options without a dedicated endpoint per level.
 */
function uniqueSchools(applications: TeacherLeaveApplication[]): Array<{ id: number; name: string }> {
  const seen = new Set<number>()
  const result: Array<{ id: number; name: string }> = []

  for (const application of applications) {
    if (seen.has(application.school_id)) continue
    seen.add(application.school_id)
    result.push({ id: application.school_id, name: application.teacher?.school_name ?? '—' })
  }

  return result
}

// Read-only, national_admin only — by default every teacher currently on
// approved leave (today within from_date/to_date), across every school;
// picking both date fields below instead shows who was/will be on leave
// during that window. No approve/reject action: that stays exclusively a
// school_admin capability (see TeacherLeaveApplicationsPage).
export default function TeachersOnLeavePage() {
  const { token } = useAuth()
  const [loading, setLoading] = useState(true)
  const [applications, setApplications] = useState<TeacherLeaveApplication[]>([])

  const [search, setSearch] = useState('')
  const [schoolFilter, setSchoolFilter] = useState<number | null>(null)
  const [fromDateFilter, setFromDateFilter] = useState('')
  const [toDateFilter, setToDateFilter] = useState('')
  const [page, setPage] = useState(1)

  useEffect(() => {
    if (!token) return

    setLoading(true)

    const hasDateRange = fromDateFilter !== '' && toDateFilter !== ''

    // The date-range filter is status-agnostic server-side (composable
    // with any status), so 'approved' is passed explicitly here — this
    // page only ever means "who WAS on leave", never pending/rejected.
    listTeacherLeaveApplications(
      hasDateRange ? { fromDate: fromDateFilter, toDate: toDateFilter, status: 'approved' } : { current: true },
      token,
    )
      .then((result) => setApplications(result.data))
      .catch(() => setApplications([]))
      .finally(() => setLoading(false))
  }, [token, fromDateFilter, toDateFilter])

  const schoolOptions = useMemo(() => uniqueSchools(applications), [applications])

  const filteredApplications = useMemo(() => {
    const query = search.trim().toLowerCase()

    return applications.filter((application) => {
      if (schoolFilter !== null && application.school_id !== schoolFilter) return false
      if (query && !(application.teacher?.name ?? '').toLowerCase().includes(query)) return false
      return true
    })
  }, [applications, search, schoolFilter])

  const totalPages = Math.max(1, Math.ceil(filteredApplications.length / PAGE_SIZE))
  const currentPage = Math.min(page, totalPages)
  const visibleApplications = filteredApplications.slice((currentPage - 1) * PAGE_SIZE, currentPage * PAGE_SIZE)

  return (
    <section className="space-y-5">
      <h2 className="text-lg font-semibold text-gray-800">{t['management.teachersOnLeave.title']}</h2>

      <div className="flex flex-wrap items-center gap-3 rounded-md bg-white p-4 shadow-sm">
        <input
          type="search"
          placeholder={t['management.teachersOnLeave.searchPlaceholder']}
          className="h-11 min-w-[220px] flex-1 rounded-md border border-gray-200 bg-white px-3 text-sm text-gray-800 outline-none transition-colors focus:border-primary-500"
          value={search}
          onChange={(event) => {
            setSearch(event.target.value)
            setPage(1)
          }}
        />

        <select
          className="h-11 min-w-[12rem] rounded-md border border-gray-200 bg-white px-3 text-sm text-gray-800 outline-none transition-colors focus:border-primary-500"
          value={schoolFilter ?? ''}
          onChange={(event) => {
            setSchoolFilter(event.target.value ? Number(event.target.value) : null)
            setPage(1)
          }}
        >
          <option value="">{t['management.teachersOnLeave.allSchools']}</option>
          {schoolOptions.map((school) => (
            <option key={school.id} value={school.id}>
              {school.name}
            </option>
          ))}
        </select>

        <div className="w-full sm:w-44">
          <DatePickerField
            value={fromDateFilter}
            onChange={(next) => {
              setFromDateFilter(next)
              setPage(1)
            }}
            minYear={CURRENT_YEAR - 10}
            maxYear={CURRENT_YEAR + 10}
            placeholder={t['management.teachersOnLeave.fromDate']}
            todayLabel={t['management.table.today']}
            clearLabel={t['management.table.clear']}
          />
        </div>

        <div className="w-full sm:w-44">
          <DatePickerField
            value={toDateFilter}
            onChange={(next) => {
              setToDateFilter(next)
              setPage(1)
            }}
            minDate={fromDateFilter || undefined}
            minYear={CURRENT_YEAR - 10}
            maxYear={CURRENT_YEAR + 10}
            placeholder={t['management.teachersOnLeave.toDate']}
            todayLabel={t['management.table.today']}
            clearLabel={t['management.table.clear']}
          />
        </div>
      </div>

      {loading && <p className="text-sm text-gray-500">{t['management.teachersOnLeave.loading']}</p>}

      {!loading && applications.length === 0 && (
        <p className="text-sm text-gray-500">{t['management.teachersOnLeave.empty']}</p>
      )}

      {!loading && applications.length > 0 && filteredApplications.length === 0 && (
        <p className="text-sm text-gray-500">{t['management.teachersOnLeave.noMatches']}</p>
      )}

      {!loading && filteredApplications.length > 0 && (
        <>
          <div className="overflow-x-auto rounded-md bg-white shadow-sm">
            <table className="w-full min-w-[48rem] text-sm">
              <thead className="bg-primary-50 text-xs font-medium tracking-wide text-gray-500 uppercase">
                <tr>
                  <th className="px-5 py-3 text-left whitespace-nowrap">{t['management.table.serial']}</th>
                  <th className="px-5 py-3 text-left whitespace-nowrap">{t['management.teacherLeaveApplications.colTeacher']}</th>
                  <th className="px-5 py-3 text-left whitespace-nowrap">{t['management.teachersOnLeave.colSchool']}</th>
                  <th className="px-5 py-3 text-left whitespace-nowrap">{t['management.teacherLeaveApplications.colFrom']}</th>
                  <th className="px-5 py-3 text-left whitespace-nowrap">{t['management.teacherLeaveApplications.colTo']}</th>
                  <th className="px-5 py-3 text-left whitespace-nowrap">{t['management.teacherLeaveApplications.colSubstitute']}</th>
                </tr>
              </thead>
              <tbody>
                {visibleApplications.map((application, index) => (
                  <tr key={application.id} className="border-t border-gray-100">
                    <td className="px-5 py-3.5 whitespace-nowrap text-gray-500">
                      {(currentPage - 1) * PAGE_SIZE + index + 1}
                    </td>
                    <td className="px-5 py-3.5 whitespace-nowrap font-medium text-gray-900">{application.teacher?.name}</td>
                    <td className="px-5 py-3.5 whitespace-nowrap text-gray-500">{application.teacher?.school_name ?? '—'}</td>
                    <td className="px-5 py-3.5 whitespace-nowrap text-gray-500">{application.from_date}</td>
                    <td className="px-5 py-3.5 whitespace-nowrap text-gray-500">{application.to_date}</td>
                    <td className="px-5 py-3.5 whitespace-nowrap text-gray-500">{application.delegate?.name ?? '—'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          <Pagination
            currentPage={currentPage}
            totalPages={totalPages}
            onPageChange={setPage}
            visibleCount={visibleApplications.length}
            total={filteredApplications.length}
            showingLabel={t['management.table.showing']}
            ofLabel={t['management.table.of']}
            resultsLabel={t['management.table.results']}
            previousLabel={t['management.table.prev']}
            nextLabel={t['management.table.next']}
          />
        </>
      )}
    </section>
  )
}
