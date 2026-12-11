import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import {
  createTeacherTrainingCourse,
  deleteTeacherTrainingCourse,
  listTeacherTrainingCourseLevels,
  listTeacherTrainingCourses,
  updateTeacherTrainingCourse,
  type TeacherTrainingCourse,
  type TeacherTrainingCourseLevel,
  type TeacherTrainingCoursePayload,
} from '@nep/api-client'
import { useAuth } from '@nep/auth'
import { getCommonStrings } from '@nep/i18n'
import DatePickerField from '../components/DatePickerField'
import GeoCrudTable, { GeoField, toSinglePage, type GeoColumn } from '../components/GeoCrudTable'
import { inputClass } from '../components/styles'

const t = getCommonStrings('en')
const CURRENT_YEAR = new Date().getFullYear()

const STATUS_OPTIONS: Array<{ id: number; value: TeacherTrainingCourse['status']; label: string }> = [
  { id: 1, value: 'draft', label: t['management.teacherTraining.statusDraft'] },
  { id: 2, value: 'published', label: t['management.teacherTraining.statusPublished'] },
  { id: 3, value: 'archived', label: t['management.teacherTraining.statusArchived'] },
]

const initialValues = {
  teacher_training_course_level_id: '',
  title: '',
  bn_title: '',
  description: '',
  bn_description: '',
  from_date: '',
  to_date: '',
}
const requiredFields = ['teacher_training_course_level_id', 'title']

function toPayload(values: Record<string, string>): TeacherTrainingCoursePayload {
  return {
    teacher_training_course_level_id: Number(values.teacher_training_course_level_id),
    title: values.title,
    bn_title: values.bn_title || undefined,
    description: values.description || undefined,
    bn_description: values.bn_description || undefined,
    from_date: values.from_date || null,
    to_date: values.to_date || null,
  }
}

