import { useEffect, useState } from 'react'
import {
  createAcademicQuestion,
  deleteAcademicQuestion,
  listAcademicQuestions,
  listChapters,
  listClasses,
  listSubjects,
  listVersions,
  updateAcademicQuestion,
  type AcademicQuestion,
  type AcademicQuestionType,
  type Chapter,
  type SchoolClass,
  type Subject,
  type Version,
} from '@nep/api-client'
import { useAuth } from '@nep/auth'
import { getCommonStrings } from '@nep/i18n'
import GeoCrudTable, { GeoField, type GeoColumn } from '../components/GeoCrudTable'
import RichTextEditor from '../components/RichTextEditor'
import SearchableSelect from '../components/SearchableSelect'
import { inputClass } from '../components/styles'

const t = getCommonStrings('en')

// cq/mcq isn't an id-based filter like every other GeoCrudTable parent
// filter, but the shared component only knows how to filter by a numeric
// id — so this maps the two question_type values onto fake ids 1/2
// purely for that picker, converted back to the real string in fetchPage.
const TYPE_FILTER_OPTIONS: Array<{ id: number; value: AcademicQuestionType; label: string }> = [
  { id: 1, value: 'cq', label: t['management.questionBank.typeCq'] },
  { id: 2, value: 'mcq', label: t['management.questionBank.typeMcq'] },
]

// Strips HTML tags and collapses whitespace for a compact plain-text
// table-cell preview of the rich (HTML) question_text — not meant to be a
// full HTML parser.
function questionPreview(html: string): string {
  const text = html.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim()
  return text.length > 120 ? `${text.slice(0, 120)}…` : text
}

// Marks accepts either digit script — academic_questions.marks is a plain
// digit-string column (not a parsed integer — see
// StoreAcademicQuestionRequest's regex rule), so a native
// <input type="number"> (which silently rejects Bangla digits) is swapped
// for a plain text input that just keeps the field digit-only.
function sanitizeDigitInput(value: string): string {
  return value.replace(/[^0-9০-৯]/g, '')
}

const initialValues = {
  school_class_id: '',
  subject_id: '',
  version_id: '',
  chapter_id: '',
  question_type: 'cq',
  question_text: '',
  option_1: '',
  option_2: '',
  option_3: '',
  option_4: '',
  marks: '',
  is_active: 'true',
}

// Note: option_1..4 are NOT in this list — their requiredness depends on
// question_type (MCQ only), which GeoCrudTable's blunt requiredFields
// check can't express. The server validates that conditional requirement
// (StoreAcademicQuestionRequest::withValidator()) and its 'options' error
// is surfaced via the fieldErrors.options banner in the form below.
const requiredFields = ['school_class_id', 'subject_id', 'version_id', 'chapter_id', 'question_type', 'question_text', 'marks']

function optionsFromValues(values: Record<string, string>): string[] | null {
  if (values.question_type !== 'mcq') return null
  return [values.option_1, values.option_2, values.option_3, values.option_4]
}

// Class -> class-wise subject (via the global class_subjects pivot), and
// Class + Version + Subject together narrow the Chapter select — Chapter
// is a real FK into the existing per-book chapter hierarchy (Subject ->
// Book -> Chapter), same source AllChaptersPage/BooksPage already use,
// not a separate list of its own. Version itself isn't stored on the
// question — it only narrows which chapter list to pick from, same role
// it plays on the Chapters management page's own create form.
function AcademicQuestionFormFields({
  schoolClassId,
  subjectId,
  versionId,
  chapterId,
  onChange,
  fieldErrors,
}: {
  schoolClassId: string
  subjectId: string
  versionId: string
  chapterId: string
  onChange: (key: string, value: string) => void
  fieldErrors: Record<string, string>
}) {
  const [subjects, setSubjects] = useState<Subject[]>([])
  const [chapters, setChapters] = useState<Chapter[]>([])

  useEffect(() => {
    if (!schoolClassId) {
      setSubjects([])
      return
    }

    let active = true
    listSubjects({ classId: Number(schoolClassId), perPage: 200 })
      .then((result) => {
        if (active) setSubjects(result.data)
      })
      .catch(() => {
        if (active) setSubjects([])
      })

    return () => {
      active = false
    }
  }, [schoolClassId])

  useEffect(() => {
    if (!schoolClassId || !versionId || !subjectId) {
      setChapters([])
      return
    }

    let active = true
    listChapters({ classId: Number(schoolClassId), versionId: Number(versionId), subjectId: Number(subjectId) })
      .then((result) => {
        if (active) setChapters(result.data)
      })
      .catch(() => {
        if (active) setChapters([])
      })

    return () => {
      active = false
    }
  }, [schoolClassId, versionId, subjectId])

  const chapterEnabled = Boolean(schoolClassId) && Boolean(versionId) && Boolean(subjectId)

  return (
    <>
      <GeoField label={t['management.fields.subject']} required error={fieldErrors.subject_id}>
        <SearchableSelect
          value={subjectId}
          onChange={(next) => {
            onChange('subject_id', next)
            onChange('chapter_id', '')
          }}
          placeholder={t['management.fields.subject']}
          searchPlaceholder={t['management.table.search']}
          noMatchesLabel={t['management.table.noMatches']}
          options={subjects.map((subject) => ({ value: String(subject.id), label: subject.name }))}
          className={!schoolClassId ? `${inputClass} cursor-not-allowed opacity-60` : undefined}
        />
      </GeoField>

      <GeoField label={t['management.questionBank.colChapter']} required error={fieldErrors.chapter_id}>
        <SearchableSelect
          value={chapterId}
          onChange={(next) => onChange('chapter_id', next)}
          placeholder={t['management.questionBank.selectChapter']}
          searchPlaceholder={t['management.table.search']}
          noMatchesLabel={t['management.table.noMatches']}
          options={chapters.map((chapter) => ({ value: String(chapter.id), label: chapter.name }))}
          className={!chapterEnabled ? `${inputClass} cursor-not-allowed opacity-60` : undefined}
        />
      </GeoField>
    </>
  )
}

