import { useEffect, useState, type ReactNode } from 'react'
import {
  createSection,
  deleteSection,
  listClasses,
  listClassrooms,
  listSchools,
  listShifts,
  listSections,
  listTeacherUsers,
  updateSection,
  type Classroom,
  type School,
  type SchoolClass,
  type Section,
  type Shift,
  type TeacherUser,
} from '@nep/api-client'
import { useAuth } from '@nep/auth'
import { getCommonStrings } from '@nep/i18n'
import GeoCrudTable, { GeoField, type GeoColumn } from '../components/GeoCrudTable'
import SearchableSelect from '../components/SearchableSelect'
import { schoolLabel } from '../components/schoolOptions'
import { inputClass } from '../components/styles'

const t = getCommonStrings('en')

const initialValues = {
  shift_id: '',
  name: '',
  bn_name: '',
  code: '',
  capacity: '',
  is_active: 'true',
  class_teacher_id: '',
  default_classroom_id: '',
}

const requiredFields = ['shift_id', 'name']

function toPayload(values: Record<string, string>) {
  return {
    shift_id: Number(values.shift_id),
    name: values.name,
    bn_name: values.bn_name || null,
    code: values.code || null,
    capacity: values.capacity ? Number(values.capacity) : null,
    is_active: values.is_active === 'true',
    class_teacher_id: values.class_teacher_id ? Number(values.class_teacher_id) : null,
    default_classroom_id: values.default_classroom_id ? Number(values.default_classroom_id) : null,
  }
}

function classroomLabel(classroom: Classroom): string {
  return classroom.capacity != null ? `${classroom.name} • ${t['management.fields.capacity']} ${classroom.capacity}` : classroom.name
}

// Includes School and Class alongside Version and the shift's own name —
// "Bangla • Morning" alone is ambiguous the moment two classes (or two
// schools, for an actor who isn't scoped to just one) each have their own
// "Bangla" class version with a "Morning" shift, which is the normal case
// once a school has more than one class.
function shiftLabel(shift: Shift, schools: School[]): string {
  const schoolName = schoolNameFor(schools, shift.school_id)
  const className = shift.class_version?.class?.name
  const versionName = shift.class_version?.name

  return [schoolName, className, versionName, shift.name].filter(Boolean).join(' • ')
}

function classLabel(shift?: Shift | null): string {
  return shift?.class_version?.class?.name ?? '—'
}

function versionLabel(shift?: Shift | null): string {
  return shift?.class_version?.name ?? '—'
}

function schoolClassLabel(schoolClass: SchoolClass): string {
  return schoolClass.name
}

function schoolNameFor(schools: School[], schoolId: number): string {
  const school = schools.find((candidate) => candidate.id === schoolId)
  return school ? schoolLabel(school) : String(schoolId)
}

function ActiveBadge({ isActive }: { isActive: boolean }) {
  return (
    <span
      className={`rounded-full px-2.5 py-0.5 text-xs font-medium ${
        isActive ? 'bg-success-50 text-success-600' : 'bg-gray-100 text-gray-500'
      }`}
    >
      {isActive ? t['management.fields.yes'] : t['management.fields.no']}
    </span>
  )
}

// A section with no Primary Teacher can't record attendance or review
// leave applications for anyone (see AttendancePolicy::recordSection()/
// StudentLeaveApplicationPolicy::review(), both keyed on
// class_teacher_id) — flagged in amber rather than the plain "—" every
// other empty field gets, so a gap here reads as something to fix, not
// just an unset optional field.
function PrimaryTeacherCell({ name }: { name: string | undefined | null }) {
  if (name) return <span>{name}</span>

  return (
    <span className="rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-medium text-amber-700">
      {t['management.fields.noClassTeacher']}
    </span>
  )
}

function DetailRow({ label, value }: { label: string; value: ReactNode }) {
  return (
    <div className="flex items-start justify-between gap-4 border-b border-gray-100 py-2 last:border-0">
      <span className="text-sm text-gray-500">{label}</span>
      <span className="text-right text-sm font-medium text-gray-800">{value}</span>
    </div>
  )
}

function SectionDetails({ section, schools }: { section: Section; schools: School[] }) {
  return (
    <div className="flex flex-col gap-1">
      <DetailRow label={t['management.fields.name']} value={section.name} />
      <DetailRow label={t['management.fields.bnName']} value={section.bn_name ?? '—'} />
      <DetailRow label={t['management.fields.code']} value={section.code ?? '—'} />
      <DetailRow label={t['management.fields.capacity']} value={section.capacity ?? '—'} />
      <DetailRow label={t['management.fields.school']} value={schoolNameFor(schools, section.school_id)} />
      <DetailRow label={t['management.fields.class']} value={classLabel(section.shift)} />
      <DetailRow label={t['management.fields.classVersion']} value={versionLabel(section.shift)} />
      <DetailRow
        label={t['management.fields.shift']}
        value={section.shift ? shiftLabel(section.shift, schools) : section.shift_id}
      />
      <DetailRow label={t['management.fields.classTeacher']} value={<PrimaryTeacherCell name={section.class_teacher?.name} />} />
      <DetailRow label={t['management.fields.roomNumber']} value={section.default_classroom?.name ?? '—'} />
      <DetailRow label={t['management.fields.isActive']} value={<ActiveBadge isActive={section.is_active} />} />
    </div>
  )
}

