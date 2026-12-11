import { useEffect, useMemo, useState } from 'react'
import { Link } from 'react-router-dom'
import { listMyTeacherTrainingCertificates, listMyTeacherTrainingCourses, type TeacherTrainingMyCourse } from '@nep/api-client'
import { useAuth } from '@nep/auth'
import { useLocale } from '../lib/locale'
import { pickLocalized } from '@nep/i18n'
import Pagination from '../components/Pagination'

const PAGE_SIZE = 10

type StatusFilter = 'completed' | 'in_progress' | 'not_started'

/**
 * First row carrying each distinct, non-null level id — same technique
 * StudentsPage/ClassMaterialsPage use to turn a flat list into cascading
 * filter options without a dedicated endpoint per level.
 */
function uniqueLevels(courses: TeacherTrainingMyCourse[]): TeacherTrainingMyCourse['level'][] {
  const seen = new Set<number>()
  const result: TeacherTrainingMyCourse['level'][] = []

  for (const course of courses) {
    if (seen.has(course.level.id)) continue
    seen.add(course.level.id)
    result.push(course.level)
  }

  return result
}

function courseStatus(course: TeacherTrainingMyCourse): StatusFilter {
  if (course.completed) return 'completed'
  return course.video_progress_percent > 0 ? 'in_progress' : 'not_started'
}

const EXAM_STATUS_BADGE: Record<NonNullable<TeacherTrainingMyCourse['exam_status']>, string> = {
  passed: 'bg-success-50 text-success-600',
  failed: 'bg-danger-50 text-danger-600',
  not_attempted: 'bg-gray-100 text-gray-500',
}

// today's date as 'YYYY-MM-DD', comparable directly against to_date since
// both are plain ISO date strings — no Date parsing/timezone involved.
const todayIso = new Date().toISOString().slice(0, 10)

const selectClass =
  'h-11 min-w-[9rem] rounded-md border border-gray-200 bg-white px-3 text-sm text-gray-800 outline-none transition-colors focus:border-primary-500'

