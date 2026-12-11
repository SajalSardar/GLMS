import { useEffect, useMemo, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useAuth } from '@nep/auth'
import { pickLocalized } from '@nep/i18n'
import { ownStudentDashboard } from '../../lib/resolveContent'
import { useActiveStudentProfile } from '../../lib/useActiveStudentProfile'
import { useLocale } from '../../lib/locale'
import Pagination from './components/Pagination'

const PAGE_SIZE = 10

interface UntakenExamRow {
  examId: number
  examName: string
  subjectName: string
}

interface TakenExamRow {
  examId: number
  examName: string
  subjectName: string
  bestScore: number | null
  totalPossibleMarks: number | null
  passed: boolean | null
}

function uniqueSubjectNames(rows: Array<{ subjectName: string }>): string[] {
  const seen = new Set<string>()
  const result: string[] = []

  for (const row of rows) {
    if (seen.has(row.subjectName)) continue
    seen.add(row.subjectName)
    result.push(row.subjectName)
  }

  return result
}

function InfoAlert({ message }: { message: string }) {
  return (
    <div className="mt-6 flex items-center gap-3 rounded-lg border border-primary-200 bg-primary-50 px-4 py-3 text-sm font-medium text-primary-700">
      <svg
        width={20}
        height={20}
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        strokeWidth={1.8}
        strokeLinecap="round"
        strokeLinejoin="round"
        aria-hidden="true"
        className="flex-shrink-0"
      >
        <circle cx="12" cy="12" r="9" />
        <path d="M12 11v5" />
        <circle cx="12" cy="8" r="0.1" fill="currentColor" stroke="currentColor" strokeWidth={2.4} />
      </svg>
      <p>{message}</p>
    </div>
  )
}