export default function SectionsPage() {
  const { token } = useAuth()
  const [shifts, setShifts] = useState<Shift[]>([])
  const [schools, setSchools] = useState<School[]>([])
  const [classes, setClasses] = useState<SchoolClass[]>([])
  const [teachers, setTeachers] = useState<TeacherUser[]>([])
  const [classrooms, setClassrooms] = useState<Classroom[]>([])

  useEffect(() => {
    // Passing the token lets the backend's TenantScope narrow this to the
    // actor's own school — omitted, the request goes out as an anonymous
    // guest and every school's shifts come back unscoped, which is the
    // list a school_admin would otherwise be picking a shift from.
    listShifts({ perPage: 200 }, token ?? undefined)
      .then((result) => setShifts(result.data))
      .catch(() => setShifts([]))

    listSchools({ perPage: 200 }, token ?? undefined)
      .then((result) => setSchools(result.data))
      .catch(() => setSchools([]))

    listClasses({ perPage: 200 })
      .then((result) => setClasses(result.data))
      .catch(() => setClasses([]))

    // Same TenantScope-via-token reasoning as shifts above.
    listClassrooms({}, token ?? undefined)
      .then((result) => setClassrooms(result.data))
      .catch(() => setClassrooms([]))

    if (token) {
      listTeacherUsers({ perPage: 500 }, token)
        .then((result) => setTeachers(result.data))
        .catch(() => setTeachers([]))
    }
  }, [token])

  const shiftOptions = shifts.map((shift) => ({ value: String(shift.id), label: shiftLabel(shift, schools) }))

  const columns: GeoColumn<Section>[] = [
    { key: 'name', label: t['management.fields.name'], render: (row) => row.name },
    { key: 'code', label: t['management.fields.code'], render: (row) => row.code ?? '—' },
    { key: 'capacity', label: t['management.fields.capacity'], render: (row) => row.capacity ?? '—' },
    {
      key: 'room_number',
      label: t['management.fields.roomNumber'],
      render: (row) => row.default_classroom?.name ?? '—',
    },
    {
      key: 'shift',
      label: t['management.fields.shift'],
      render: (row) => (row.shift ? shiftLabel(row.shift, schools) : row.shift_id),
    },
    {
      key: 'class_teacher',
      label: t['management.fields.classTeacher'],
      render: (row) => <PrimaryTeacherCell name={row.class_teacher?.name} />,
    },
    {
      key: 'is_active',
      label: t['management.fields.isActive'],
      render: (row) => <ActiveBadge isActive={row.is_active} />,
    },
  ]

  return (
    <GeoCrudTable<Section>
      title={t['management.sections.title']}
      columns={columns}
      initialValues={initialValues}
      requiredFields={requiredFields}
      valuesFromRow={(row) => ({
        shift_id: String(row.shift_id),
        name: row.name,
        bn_name: row.bn_name ?? '',
        code: row.code ?? '',
        capacity: row.capacity != null ? String(row.capacity) : '',
        is_active: String(row.is_active),
        class_teacher_id: row.class_teacher_id != null ? String(row.class_teacher_id) : '',
        default_classroom_id: row.default_classroom_id != null ? String(row.default_classroom_id) : '',
      })}
      renderFields={(values, onChange, fieldErrors) => {
        const selectedShift = shifts.find((shift) => String(shift.id) === values.shift_id)

        // Scoped to the selected shift's own school — the backend
        // (SectionController::assertTeacherBelongsToSchool()) already
        // rejects a cross-school pick server-side; this just keeps the
        // same pick from ever being offered in the first place.
        const teacherOptions = [
          { value: '', label: t['management.fields.noClassTeacher'] },
          ...teachers
            .filter((teacher) => !selectedShift || teacher.school?.id === selectedShift.school_id)
            .map((teacher) => ({ value: String(teacher.id), label: teacher.name })),
        ]

        // Same cross-school guard as teacherOptions above
        // (SectionController::assertClassroomBelongsToSchool() rejects it
        // server-side regardless).
        const classroomOptions = [
          { value: '', label: t['management.fields.noClassTeacher'] },
          ...classrooms
            .filter((classroom) => !selectedShift || classroom.school_id === selectedShift.school_id)
            .map((classroom) => ({ value: String(classroom.id), label: classroomLabel(classroom) })),
        ]

        return (
        <>
          <GeoField label={t['management.fields.shift']} required error={fieldErrors.shift_id}>
            <SearchableSelect
              value={values.shift_id}
              onChange={(next) => onChange('shift_id', next)}
              placeholder={t['management.fields.shift']}
              searchPlaceholder={t['management.table.search']}
              noMatchesLabel={t['management.table.noMatches']}
              options={shiftOptions}
            />
          </GeoField>

          <GeoField label={t['management.fields.school']}>
            <input
              className={`${inputClass} cursor-not-allowed opacity-60`}
              value={selectedShift ? schoolNameFor(schools, selectedShift.school_id) : '—'}
              disabled
            />
          </GeoField>

          <GeoField label={t['management.fields.classVersion']}>
            <input
              className={`${inputClass} cursor-not-allowed opacity-60`}
              value={versionLabel(selectedShift)}
              disabled
            />
          </GeoField>

          <GeoField label={t['management.fields.roomNumber']} error={fieldErrors.default_classroom_id}>
            <SearchableSelect
              value={values.default_classroom_id}
              onChange={(next) => {
                onChange('default_classroom_id', next)

                // Pre-fills Capacity from the room's own capacity — still
                // just a default, not a lock: the field stays editable
                // below in case the actual seat count should differ from
                // the room's raw capacity.
                const classroom = classrooms.find((candidate) => String(candidate.id) === next)
                if (classroom?.capacity != null) {
                  onChange('capacity', String(classroom.capacity))
                }
              }}
              placeholder={t['management.fields.noClassTeacher']}
              searchPlaceholder={t['management.table.search']}
              noMatchesLabel={t['management.table.noMatches']}
              options={classroomOptions}
              className={!selectedShift ? `${inputClass} cursor-not-allowed opacity-60` : undefined}
            />
          </GeoField>

          <GeoField label={t['management.fields.classTeacher']} error={fieldErrors.class_teacher_id}>
            <SearchableSelect
              value={values.class_teacher_id}
              onChange={(next) => onChange('class_teacher_id', next)}
              placeholder={t['management.fields.noClassTeacher']}
              searchPlaceholder={t['management.table.search']}
              noMatchesLabel={t['management.table.noMatches']}
              options={teacherOptions}
              className={!selectedShift ? `${inputClass} cursor-not-allowed opacity-60` : undefined}
            />
          </GeoField>

          <GeoField label={t['management.fields.name']} required error={fieldErrors.name}>
            <input
              className={inputClass}
              value={values.name}
              onChange={(event) => onChange('name', event.target.value)}
            />
          </GeoField>

          <GeoField label={t['management.fields.bnName']} error={fieldErrors.bn_name}>
            <input
              className={inputClass}
              value={values.bn_name}
              onChange={(event) => onChange('bn_name', event.target.value)}
            />
          </GeoField>

          <GeoField label={t['management.fields.code']} error={fieldErrors.code}>
            <input
              className={inputClass}
              value={values.code}
              onChange={(event) => onChange('code', event.target.value)}
            />
          </GeoField>

          <GeoField label={t['management.fields.capacity']} error={fieldErrors.capacity}>
            <input
              type="number"
              min={1}
              max={200}
              className={inputClass}
              value={values.capacity}
              onChange={(event) => onChange('capacity', event.target.value)}
            />
          </GeoField>

          <label className="flex min-h-11 items-center gap-2 text-sm text-gray-700">
            <input
              type="checkbox"
              checked={values.is_active === 'true'}
              onChange={(event) => onChange('is_active', String(event.target.checked))}
            />
            {t['management.fields.isActive']}
          </label>
        </>
        )
      }}
      fetchPage={(page, filters) =>
        listSections({
          page,
          search: filters.search,
          schoolId: filters.parentId,
          classId: filters.secondaryParentId,
        }, token ?? undefined)
      }
      createRow={(values, token) => createSection(toPayload(values), token)}
      updateRow={(id, values, token) => updateSection(id, toPayload(values), token)}
      deleteRow={(id, token) => deleteSection(id, token)}
      createPermission="sections.create"
      updatePermission="sections.update"
      deletePermission="sections.delete"
      renderDetails={(row) => <SectionDetails section={row} schools={schools} />}
      parentFilter={{
        label: t['management.fields.school'],
        allLabel: t['management.fields.allSchools'],
        options: schools.map((school) => ({ id: school.id, label: schoolLabel(school) })),
      }}
      secondaryFilter={{
        label: t['management.fields.class'],
        allLabel: t['management.fields.allClasses'],
        options: classes.map((schoolClass) => ({ id: schoolClass.id, label: schoolClassLabel(schoolClass) })),
      }}
    />
  )
}