export default function MyTrainingCoursesPage() {
  const { t, locale } = useLocale()
  const { token } = useAuth()

  const examStatusLabel: Record<NonNullable<TeacherTrainingMyCourse['exam_status']>, string> = {
    passed: t['teacher.training.examStatusPassed'],
    failed: t['teacher.training.examStatusFailed'],
    not_attempted: t['teacher.training.examStatusNotAttempted'],
  }
  const [courses, setCourses] = useState<TeacherTrainingMyCourse[]>([])
  const [loading, setLoading] = useState(true)
  // course_id -> certificate id, so a completed row can link straight to
  // its own certificate without the user going through "My Certificates".
  const [certificateIdByCourseId, setCertificateIdByCourseId] = useState<Record<number, number>>({})

  const [search, setSearch] = useState('')
  const [levelFilter, setLevelFilter] = useState<number | null>(null)
  const [statusFilter, setStatusFilter] = useState<StatusFilter | null>(null)
  const [page, setPage] = useState(1)

  useEffect(() => {
    if (!token) return
    listMyTeacherTrainingCourses(token)
      .then((result) => setCourses(result.data))
      .catch(() => setCourses([]))
      .finally(() => setLoading(false))

    listMyTeacherTrainingCertificates(token)
      .then((result) =>
        setCertificateIdByCourseId(
          Object.fromEntries(result.data.map((certificate) => [certificate.teacher_training_course_id, certificate.id])),
        ),
      )
      .catch(() => setCertificateIdByCourseId({}))
  }, [token])

  const levelOptions = useMemo(() => uniqueLevels(courses), [courses])

  const filteredCourses = useMemo(() => {
    const query = search.trim().toLowerCase()

    return courses.filter((course) => {
      if (levelFilter !== null && course.level.id !== levelFilter) return false
      if (statusFilter !== null && courseStatus(course) !== statusFilter) return false
      if (query && !pickLocalized(locale, course.title, course.bn_title).toLowerCase().includes(query)) return false
      return true
    })
  }, [courses, search, levelFilter, statusFilter, locale])

  const totalPages = Math.max(1, Math.ceil(filteredCourses.length / PAGE_SIZE))
  const currentPage = Math.min(page, totalPages)
  const visibleCourses = filteredCourses.slice((currentPage - 1) * PAGE_SIZE, currentPage * PAGE_SIZE)

  return (
    <div className="flex flex-col gap-4 px-4 py-6 lg:px-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-xl font-semibold text-gray-900">{t['teacher.training.title']}</h1>
        <Link
          to="/training/certificates"
          className="inline-flex min-h-11 items-center text-sm font-semibold text-primary-700 underline"
        >
          {t['teacher.training.myCertificates']}
        </Link>
      </div>

      {loading && <p className="text-sm text-gray-500">{t['teacher.training.loading']}</p>}

      {!loading && courses.length === 0 && (
        <p className="rounded-md bg-white p-5 text-sm text-gray-500 shadow-sm">{t['teacher.training.empty']}</p>
      )}

      {!loading && courses.length > 0 && (
        <>
          <div className="flex flex-wrap items-center gap-3 rounded-md bg-white p-4 shadow-sm">
            <input
              type="search"
              placeholder={t['teacher.training.searchPlaceholder']}
              className="h-11 min-w-[220px] flex-1 rounded-md border border-gray-200 bg-white px-3 text-sm text-gray-800 outline-none transition-colors focus:border-primary-500"
              value={search}
              onChange={(event) => {
                setSearch(event.target.value)
                setPage(1)
              }}
            />

            <select
              className={selectClass}
              value={levelFilter ?? ''}
              onChange={(event) => {
                setLevelFilter(event.target.value ? Number(event.target.value) : null)
                setPage(1)
              }}
            >
              <option value="">{t['teacher.training.allLevels']}</option>
              {levelOptions.map((level) => (
                <option key={level.id} value={level.id}>
                  {pickLocalized(locale, level.name, level.bn_name)}
                </option>
              ))}
            </select>

            <select
              className={selectClass}
              value={statusFilter ?? ''}
              onChange={(event) => {
                setStatusFilter(event.target.value ? (event.target.value as StatusFilter) : null)
                setPage(1)
              }}
            >
              <option value="">{t['teacher.training.allStatus']}</option>
              <option value="completed">{t['teacher.training.completed']}</option>
              <option value="in_progress">{t['teacher.training.statusInProgress']}</option>
              <option value="not_started">{t['teacher.training.statusNotStarted']}</option>
            </select>
          </div>

          {filteredCourses.length === 0 && (
            <p className="rounded-md bg-white p-5 text-sm text-gray-500 shadow-sm">{t['teacher.training.noMatches']}</p>
          )}

          {filteredCourses.length > 0 && (
            <>
              <div className="overflow-x-auto rounded-md bg-white shadow-sm">
                <table className="w-full min-w-[40rem] text-sm">
                  <thead className="bg-primary-50 text-xs font-medium tracking-wide text-gray-500 uppercase">
                    <tr>
                      <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.training.colTitle']}</th>
                      <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.training.colLevel']}</th>
                      <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.training.colValidity']}</th>
                      <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.training.colProgress']}</th>
                      <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.training.colExamStatus']}</th>
                      <th className="px-5 py-3 text-left whitespace-nowrap">{t['management.table.actions']}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {visibleCourses.map((course) => (
                      <tr key={course.id} className="border-t border-gray-100">
                        <td className="px-5 py-3.5 whitespace-nowrap font-medium text-gray-900">
                          {pickLocalized(locale, course.title, course.bn_title)}
                        </td>
                        <td className="px-5 py-3.5 whitespace-nowrap text-gray-700">
                          {pickLocalized(locale, course.level.name, course.level.bn_name)}
                        </td>
                        <td className="px-5 py-3.5 whitespace-nowrap text-gray-700">
                          {course.from_date || course.to_date ? (
                            <div className="flex items-center gap-1.5">
                              <span>
                                {course.from_date ?? '—'} - {course.to_date ?? '—'}
                              </span>
                              {course.to_date !== null && course.to_date < todayIso && (
                                <span className="rounded-sm bg-danger-50 px-1.5 py-0.5 text-xs font-medium text-danger-600">
                                  {t['teacher.training.expired']}
                                </span>
                              )}
                            </div>
                          ) : (
                            '—'
                          )}
                        </td>
                        <td className="px-5 py-3.5 whitespace-nowrap">
                          <div className="flex items-center gap-2">
                            <div className="h-2 w-28 rounded-full bg-gray-100">
                              <div
                                className="h-2 rounded-full bg-primary-500"
                                style={{ width: `${course.video_progress_percent}%` }}
                              />
                            </div>
                            <span className="text-xs text-gray-500">{course.video_progress_percent}%</span>
                            {course.completed && (
                              <span className="text-xs font-semibold text-success-600">{t['teacher.training.completed']}</span>
                            )}
                          </div>
                        </td>
                        <td className="px-5 py-3.5 whitespace-nowrap">
                          {course.exam_status === null ? (
                            '—'
                          ) : (
                            <span className={`rounded-sm px-2 py-0.5 text-xs font-medium ${EXAM_STATUS_BADGE[course.exam_status]}`}>
                              {examStatusLabel[course.exam_status]}
                            </span>
                          )}
                        </td>
                        <td className="px-5 py-3.5 whitespace-nowrap">
                          <div className="flex items-center gap-1">
                            <Link
                              to={`/training/${course.id}`}
                              aria-label={t['management.table.view']}
                              title={t['management.table.view']}
                              className="inline-flex h-11 w-11 cursor-pointer items-center justify-center text-gray-500 transition-colors hover:text-primary-500"
                            >
                              <span className="material-symbols-outlined !text-[18px]">visibility</span>
                            </Link>
                            {certificateIdByCourseId[course.id] !== undefined && (
                              <Link
                                to={`/training/certificates/${certificateIdByCourseId[course.id]}`}
                                aria-label={t['teacher.training.viewCertificate']}
                                title={t['teacher.training.viewCertificate']}
                                className="inline-flex h-11 w-11 cursor-pointer items-center justify-center text-gray-500 transition-colors hover:text-primary-500"
                              >
                                <span className="material-symbols-outlined !text-[18px]">workspace_premium</span>
                              </Link>
                            )}
                          </div>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>

              <Pagination
                currentPage={currentPage}
                totalPages={totalPages}
                onPageChange={setPage}
                visibleCount={visibleCourses.length}
                total={filteredCourses.length}
                showingLabel={t['management.table.showing']}
                ofLabel={t['management.table.of']}
                resultsLabel={t['management.table.results']}
                previousLabel={t['teacher.students.previousPage']}
                nextLabel={t['teacher.students.nextPage']}
              />
            </>
          )}
        </>
      )}
    </div>
  )
}
