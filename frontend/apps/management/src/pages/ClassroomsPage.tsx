import { useEffect, useState } from 'react'
import {
  createClassroom,
  deleteClassroom,
  listClassrooms,
  listSchools,
  updateClassroom,
  type Classroom,
  type School,
} from '@nep/api-client'
import { useAuth } from '@nep/auth'
import { getCommonStrings } from '@nep/i18n'
import GeoCrudTable, { GeoField, toSinglePage, type GeoColumn } from '../components/GeoCrudTable'
import SearchableSelect from '../components/SearchableSelect'
import { schoolLabel } from '../components/schoolOptions'
import { inputClass } from '../components/styles'

const t = getCommonStrings('en')

function matchesSearch(name: string, search: string): boolean {
  if (!search.trim()) return true
  return name.toLowerCase().includes(search.trim().toLowerCase())
}

const initialValues = {
  school_id: '',
  name: '',
  building: '',
  floor: '',
  capacity: '',
  description: '',
}

const requiredFields = ['school_id', 'name']

function toCreatePayload(values: Record<string, string>) {
  return {
    school_id: Number(values.school_id),
    name: values.name,
    building: values.building || null,
    floor: values.floor || null,
    capacity: values.capacity ? Number(values.capacity) : null,
    description: values.description || null,
  }
}

function toUpdatePayload(values: Record<string, string>) {
  return {
    name: values.name,
    building: values.building || null,
    floor: values.floor || null,
    capacity: values.capacity ? Number(values.capacity) : null,
    description: values.description || null,
  }
}

function schoolNameFor(schools: School[], schoolId: number): string {
  const school = schools.find((candidate) => candidate.id === schoolId)
  return school ? schoolLabel(school) : String(schoolId)
}

function DetailRow({ label, value }: { label: string; value: string | number }) {
  return (
    <div className="flex items-start justify-between gap-4 border-b border-gray-100 py-2 last:border-0">
      <span className="text-sm text-gray-500">{label}</span>
      <span className="text-right text-sm font-medium text-gray-800">{value}</span>
    </div>
  )
}

function ClassroomDetails({ classroom, schools }: { classroom: Classroom; schools: School[] }) {
  return (
    <div className="flex flex-col gap-1">
      <DetailRow label={t['management.fields.name']} value={classroom.name} />
      <DetailRow label={t['management.fields.school']} value={schoolNameFor(schools, classroom.school_id)} />
      <DetailRow label={t['management.fields.building']} value={classroom.building ?? '—'} />
      <DetailRow label={t['management.fields.floor']} value={classroom.floor ?? '—'} />
      <DetailRow label={t['management.fields.capacity']} value={classroom.capacity ?? '—'} />
      <DetailRow label={t['management.fields.description']} value={classroom.description ?? '—'} />
    </div>
  )
}

export default function ClassroomsPage() {
  const { token } = useAuth()
  const [schools, setSchools] = useState<School[]>([])

  useEffect(() => {
    listSchools({ perPage: 200 }, token ?? undefined)
      .then((result) => setSchools(result.data))
      .catch(() => setSchools([]))
  }, [])

  const columns: GeoColumn<Classroom>[] = [
    { key: 'name', label: t['management.fields.name'], render: (row) => row.name },
    {
      key: 'school',
      label: t['management.fields.school'],
      render: (row) => schoolNameFor(schools, row.school_id),
    },
    { key: 'building', label: t['management.fields.building'], render: (row) => row.building ?? '—' },
    { key: 'floor', label: t['management.fields.floor'], render: (row) => row.floor ?? '—' },
    { key: 'capacity', label: t['management.fields.capacity'], render: (row) => row.capacity ?? '—' },
  ]

  return (
    <GeoCrudTable<Classroom>
      title={t['management.classrooms.title']}
      columns={columns}
      initialValues={initialValues}
      requiredFields={requiredFields}
      valuesFromRow={(row) => ({
        school_id: String(row.school_id),
        name: row.name,
        building: row.building ?? '',
        floor: row.floor ?? '',
        capacity: row.capacity != null ? String(row.capacity) : '',
        description: row.description ?? '',
      })}
      renderFields={(values, onChange, fieldErrors, editingId) => (
        <>
          {editingId ? (
            <GeoField label={t['management.fields.school']}>
              <input
                className={`${inputClass} cursor-not-allowed opacity-60`}
                value={schoolNameFor(schools, Number(values.school_id))}
                disabled
              />
            </GeoField>
          ) : (
            <GeoField label={t['management.fields.school']} required error={fieldErrors.school_id}>
              <SearchableSelect
                value={values.school_id}
                onChange={(next) => onChange('school_id', next)}
                placeholder={t['management.fields.school']}
                searchPlaceholder={t['management.table.search']}
                noMatchesLabel={t['management.table.noMatches']}
                options={schools.map((school) => ({ value: String(school.id), label: schoolLabel(school) }))}
              />
            </GeoField>
          )}

          <GeoField label={t['management.fields.name']} required error={fieldErrors.name}>
            <input
              className={inputClass}
              value={values.name}
              onChange={(event) => onChange('name', event.target.value)}
            />
          </GeoField>

          <GeoField label={t['management.fields.building']} error={fieldErrors.building}>
            <input
              className={inputClass}
              value={values.building}
              onChange={(event) => onChange('building', event.target.value)}
            />
          </GeoField>

          <GeoField label={t['management.fields.floor']} error={fieldErrors.floor}>
            <input
              className={inputClass}
              value={values.floor}
              onChange={(event) => onChange('floor', event.target.value)}
            />
          </GeoField>

          <GeoField label={t['management.fields.capacity']} error={fieldErrors.capacity}>
            <input
              type="number"
              min={1}
              max={1000}
              className={inputClass}
              value={values.capacity}
              onChange={(event) => onChange('capacity', event.target.value)}
            />
          </GeoField>

          <GeoField label={t['management.fields.description']} error={fieldErrors.description} className="sm:col-span-2">
            <textarea
              className={`${inputClass} h-auto py-2`}
              rows={3}
              value={values.description}
              onChange={(event) => onChange('description', event.target.value)}
            />
          </GeoField>
        </>
      )}
      fetchPage={(_page, filters) =>
        listClassrooms({ schoolId: filters.parentId }, token ?? undefined).then((result) =>
          toSinglePage(result.data.filter((classroom) => matchesSearch(classroom.name, filters.search))),
        )
      }
      createRow={(values, token) => createClassroom(toCreatePayload(values), token)}
      updateRow={(id, values, token) => updateClassroom(id, toUpdatePayload(values), token)}
      deleteRow={(id, token) => deleteClassroom(id, token)}
      createPermission="classrooms.create"
      updatePermission="classrooms.update"
      deletePermission="classrooms.delete"
      renderDetails={(row) => <ClassroomDetails classroom={row} schools={schools} />}
      parentFilter={{
        label: t['management.fields.school'],
        allLabel: t['management.fields.allSchools'],
        options: schools.map((school) => ({ id: school.id, label: schoolLabel(school) })),
      }}
    />
  )
}