export default function ClassExamsPage() {
  const { t, locale } = useLocale()
  const { token } = useAuth()
  const { studentProfileId, isGuardian } = useActiveStudentProfile()
  const navigate = useNavigate()

  const [loading, setLoading] = useState(true)
  const [noClass, setNoClass] = useState(false)
  const [untakenExams, setUntakenExams] = useState<UntakenExamRow[]>([])
  const [takenExams, setTakenExams] = useState<TakenExamRow[]>([])
  const [untakenPage, setUntakenPage] = useState(1)
  const [takenPage, setTakenPage] = useState(1)

  const [untakenSearch, setUntakenSearch] = useState('')
  const [untakenSubjectFilter, setUntakenSubjectFilter] = useState('')
  const [takenSearch, setTakenSearch] = useState('')
  const [takenSubjectFilter, setTakenSubjectFilter] = useState('')
  const [takenResultFilter, setTakenResultFilter] = useState<'' | 'passed' | 'failed' | 'not_graded'>('')

  useEffect(() => {
    if (!token || !studentProfileId) return

    let active = true
    setLoading(true)

    ownStudentDashboard(studentProfileId, token)
      .then((dashboard) => {
        if (!active) return

        if (!dashboard || dashboard.class_version_id === null) {
          setNoClass(true)
          setUntakenExams([])
          setTakenExams([])
          return
        }

        // StudentDashboardBuilder already scoped this list to the
        // student's own class_version_id/academic_year_id and excluded
        // practice exams, so no further filtering is needed here —
        // "untaken" just means never attempted (attempts_used === 0).
        const untaken: UntakenExamRow[] = []
        const taken: TakenExamRow[] = []

        for (const subject of dashboard.subjects) {
          const subjectName = pickLocalized(locale, subject.subject_name, subject.subject_bn_name)

          for (const exam of subject.exams) {
            const examName = pickLocalized(locale, exam.exam_name, exam.exam_bn_name)

            if (exam.attempts_used === 0) {
              untaken.push({ examId: exam.exam_id, examName, subjectName })
            } else {
              taken.push({
                examId: exam.exam_id,
                examName,
                subjectName,
                bestScore: exam.best_score,
                totalPossibleMarks: exam.total_possible_marks,
                passed: exam.passed,
              })
            }
          }
        }

        setUntakenExams(untaken)
        setTakenExams(taken)
      })
      .catch(() => {
        if (active) {
          setUntakenExams([])
          setTakenExams([])
        }
      })
      .finally(() => {
        if (active) setLoading(false)
      })

    return () => {
      active = false
    }
  }, [token, studentProfileId, locale])

  const untakenSubjectOptions = useMemo(() => uniqueSubjectNames(untakenExams), [untakenExams])
  const takenSubjectOptions = useMemo(() => uniqueSubjectNames(takenExams), [takenExams])

  const filteredUntakenExams = useMemo(() => {
    const query = untakenSearch.trim().toLowerCase()

    return untakenExams.filter((exam) => {
      if (untakenSubjectFilter && exam.subjectName !== untakenSubjectFilter) return false
      if (query && !exam.examName.toLowerCase().includes(query)) return false
      return true
    })
  }, [untakenExams, untakenSearch, untakenSubjectFilter])

  const filteredTakenExams = useMemo(() => {
    const query = takenSearch.trim().toLowerCase()

    return takenExams.filter((exam) => {
      if (takenSubjectFilter && exam.subjectName !== takenSubjectFilter) return false
      if (takenResultFilter === 'passed' && exam.passed !== true) return false
      if (takenResultFilter === 'failed' && exam.passed !== false) return false
      if (takenResultFilter === 'not_graded' && exam.passed !== null) return false
      if (query && !exam.examName.toLowerCase().includes(query)) return false
      return true
    })
  }, [takenExams, takenSearch, takenSubjectFilter, takenResultFilter])

  const untakenTotalPages = Math.max(1, Math.ceil(filteredUntakenExams.length / PAGE_SIZE))
  const untakenCurrentPage = Math.min(untakenPage, untakenTotalPages)
  const pagedUntakenExams = filteredUntakenExams.slice((untakenCurrentPage - 1) * PAGE_SIZE, untakenCurrentPage * PAGE_SIZE)

  const takenTotalPages = Math.max(1, Math.ceil(filteredTakenExams.length / PAGE_SIZE))
  const takenCurrentPage = Math.min(takenPage, takenTotalPages)
  const pagedTakenExams = filteredTakenExams.slice((takenCurrentPage - 1) * PAGE_SIZE, takenCurrentPage * PAGE_SIZE)

  return (
    <section className="px-4 py-6 lg:px-6">
      <h1 className="text-2xl font-bold text-primary-800">{t['student.classExams.title']}</h1>

      {loading && <p className="mt-6 text-sm text-primary-600">{t['student.classExams.loading']}</p>}

      {!loading && noClass && <InfoAlert message={t['student.classExams.noClass']} />}

      {/* A guardian can see which exams their child HAS taken (below),
         but never the "not yet attempted, start now" list/button — that
         action belongs to the student alone. */}
      {!loading && !noClass && !isGuardian && untakenExams.length === 0 && <InfoAlert message={t['student.classExams.empty']} />}

      {!loading && !noClass && isGuardian && takenExams.length === 0 && (
        <InfoAlert message={t['student.classExams.emptyGuardian']} />
      )}

      {!loading && !noClass && !isGuardian && untakenExams.length > 0 && (
        <>
          <div className="mt-6 flex flex-wrap items-center gap-3 rounded-md bg-white p-4 shadow-sm">
            <input
              type="search"
              placeholder={t['student.classExams.searchPlaceholder']}
              className="h-11 min-w-[220px] flex-1 rounded-md border border-gray-200 bg-white px-3 text-sm text-gray-800 outline-none transition-colors focus:border-primary-500"
              value={untakenSearch}
              onChange={(event) => {
                setUntakenSearch(event.target.value)
                setUntakenPage(1)
              }}
            />

            <select
              className="h-11 min-w-[9rem] rounded-md border border-gray-200 bg-white px-3 text-sm text-gray-800 outline-none transition-colors focus:border-primary-500"
              value={untakenSubjectFilter}
              onChange={(event) => {
                setUntakenSubjectFilter(event.target.value)
                setUntakenPage(1)
              }}
            >
              <option value="">{t['student.classExams.allSubjects']}</option>
              {untakenSubjectOptions.map((subjectName) => (
                <option key={subjectName} value={subjectName}>
                  {subjectName}
                </option>
              ))}
            </select>
          </div>

          {filteredUntakenExams.length === 0 && (
            <p className="mt-3 rounded-md bg-white p-5 text-sm text-gray-500 shadow-sm">{t['student.classExams.noMatches']}</p>
          )}

          {filteredUntakenExams.length > 0 && (
          <>
          <div className="mt-3 overflow-x-auto rounded-md bg-white shadow-sm">
            <table className="w-full min-w-[32rem] text-sm">
              <thead className="bg-primary-50 text-xs font-medium tracking-wide text-gray-500 uppercase">
                <tr>
                  <th className="px-5 py-3 text-left whitespace-nowrap">{t['management.table.serial']}</th>
                  <th className="px-5 py-3 text-left whitespace-nowrap">{t['student.classExams.colExam']}</th>
                  <th className="px-5 py-3 text-left whitespace-nowrap">{t['student.classExams.colSubject']}</th>
                  <th className="px-5 py-3 text-left whitespace-nowrap">{t['student.classExams.colAction']}</th>
                </tr>
              </thead>
              <tbody>
                {pagedUntakenExams.map((exam, index) => (
                  <tr key={exam.examId} className="border-t border-gray-100">
                    <td className="px-5 py-3.5 whitespace-nowrap text-gray-500">
                      {(untakenCurrentPage - 1) * PAGE_SIZE + index + 1}
                    </td>
                    <td className="px-5 py-3.5 whitespace-nowrap">
                      <span className="font-medium text-primary-900">{exam.examName}</span>
                    </td>
                    <td className="px-5 py-3.5 whitespace-nowrap text-gray-500">{exam.subjectName}</td>
                    <td className="px-5 py-3.5 whitespace-nowrap">
                      <button
                        type="button"
                        onClick={() => navigate(`/exams/${exam.examId}`)}
                        className="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-md bg-primary-500 px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#EB1F27]"
                      >
                        {t['student.classExams.startExam']}
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          <Pagination
            currentPage={untakenCurrentPage}
            totalPages={untakenTotalPages}
            onPageChange={(targetPage) => setUntakenPage(targetPage)}
            visibleCount={pagedUntakenExams.length}
            total={filteredUntakenExams.length}
            showingLabel={t['management.table.showing']}
            ofLabel={t['management.table.of']}
            resultsLabel={t['management.table.results']}
            previousLabel={t['student.classExams.previousPage']}
            nextLabel={t['student.classExams.nextPage']}
          />
          </>
          )}
        </>
      )}

      {!loading && !noClass && takenExams.length > 0 && (
        <>
          <h2 className="mt-10 text-lg font-semibold text-primary-800">{t['student.classExams.takenTitle']}</h2>

          <div className="mt-3 flex flex-wrap items-center gap-3 rounded-md bg-white p-4 shadow-sm">
            <input
              type="search"
              placeholder={t['student.classExams.searchPlaceholder']}
              className="h-11 min-w-[220px] flex-1 rounded-md border border-gray-200 bg-white px-3 text-sm text-gray-800 outline-none transition-colors focus:border-primary-500"
              value={takenSearch}
              onChange={(event) => {
                setTakenSearch(event.target.value)
                setTakenPage(1)
              }}
            />

            <select
              className="h-11 min-w-[9rem] rounded-md border border-gray-200 bg-white px-3 text-sm text-gray-800 outline-none transition-colors focus:border-primary-500"
              value={takenSubjectFilter}
              onChange={(event) => {
                setTakenSubjectFilter(event.target.value)
                setTakenPage(1)
              }}
            >
              <option value="">{t['student.classExams.allSubjects']}</option>
              {takenSubjectOptions.map((subjectName) => (
                <option key={subjectName} value={subjectName}>
                  {subjectName}
                </option>
              ))}
            </select>

            <select
              className="h-11 min-w-[9rem] rounded-md border border-gray-200 bg-white px-3 text-sm text-gray-800 outline-none transition-colors focus:border-primary-500"
              value={takenResultFilter}
              onChange={(event) => {
                setTakenResultFilter(event.target.value as '' | 'passed' | 'failed' | 'not_graded')
                setTakenPage(1)
              }}
            >
              <option value="">{t['student.practiceExam.allResults']}</option>
              <option value="passed">{t['student.practiceExam.resultPassed']}</option>
              <option value="failed">{t['student.practiceExam.resultFailed']}</option>
              <option value="not_graded">{t['student.practiceExam.resultNotGraded']}</option>
            </select>
          </div>

          {filteredTakenExams.length === 0 && (
            <p className="mt-3 rounded-md bg-white p-5 text-sm text-gray-500 shadow-sm">{t['student.classExams.noMatches']}</p>
          )}

          {filteredTakenExams.length > 0 && (
          <>
          <div className="mt-3 overflow-x-auto rounded-md bg-white shadow-sm">
            <table className="w-full min-w-[32rem] text-sm">
              <thead className="bg-primary-50 text-xs font-medium tracking-wide text-gray-500 uppercase">
                <tr>
                  <th className="px-5 py-3 text-left whitespace-nowrap">{t['management.table.serial']}</th>
                  <th className="px-5 py-3 text-left whitespace-nowrap">{t['student.classExams.colExam']}</th>
                  <th className="px-5 py-3 text-left whitespace-nowrap">{t['student.classExams.colSubject']}</th>
                  <th className="px-5 py-3 text-left whitespace-nowrap">{t['student.classExams.colScore']}</th>
                  <th className="px-5 py-3 text-left whitespace-nowrap">{t['student.classExams.colResult']}</th>
                </tr>
              </thead>
              <tbody>
                {pagedTakenExams.map((exam, index) => (
                  <tr key={exam.examId} className="border-t border-gray-100">
                    <td className="px-5 py-3.5 whitespace-nowrap text-gray-500">
                      {(takenCurrentPage - 1) * PAGE_SIZE + index + 1}
                    </td>
                    <td className="px-5 py-3.5 whitespace-nowrap">
                      <span className="font-medium text-primary-900">{exam.examName}</span>
                    </td>
                    <td className="px-5 py-3.5 whitespace-nowrap text-gray-500">{exam.subjectName}</td>
                    <td className="px-5 py-3.5 whitespace-nowrap text-gray-500">
                      {exam.bestScore ?? 0} / {exam.totalPossibleMarks ?? 0}
                    </td>
                    <td className="px-5 py-3.5 whitespace-nowrap">
                      {exam.passed === null ? (
                        <span className="text-gray-500">—</span>
                      ) : (
                        <span
                          className={`rounded-sm px-2 py-0.5 text-xs font-medium ${
                            exam.passed ? 'bg-success-50 text-success-600' : 'bg-danger-50 text-danger-600'
                          }`}
                        >
                          {exam.passed ? t['student.exams.passed'] : t['student.exams.failed']}
                        </span>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          <Pagination
            currentPage={takenCurrentPage}
            totalPages={takenTotalPages}
            onPageChange={(targetPage) => setTakenPage(targetPage)}
            visibleCount={pagedTakenExams.length}
            total={filteredTakenExams.length}
            showingLabel={t['management.table.showing']}
            ofLabel={t['management.table.of']}
            resultsLabel={t['management.table.results']}
            previousLabel={t['student.classExams.previousPage']}
            nextLabel={t['student.classExams.nextPage']}
          />
          </>
          )}
        </>
      )}
    </section>
  )
}
