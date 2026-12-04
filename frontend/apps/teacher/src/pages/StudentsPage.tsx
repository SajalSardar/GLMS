import { useEffect, useMemo, useState, type ReactNode } from 'react'
import { listMyStudents, type TeacherStudent, type TeacherStudentGuardian } from '@ttla/api-client'
import { useAuth } from '@ttla/auth'
import { useLocale } from '../lib/locale'
import Pagination from '../components/Pagination'

const PAGE_SIZE = 20

function initials(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean)
  if (parts.length === 0) return '?'
  return parts
    .slice(0, 2)
    .map((part) => part[0]!.toUpperCase())
    .join('')
}

// Read-only label/value pair — same shape as the Management Portal's own
// StudentDetailPage Field component, just not editable here.
function Field({ label, value, className }: { label: string; value: ReactNode; className?: string }) {
  return (
    <div className={`flex flex-col gap-1${className ? ` ${className}` : ''}`}>
      <span className="text-xs text-gray-500">{label}</span>
      <span className="text-sm font-medium text-gray-800">{value}</span>
    </div>
  )
}

function SectionCard({ icon, title, children }: { icon: string; title: string; children: ReactNode }) {
  return (
    <div className="rounded-md bg-white p-5 shadow-sm">
      <div className="mb-4 flex items-center gap-2">
        <span className="material-symbols-outlined !text-[20px] text-primary-500">{icon}</span>
        <h3 className="text-base font-semibold text-gray-800">{title}</h3>
      </div>
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">{children}</div>
    </div>
  )
}

function GuardianRow({ guardian }: { guardian: TeacherStudentGuardian }) {
  const { t } = useLocale()
  const RELATION_LABEL: Record<string, string> = {
    father: t['management.relation.father'],
    mother: t['management.relation.mother'],
    guardian: t['management.relation.guardian'],
    other: t['management.relation.other'],
  }

  return (
    <div className="flex items-center justify-between gap-3 rounded-md border border-gray-100 px-4 py-3 sm:col-span-2">
      <div>
        <p className="text-sm font-medium text-gray-800">
          {guardian.name}
          {guardian.bn_name && <span className="ml-1 text-gray-500">({guardian.bn_name})</span>}
          {guardian.is_primary && (
            <span className="ml-2 rounded-full bg-primary-50 px-2 py-0.5 text-xs font-medium text-primary-600">
              {t['management.studentDetail.primaryBadge']}
            </span>
          )}
        </p>
        <p className="text-xs text-gray-500">
          {RELATION_LABEL[guardian.relation] ?? guardian.relation} • {guardian.phone}
          {guardian.email ? ` • ${guardian.email}` : ''}
        </p>
      </div>
    </div>
  )
}

