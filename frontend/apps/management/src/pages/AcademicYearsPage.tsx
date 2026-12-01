import {
  createAcademicYear,
  deleteAcademicYear,
  listAcademicYears,
  updateAcademicYear,
  type AcademicYear,
} from '@ttla/api-client'
import { getCommonStrings } from '@ttla/i18n'
import DatePickerField from '../components/DatePickerField'
import GeoCrudTable, { GeoField, type GeoColumn } from '../components/GeoCrudTable'
import { inputClass } from '../components/styles'

const CURRENT_YEAR = new Date().getFullYear()

const t = getCommonStrings('en')

const initialValues = {
  name: '',
  start_date: '',
  end_date: '',
  is_current: '',
  description: '',
}

const requiredFields = ['name', 'start_date', 'end_date']

function toPayload(values: Record<string, string>) {
  return {
    name: values.name,
    start_date: values.start_date,
    end_date: values.end_date,
    is_current: values.is_current === 'true',
    description: values.description || null,
  }
}

function CurrentBadge({ isCurrent }: { isCurrent: boolean }) {
  return (
    <span
      className={`rounded-full px-2.5 py-0.5 text-xs font-medium ${
        isCurrent ? 'bg-success-50 text-success-600' : 'bg-gray-100 text-gray-500'
      }`}
    >
      {isCurrent ? t['management.fields.yes'] : t['management.fields.no']}
    </span>
  )
}

export default function AcademicYearsPage() {
  const columns: GeoColumn<AcademicYear>[] = [
    { key: 'name', label: t['management.fields.name'], render: (row) => row.name },
    { key: 'start_date', label: t['management.fields.startDate'], render: (row) => row.start_date },
    { key: 'end_date', label: t['management.fields.endDate'], render: (row) => row.end_date },
    {
      key: 'is_current',
      label: t['management.fields.current'],
      render: (row) => <CurrentBadge isCurrent={row.is_current} />,
    },
  ]

  return (
    <GeoCrudTable<AcademicYear>
      title={t['management.academicYears.title']}
      columns={columns}
      initialValues={initialValues}
      requiredFields={requiredFields}
      valuesFromRow={(row) => ({
        name: row.name,
        start_date: row.start_date,
        end_date: row.end_date,
        is_current: String(row.is_current),
        description: row.description ?? '',
      })}
      renderFields={(values, onChange, fieldErrors) => (
        <>
          <GeoField label={t['management.fields.name']} required error={fieldErrors.name}>
            <input
              className={inputClass}
              value={values.name}
              onChange={(event) => onChange('name', event.target.value)}
            />
          </GeoField>

          <GeoField label={t['management.fields.startDate']} required error={fieldErrors.start_date}>
            <DatePickerField
              value={values.start_date}
              onChange={(next) => onChange('start_date', next)}
              minYear={CURRENT_YEAR - 10}
              maxYear={CURRENT_YEAR + 10}
              placeholder={t['management.fields.selectDate']}
              todayLabel={t['management.table.today']}
              clearLabel={t['management.table.clear']}
            />
          </GeoField>

          <GeoField label={t['management.fields.endDate']} required error={fieldErrors.end_date}>
            <DatePickerField
              value={values.end_date}
              onChange={(next) => onChange('end_date', next)}
              // Matches StoreAcademicYearRequest's 'after:start_date' rule.
              minDate={values.start_date || undefined}
              minYear={CURRENT_YEAR - 10}
              maxYear={CURRENT_YEAR + 10}
              placeholder={t['management.fields.selectDate']}
              todayLabel={t['management.table.today']}
              clearLabel={t['management.table.clear']}
            />
          </GeoField>

          <label className="flex min-h-11 items-center gap-2 text-sm text-gray-700">
            <input
              type="checkbox"
              checked={values.is_current === 'true'}
              onChange={(event) => onChange('is_current', String(event.target.checked))}
            />
            {t['management.fields.isCurrent']}
          </label>

          <GeoField label={t['management.fields.description']} error={fieldErrors.description}>
            <textarea
              className={`${inputClass} h-auto py-2`}
              rows={3}
              value={values.description}
              onChange={(event) => onChange('description', event.target.value)}
            />
          </GeoField>
        </>
      )}
      fetchPage={(page, filters) => listAcademicYears({ page, search: filters.search })}
      createRow={(values, token) => createAcademicYear(toPayload(values), token)}
      updateRow={(id, values, token) => updateAcademicYear(id, toPayload(values), token)}
      deleteRow={(id, token) => deleteAcademicYear(id, token)}
      createPermission="academic_years.create"
      updatePermission="academic_years.update"
      deletePermission="academic_years.delete"
    />
  )
}