export default function AcademicQuestionsPage() {
  const { token } = useAuth()
  const [classes, setClasses] = useState<SchoolClass[]>([])
  const [subjects, setSubjects] = useState<Subject[]>([])
  const [versions, setVersions] = useState<Version[]>([])

  useEffect(() => {
    listClasses({ perPage: 500 })
      .then((result) => setClasses(result.data))
      .catch(() => setClasses([]))

    listSubjects({ perPage: 200 })
      .then((result) => setSubjects(result.data))
      .catch(() => setSubjects([]))

    listVersions({ perPage: 10 })
      .then((result) => setVersions(result.data))
      .catch(() => setVersions([]))
  }, [])

  const columns: GeoColumn<AcademicQuestion>[] = [
    { key: 'class', label: t['management.questionBank.colClass'], render: (row) => row.school_class?.name ?? '—' },
    { key: 'subject', label: t['management.questionBank.colSubject'], render: (row) => row.subject?.name ?? '—' },
    { key: 'question', label: t['management.questionBank.colQuestion'], render: (row) => questionPreview(row.question_text) },
    {
      key: 'type',
      label: t['management.questionBank.colType'],
      render: (row) => (row.question_type === 'cq' ? t['management.questionBank.typeCq'] : t['management.questionBank.typeMcq']),
    },
    { key: 'marks', label: t['management.questionBank.colMarks'], render: (row) => row.marks },
    {
      key: 'active',
      label: t['management.questionBank.colActive'],
      render: (row) => (row.is_active ? '✓' : '—'),
    },
  ]

  return (
    <GeoCrudTable<AcademicQuestion>
      title={t['management.questionBank.title']}
      columns={columns}
      initialValues={initialValues}
      requiredFields={requiredFields}
      valuesFromRow={(row) => ({
        school_class_id: String(row.school_class_id),
        subject_id: String(row.subject_id),
        version_id: String(row.version_id),
        chapter_id: String(row.chapter_id),
        question_type: row.question_type,
        question_text: row.question_text,
        option_1: row.options?.[0] ?? '',
        option_2: row.options?.[1] ?? '',
        option_3: row.options?.[2] ?? '',
        option_4: row.options?.[3] ?? '',
        marks: String(row.marks),
        is_active: row.is_active ? 'true' : 'false',
      })}
      renderFields={(values, onChange, fieldErrors) => (
        <>
          <GeoField label={t['management.fields.class']} required error={fieldErrors.school_class_id}>
            <SearchableSelect
              value={values.school_class_id}
              onChange={(next) => {
                onChange('school_class_id', next)
                onChange('subject_id', '')
                onChange('chapter_id', '')
              }}
              placeholder={t['management.fields.class']}
              searchPlaceholder={t['management.table.search']}
              noMatchesLabel={t['management.table.noMatches']}
              options={classes.map((schoolClass) => ({ value: String(schoolClass.id), label: schoolClass.name }))}
            />
          </GeoField>

          <GeoField label={t['management.fields.version']} required error={fieldErrors.version_id}>
            <SearchableSelect
              value={values.version_id}
              onChange={(next) => {
                onChange('version_id', next)
                onChange('chapter_id', '')
              }}
              placeholder={t['management.fields.version']}
              searchPlaceholder={t['management.table.search']}
              noMatchesLabel={t['management.table.noMatches']}
              options={versions.map((version) => ({ value: String(version.id), label: version.name }))}
            />
          </GeoField>

          <AcademicQuestionFormFields
            schoolClassId={values.school_class_id}
            subjectId={values.subject_id}
            versionId={values.version_id}
            chapterId={values.chapter_id}
            onChange={onChange}
            fieldErrors={fieldErrors}
          />

          <GeoField label={t['management.questionBank.colType']} required error={fieldErrors.question_type}>
            <select
              className={inputClass}
              value={values.question_type}
              onChange={(event) => onChange('question_type', event.target.value as AcademicQuestionType)}
            >
              <option value="cq">{t['management.questionBank.typeCq']}</option>
              <option value="mcq">{t['management.questionBank.typeMcq']}</option>
            </select>
          </GeoField>

          <GeoField label={t['management.questionBank.questionText']} required error={fieldErrors.question_text}>
            <RichTextEditor value={values.question_text} onChange={(html) => onChange('question_text', html)} token={token} />
          </GeoField>

          {values.question_type === 'mcq' && (
            <>
              <GeoField label={t['management.questionBank.option1']} error={fieldErrors.options}>
                <input className={inputClass} value={values.option_1} onChange={(event) => onChange('option_1', event.target.value)} />
              </GeoField>
              <GeoField label={t['management.questionBank.option2']} error={fieldErrors.options}>
                <input className={inputClass} value={values.option_2} onChange={(event) => onChange('option_2', event.target.value)} />
              </GeoField>
              <GeoField label={t['management.questionBank.option3']} error={fieldErrors.options}>
                <input className={inputClass} value={values.option_3} onChange={(event) => onChange('option_3', event.target.value)} />
              </GeoField>
              <GeoField label={t['management.questionBank.option4']} error={fieldErrors.options}>
                <input className={inputClass} value={values.option_4} onChange={(event) => onChange('option_4', event.target.value)} />
              </GeoField>
            </>
          )}

          <GeoField label={t['management.questionBank.marks']} required error={fieldErrors.marks}>
            <input
              type="text"
              inputMode="numeric"
              className={inputClass}
              value={values.marks}
              onChange={(event) => onChange('marks', sanitizeDigitInput(event.target.value))}
            />
          </GeoField>

          <GeoField label={t['management.questionBank.active']} error={fieldErrors.is_active}>
            <select className={inputClass} value={values.is_active} onChange={(event) => onChange('is_active', event.target.value)}>
              <option value="true">{t['management.questionBank.active']}</option>
              <option value="false">—</option>
            </select>
          </GeoField>
        </>
      )}
      fetchPage={(page, filters) =>
        listAcademicQuestions({
          schoolClassId: filters.parentId,
          subjectId: filters.secondaryParentId,
          questionType: TYPE_FILTER_OPTIONS.find((option) => option.id === filters.tertiaryParentId)?.value,
          page,
          search: filters.search,
        }, token ?? undefined)
      }
      createRow={(values, token) =>
        createAcademicQuestion(
          {
            school_class_id: Number(values.school_class_id),
            subject_id: Number(values.subject_id),
            version_id: Number(values.version_id),
            chapter_id: Number(values.chapter_id),
            question_type: values.question_type as AcademicQuestionType,
            question_text: values.question_text,
            options: optionsFromValues(values),
            marks: values.marks,
            is_active: values.is_active === 'true',
          },
          token,
        )
      }
      updateRow={(id, values, token) =>
        updateAcademicQuestion(
          id,
          {
            school_class_id: Number(values.school_class_id),
            subject_id: Number(values.subject_id),
            version_id: Number(values.version_id),
            chapter_id: Number(values.chapter_id),
            question_type: values.question_type as AcademicQuestionType,
            question_text: values.question_text,
            options: optionsFromValues(values),
            marks: values.marks,
            is_active: values.is_active === 'true',
          },
          token,
        )
      }
      deleteRow={(id, token) => deleteAcademicQuestion(id, token)}
      createPermission="academic_questions.create"
      updatePermission="academic_questions.update"
      deletePermission="academic_questions.delete"
      parentFilter={{
        label: t['management.fields.class'],
        allLabel: t['management.fields.allClasses'],
        options: classes.map((schoolClass) => ({ id: schoolClass.id, label: schoolClass.name })),
      }}
      secondaryFilter={{
        label: t['management.fields.subject'],
        allLabel: t['management.fields.allSubjects'],
        options: subjects.map((subject) => ({ id: subject.id, label: subject.name })),
      }}
      tertiaryFilter={{
        label: t['management.questionBank.colType'],
        allLabel: t['management.questionBank.allTypes'],
        options: TYPE_FILTER_OPTIONS.map(({ id, label }) => ({ id, label })),
      }}
    />
  )
}