function StudentDetailModal({ student, onClose }: { student: TeacherStudent; onClose: () => void }) {
  const { t } = useLocale()
  const GENDER_LABEL: Record<string, string> = {
    male: t['teacher.students.genderMale'],
    female: t['teacher.students.genderFemale'],
    other: t['teacher.students.genderOther'],
  }

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/45 p-5" onClick={onClose}>
      <div
        className="flex max-h-[calc(100vh-2.5rem)] w-full max-w-2xl flex-col overflow-hidden rounded-md bg-white shadow-2xl"
        role="dialog"
        aria-modal="true"
        aria-label={student.name ?? t['management.table.view']}
        onClick={(event) => event.stopPropagation()}
      >
        <div className="flex items-center justify-between border-b border-gray-100 px-5 py-4">
          <h3 className="text-base font-semibold text-gray-800">{student.name ?? '—'}</h3>
          <button
            type="button"
            className="flex min-h-11 min-w-11 cursor-pointer items-center justify-center text-xl leading-none text-gray-400 transition-colors hover:text-gray-600"
            onClick={onClose}
            aria-label={t['management.table.close']}
          >
            ×
          </button>
        </div>

        <div className="flex flex-col gap-4 overflow-y-auto p-5">
          <div className="flex flex-col items-center gap-4 rounded-md bg-gray-50 p-5 sm:flex-row sm:gap-6">
            <span className="flex h-16 w-16 shrink-0 items-center justify-center rounded-full bg-primary-50 text-lg font-semibold text-primary-600">
              {initials(student.name ?? '?')}
            </span>
            <div className="text-center sm:text-left">
              <p className="text-base font-semibold text-gray-800">{student.name ?? '—'}</p>
              <p className="text-sm text-gray-500">
                {[student.class_name, student.class_version, student.shift, student.section_name].filter(Boolean).join(' • ')}
              </p>
            </div>
          </div>

          <SectionCard icon="badge" title={t['management.studentDetail.accountSection']}>
            <Field label={t['management.fields.name']} value={student.name ?? '—'} />
            <Field label={t['management.fields.bnName']} value={student.bn_name ?? '—'} />
            <Field label={t['management.fields.email']} value={student.email ?? '—'} />
            <Field label={t['management.fields.phone']} value={student.phone ?? '—'} />
            <Field label={t['management.fields.school']} value={student.school_name ?? '—'} />
            <Field label={t['management.fields.district']} value={student.district_name ?? '—'} />
          </SectionCard>

          <SectionCard icon="school" title={t['management.studentDetail.profileSection']}>
            <Field label={t['management.fields.class']} value={student.class_name ?? '—'} />
            <Field label={t['management.fields.classVersion']} value={student.class_version ?? '—'} />
            <Field label={t['management.fields.shift']} value={student.shift ?? '—'} />
            <Field label={t['management.fields.section']} value={student.section_name ?? '—'} />
            <Field label={t['management.fields.studentId']} value={student.student_id ?? '—'} />
            <Field label={t['management.fields.rollNumber']} value={student.roll_number ?? '—'} />
            <Field label={t['management.fields.admissionDate']} value={student.admission_date ?? '—'} />
            <Field label={t['management.fields.dateOfBirth']} value={student.date_of_birth ?? '—'} />
            <Field label={t['management.fields.gender']} value={student.gender ? (GENDER_LABEL[student.gender] ?? student.gender) : '—'} />
            <Field label={t['management.fields.bloodGroup']} value={student.blood_group ?? '—'} />
            <Field label={t['management.fields.presentAddress']} value={student.present_address ?? '—'} className="sm:col-span-2" />
            <Field label={t['management.fields.permanentAddress']} value={student.permanent_address ?? '—'} className="sm:col-span-2" />
          </SectionCard>

          <SectionCard icon="group" title={t['management.studentDetail.guardiansSection']}>
            {student.guardians.length === 0 ? (
              <p className="col-span-1 text-sm text-gray-500 sm:col-span-2">{t['management.studentDetail.noGuardiansYet']}</p>
            ) : (
              student.guardians.map((guardian) => <GuardianRow key={guardian.id} guardian={guardian} />)
            )}
          </SectionCard>
        </div>
      </div>
    </div>
  )
}

/**
 * First row carrying each distinct, non-null key — same technique
 * AttendancePage/ClassMaterialsPage use to turn a flat list into cascading
 * filter options without a dedicated endpoint per level.
 */
function uniqueByKey<T, K>(items: T[], keyFn: (item: T) => K | null): T[] {
  const seen = new Set<K>()
  const result: T[] = []

  for (const item of items) {
    const key = keyFn(item)
    if (key === null || seen.has(key)) continue
    seen.add(key)
    result.push(item)
  }

  return result
}

const selectClass =
  'h-11 min-w-[9rem] rounded-md border border-gray-200 bg-white px-3 text-sm text-gray-800 outline-none transition-colors focus:border-primary-500'