export default function TeacherTrainingCoursesPage() {
  const { token } = useAuth()
  const navigate = useNavigate()
  const [levels, setLevels] = useState<TeacherTrainingCourseLevel[]>([])

  useEffect(() => {
    if (!token) return
    listTeacherTrainingCourseLevels(token)
      .then((result) => setLevels(result.data))
      .catch(() => setLevels([]))
  }, [token])

  const columns: GeoColumn<TeacherTrainingCourse>[] = [
    { key: 'title', label: t['management.teacherTraining.titleColumn'], render: (row) => row.title },
    { key: 'level', label: t['management.teacherTraining.levelColumn'], render: (row) => row.level?.name ?? '—' },
    { key: 'status', label: t['management.teacherTraining.statusColumn'], render: (row) => row.status },
    { key: 'from_date', label: t['management.teacherTraining.colFrom'], render: (row) => row.from_date ?? '—' },
    { key: 'to_date', label: t['management.teacherTraining.colTo'], render: (row) => row.to_date ?? '—' },
  ]

  return (
    <GeoCrudTable<TeacherTrainingCourse>
      title={t['management.nav.teacherTrainingCourses']}
      columns={columns}
      initialValues={initialValues}
      requiredFields={requiredFields}
      valuesFromRow={(row) => ({
        teacher_training_course_level_id: String(row.teacher_training_course_level_id),
        title: row.title,
        bn_title: row.bn_title ?? '',
        description: row.description ?? '',
        bn_description: row.bn_description ?? '',
        from_date: row.from_date ?? '',
        to_date: row.to_date ?? '',
      })}
      renderFields={(values, onChange, fieldErrors) => (
        <>
          <GeoField
            label={t['management.teacherTraining.levelColumn']}
            required
            error={fieldErrors.teacher_training_course_level_id}
          >
            <select
              className={inputClass}
              value={values.teacher_training_course_level_id}
              onChange={(event) => onChange('teacher_training_course_level_id', event.target.value)}
            >
              <option value="">—</option>
              {levels.map((level) => (
                <option key={level.id} value={level.id}>
                  {level.name}
                </option>
              ))}
            </select>
          </GeoField>

          <GeoField label={t['management.teacherTraining.titleColumn']} required error={fieldErrors.title}>
            <input
              className={inputClass}
              value={values.title}
              onChange={(event) => onChange('title', event.target.value)}
            />
          </GeoField>

          <GeoField label={t['management.teacherTraining.bnTitle']} error={fieldErrors.bn_title}>
            <input
              className={inputClass}
              value={values.bn_title}
              onChange={(event) => onChange('bn_title', event.target.value)}
            />
          </GeoField>

          <GeoField label={t['management.teacherTraining.description']} error={fieldErrors.description}>
            <textarea
              className={`${inputClass} h-auto py-2`}
              rows={3}
              value={values.description}
              onChange={(event) => onChange('description', event.target.value)}
            />
          </GeoField>

          <GeoField label={t['management.teacherTraining.bnDescription']} error={fieldErrors.bn_description}>
            <textarea
              className={`${inputClass} h-auto py-2`}
              rows={3}
              value={values.bn_description}
              onChange={(event) => onChange('bn_description', event.target.value)}
            />
          </GeoField>

          <GeoField label={t['management.teacherTraining.fromDate']} error={fieldErrors.from_date}>
            <DatePickerField
              value={values.from_date}
              onChange={(next) => onChange('from_date', next)}
              minYear={CURRENT_YEAR - 10}
              maxYear={CURRENT_YEAR + 10}
              placeholder={t['management.fields.selectDate']}
              todayLabel={t['management.table.today']}
              clearLabel={t['management.table.clear']}
            />
          </GeoField>

          <GeoField label={t['management.teacherTraining.toDate']} error={fieldErrors.to_date}>
            <DatePickerField
              value={values.to_date}
              onChange={(next) => onChange('to_date', next)}
              // Matches StoreTeacherTrainingCourseRequest's 'after_or_equal:from_date' rule.
              minDate={values.from_date || undefined}
              minYear={CURRENT_YEAR - 10}
              maxYear={CURRENT_YEAR + 10}
              placeholder={t['management.fields.selectDate']}
              todayLabel={t['management.table.today']}
              clearLabel={t['management.table.clear']}
            />
          </GeoField>
        </>
      )}
      parentFilter={{
        label: t['management.teacherTraining.levelColumn'],
        allLabel: t['management.teacherTraining.allLevels'],
        options: levels.map((level) => ({ id: level.id, label: level.name })),
      }}
      secondaryFilter={{
        label: t['management.teacherTraining.statusColumn'],
        allLabel: t['management.teacherTraining.allStatus'],
        options: STATUS_OPTIONS.map((option) => ({ id: option.id, label: option.label })),
      }}
      fetchPage={(_page, filters) => {
        if (!token) return Promise.reject(new Error('Not authenticated'))

        const search = filters.search.trim().toLowerCase()
        const status = STATUS_OPTIONS.find((option) => option.id === filters.secondaryParentId)?.value

        return listTeacherTrainingCourses(token).then((result) => {
          const filtered = result.data.filter((course) => {
            if (filters.parentId !== undefined && course.teacher_training_course_level_id !== filters.parentId) return false
            if (status !== undefined && course.status !== status) return false
            if (
              search &&
              !course.title.toLowerCase().includes(search) &&
              !(course.bn_title ?? '').toLowerCase().includes(search)
            ) {
              return false
            }
            return true
          })

          return toSinglePage(filtered)
        })
      }}
      createRow={(values, authToken) => createTeacherTrainingCourse(toPayload(values), authToken)}
      updateRow={(id, values, authToken) => updateTeacherTrainingCourse(id, toPayload(values), authToken)}
      deleteRow={(id, authToken) => deleteTeacherTrainingCourse(id, authToken)}
      createPermission="teacher_training_courses.create"
      updatePermission="teacher_training_courses.update"
      deletePermission="teacher_training_courses.delete"
      rowActions={(row) => (
        <button
          type="button"
          className="inline-flex h-11 w-11 shrink-0 cursor-pointer items-center justify-center leading-none text-gray-500 transition-colors duration-150 hover:text-primary-500"
          onClick={() => navigate(`/dashboard/teacher-training/courses/${row.id}`)}
          aria-label={t['management.teacherTraining.manage']}
          title={t['management.teacherTraining.manage']}
        >
          <span className="material-symbols-outlined !text-md">settings</span>
        </button>
      )}
    />
  )
}