export default function StudentsPage() {
  const { t } = useLocale()
  const GENDER_LABEL: Record<string, string> = {
    male: t['teacher.students.genderMale'],
    female: t['teacher.students.genderFemale'],
    other: t['teacher.students.genderOther'],
  }

  const { token } = useAuth()

  const [loading, setLoading] = useState(true)
  const [students, setStudents] = useState<TeacherStudent[]>([])
  const [search, setSearch] = useState('')
  const [classFilter, setClassFilter] = useState<number | null>(null)
  const [classVersionFilter, setClassVersionFilter] = useState<number | null>(null)
  const [shiftFilter, setShiftFilter] = useState<number | null>(null)
  const [sectionFilter, setSectionFilter] = useState<number | null>(null)
  const [page, setPage] = useState(1)
  const [viewingStudent, setViewingStudent] = useState<TeacherStudent | null>(null)

  useEffect(() => {
    if (!token) return
    let active = true
    setLoading(true)

    listMyStudents(token)
      .then((result) => {
        if (active) setStudents(result.data)
      })
      .catch(() => {
        if (active) setStudents([])
      })
      .finally(() => {
        if (active) setLoading(false)
      })

    return () => {
      active = false
    }
  }, [token])

  // Class -> Version -> Shift -> Section, each level's options narrowed by
  // the ones already picked above it — same cascade ClassMaterialsPage's
  // Class/Subject/Chapter filters use, just one level deeper.
  const classOptions = useMemo(
    () => uniqueByKey(students, (row) => row.class_id).map((row) => ({ id: row.class_id as number, name: row.class_name })),
    [students],
  )

  const classVersionOptions = useMemo(
    () =>
      uniqueByKey(
        students.filter((row) => classFilter === null || row.class_id === classFilter),
        (row) => row.class_version_id,
      ).map((row) => ({ id: row.class_version_id as number, name: row.class_version })),
    [students, classFilter],
  )

  const shiftOptions = useMemo(
    () =>
      uniqueByKey(
        students.filter(
          (row) =>
            (classFilter === null || row.class_id === classFilter) &&
            (classVersionFilter === null || row.class_version_id === classVersionFilter),
        ),
        (row) => row.shift_id,
      ).map((row) => ({ id: row.shift_id as number, name: row.shift })),
    [students, classFilter, classVersionFilter],
  )

  const sectionOptions = useMemo(
    () =>
      uniqueByKey(
        students.filter(
          (row) =>
            (classFilter === null || row.class_id === classFilter) &&
            (classVersionFilter === null || row.class_version_id === classVersionFilter) &&
            (shiftFilter === null || row.shift_id === shiftFilter),
        ),
        (row) => row.section_id,
      ).map((row) => ({ id: row.section_id as number, name: row.section_name })),
    [students, classFilter, classVersionFilter, shiftFilter],
  )

  const filteredStudents = useMemo(() => {
    const query = search.trim().toLowerCase()

    return students.filter((row) => {
      if (classFilter !== null && row.class_id !== classFilter) return false
      if (classVersionFilter !== null && row.class_version_id !== classVersionFilter) return false
      if (shiftFilter !== null && row.shift_id !== shiftFilter) return false
      if (sectionFilter !== null && row.section_id !== sectionFilter) return false
      if (query && !`${row.name ?? ''} ${row.phone ?? ''}`.toLowerCase().includes(query)) return false
      return true
    })
  }, [students, search, classFilter, classVersionFilter, shiftFilter, sectionFilter])

  const totalPages = Math.max(1, Math.ceil(filteredStudents.length / PAGE_SIZE))
  const currentPage = Math.min(page, totalPages)
  const visibleStudents = filteredStudents.slice((currentPage - 1) * PAGE_SIZE, currentPage * PAGE_SIZE)

  return (
    <section className="px-4 py-6 lg:px-6">
      <div>
        <h1 className="text-2xl font-bold text-primary-700">{t['teacher.students.title']}</h1>
        <p className="mt-1 text-sm text-gray-500">{t['teacher.students.subtitle']}</p>
      </div>

      {loading && <p className="mt-6 text-sm text-gray-500">{t['teacher.students.loading']}</p>}

      {!loading && students.length === 0 && <p className="mt-6 text-sm text-gray-500">{t['teacher.students.empty']}</p>}

      {!loading && students.length > 0 && (
        <>
          <div className="mt-4 flex flex-wrap items-center gap-3 rounded-md bg-white p-4 shadow-sm">
            <input
              type="search"
              placeholder={t['teacher.students.searchPlaceholder']}
              className="h-11 min-w-[220px] flex-1 rounded-md border border-gray-200 bg-white px-3 text-sm text-gray-800 outline-none transition-colors focus:border-primary-500"
              value={search}
              onChange={(event) => {
                setSearch(event.target.value)
                setPage(1)
              }}
            />

            <select
              className={selectClass}
              value={classFilter ?? ''}
              onChange={(event) => {
                setClassFilter(event.target.value ? Number(event.target.value) : null)
                setClassVersionFilter(null)
                setShiftFilter(null)
                setSectionFilter(null)
                setPage(1)
              }}
            >
              <option value="">{t['teacher.students.allClasses']}</option>
              {classOptions.map((option) => (
                <option key={option.id} value={option.id}>
                  {option.name}
                </option>
              ))}
            </select>

            <select
              className={selectClass}
              value={classVersionFilter ?? ''}
              onChange={(event) => {
                setClassVersionFilter(event.target.value ? Number(event.target.value) : null)
                setShiftFilter(null)
                setSectionFilter(null)
                setPage(1)
              }}
            >
              <option value="">{t['teacher.students.allClassVersions']}</option>
              {classVersionOptions.map((option) => (
                <option key={option.id} value={option.id}>
                  {option.name}
                </option>
              ))}
            </select>

            <select
              className={selectClass}
              value={shiftFilter ?? ''}
              onChange={(event) => {
                setShiftFilter(event.target.value ? Number(event.target.value) : null)
                setSectionFilter(null)
                setPage(1)
              }}
            >
              <option value="">{t['teacher.students.allShifts']}</option>
              {shiftOptions.map((option) => (
                <option key={option.id} value={option.id}>
                  {option.name}
                </option>
              ))}
            </select>

            <select
              className={selectClass}
              value={sectionFilter ?? ''}
              onChange={(event) => {
                setSectionFilter(event.target.value ? Number(event.target.value) : null)
                setPage(1)
              }}
            >
              <option value="">{t['teacher.students.allSections']}</option>
              {sectionOptions.map((option) => (
                <option key={option.id} value={option.id}>
                  {option.name}
                </option>
              ))}
            </select>
          </div>

          {filteredStudents.length === 0 && (
            <p className="mt-6 text-sm text-gray-500">{t['teacher.students.noMatches']}</p>
          )}

          {filteredStudents.length > 0 && (
            <>
              <div className="mt-4 overflow-x-auto rounded-md bg-white shadow-sm">
                <table className="w-full min-w-[52rem] text-sm">
                  <thead className="bg-primary-50 text-xs font-medium tracking-wide text-gray-500 uppercase">
                    <tr>
                      <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.students.colRoll']}</th>
                      <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.students.colName']}</th>
                      <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.students.colClass']}</th>
                      <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.students.colClassVersion']}</th>
                      <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.students.colShift']}</th>
                      <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.students.colSection']}</th>
                      <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.students.colGender']}</th>
                      <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.students.colPhone']}</th>
                      <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.students.colActions']}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {visibleStudents.map((row) => (
                      <tr key={row.student_profile_id} className="border-t border-gray-100">
                        <td className="px-5 py-3.5 whitespace-nowrap text-gray-500">{row.roll_number ?? '—'}</td>
                        <td className="px-5 py-3.5 whitespace-nowrap font-medium text-gray-900">{row.name ?? '—'}</td>
                        <td className="px-5 py-3.5 whitespace-nowrap text-gray-700">{row.class_name ?? '—'}</td>
                        <td className="px-5 py-3.5 whitespace-nowrap text-gray-700">{row.class_version ?? '—'}</td>
                        <td className="px-5 py-3.5 whitespace-nowrap text-gray-700">{row.shift ?? '—'}</td>
                        <td className="px-5 py-3.5 whitespace-nowrap text-gray-700">{row.section_name ?? '—'}</td>
                        <td className="px-5 py-3.5 whitespace-nowrap text-gray-700">{row.gender ? GENDER_LABEL[row.gender] ?? row.gender : '—'}</td>
                        <td className="px-5 py-3.5 whitespace-nowrap text-gray-700">{row.phone ?? '—'}</td>
                        <td className="px-5 py-3.5 whitespace-nowrap">
                          <button
                            type="button"
                            onClick={() => setViewingStudent(row)}
                            aria-label={t['management.table.view']}
                            title={t['management.table.view']}
                            className="inline-flex h-11 w-11 cursor-pointer items-center justify-center text-gray-500 transition-colors hover:text-primary-500"
                          >
                            <span className="material-symbols-outlined !text-[18px]">visibility</span>
                          </button>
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
                visibleCount={visibleStudents.length}
                total={filteredStudents.length}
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

      {viewingStudent && <StudentDetailModal student={viewingStudent} onClose={() => setViewingStudent(null)} />}
    </section>
  )
}
