import { type FormEvent, useEffect, useState } from 'react'
import {
  ApiError,
  createTeacherTrainingExamQuestion,
  deleteTeacherTrainingExamQuestion,
  getTeacherTrainingExam,
  publishTeacherTrainingExam,
  updateTeacherTrainingExam,
  type TeacherTrainingExam,
  type TeacherTrainingExamQuestion,
} from '@ttla/api-client'
import { useAuth } from '@ttla/auth'
import { getCommonStrings } from '@ttla/i18n'
import { buttonNeutral, buttonPrimary, inputClass } from './styles'

const t = getCommonStrings('en')

interface OptionDraft {
  option_text: string
  is_correct: boolean
}

function messageFromApiError(error: unknown, fallback: string): string {
  if (error instanceof ApiError) {
    const firstFieldErrors = error.errors ? Object.values(error.errors)[0] : undefined
    return firstFieldErrors?.[0] ?? error.message ?? fallback
  }

  return fallback
}

function emptyOptions(): OptionDraft[] {
  return [
    { option_text: '', is_correct: false },
    { option_text: '', is_correct: false },
  ]
}

export default function TeacherTrainingExamTab({ courseId }: { courseId: number }) {
  const { token } = useAuth()
  const [exam, setExam] = useState<TeacherTrainingExam | null>(null)
  const [passMark, setPassMark] = useState('60')
  const [timeLimit, setTimeLimit] = useState('')
  const [maxAttempts, setMaxAttempts] = useState('')
  const [questionText, setQuestionText] = useState('')
  const [options, setOptions] = useState<OptionDraft[]>(emptyOptions())
  const [savingConfig, setSavingConfig] = useState(false)
  const [addingQuestion, setAddingQuestion] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [questionError, setQuestionError] = useState<string | null>(null)

  function reload() {
    if (!token) return
    getTeacherTrainingExam(courseId, token)
      .then((result) => {
        setError(null)
        setExam(result.data)
        if (result.data) {
          setPassMark(String(result.data.pass_mark_percent))
          setTimeLimit(result.data.time_limit_minutes ? String(result.data.time_limit_minutes) : '')
          setMaxAttempts(result.data.max_attempts ? String(result.data.max_attempts) : '')
        }
      })
      .catch((caught) => setError(messageFromApiError(caught, t['management.teacherTraining.loadError'])))
  }

  useEffect(reload, [token, courseId])

  function handleSaveConfig(event: FormEvent) {
    event.preventDefault()
    if (!token) return
    setError(null)
    setSavingConfig(true)
    updateTeacherTrainingExam(
      courseId,
      {
        pass_mark_percent: Number(passMark),
        time_limit_minutes: timeLimit ? Number(timeLimit) : null,
        max_attempts: maxAttempts ? Number(maxAttempts) : null,
      },
      token
    )
      .then(reload)
      .catch((caught) => setError(messageFromApiError(caught, t['management.teacherTraining.saveError'])))
      .finally(() => setSavingConfig(false))
  }

  function handlePublish() {
    if (!token) return
    setError(null)
    publishTeacherTrainingExam(courseId, token)
      .then(reload)
      .catch((caught) => setError(messageFromApiError(caught, t['management.teacherTraining.publishExamError'])))
  }

  function updateOption(index: number, field: keyof OptionDraft, value: string | boolean) {
    setOptions((previous) => previous.map((option, i) => (i === index ? { ...option, [field]: value } : option)))
  }

  function removeOption(index: number) {
    setOptions((previous) => previous.filter((_, i) => i !== index))
  }

  async function handleAddQuestion(event: FormEvent) {
    event.preventDefault()
    if (!token) return

    setQuestionError(null)

    const filledOptions = options.filter((option) => option.option_text.trim() !== '')
    if (filledOptions.length < 2) return

    // The backend rejects a question with no correct option; without this
    // the submit looked like it silently did nothing.
    if (!filledOptions.some((option) => option.is_correct)) {
      setQuestionError(t['management.teacherTraining.correctOptionRequired'])

      return
    }

    setAddingQuestion(true)

    try {
      // A freshly created course has no exam row yet — one is only ever
      // created by submitting the settings form above. Without this, adding
      // a question before ever touching that form was a silent no-op (the
      // early-return this replaced): auto-create it here with whatever
      // config is currently on screen (the same defaults shown above) so
      // the button always works.
      let currentExam = exam
      if (!currentExam) {
        const result = await updateTeacherTrainingExam(
          courseId,
          {
            pass_mark_percent: Number(passMark),
            time_limit_minutes: timeLimit ? Number(timeLimit) : null,
            max_attempts: maxAttempts ? Number(maxAttempts) : null,
          },
          token
        )
        currentExam = result.data
      }

      await createTeacherTrainingExamQuestion(
        { teacher_training_exam_id: currentExam.id, question_text: questionText, options: filledOptions },
        token
      )

      setQuestionText('')
      setOptions(emptyOptions())
      reload()
    } catch (caught) {
      setQuestionError(messageFromApiError(caught, t['management.teacherTraining.saveError']))
    } finally {
      setAddingQuestion(false)
    }
  }

  function handleDeleteQuestion(id: number) {
    if (!token) return
    setError(null)
    deleteTeacherTrainingExamQuestion(id, token)
      .then(reload)
      .catch((caught) => setError(messageFromApiError(caught, t['management.teacherTraining.deleteError'])))
  }

  const filledOptionCount = options.filter((option) => option.option_text.trim() !== '').length

  return (
    <div className="space-y-6">
      {error && <p className="rounded-md bg-danger-50 px-4 py-3 text-sm text-danger-600">{error}</p>}

      <form onSubmit={handleSaveConfig} className="space-y-3 rounded-lg bg-white p-5 shadow-sm">
        <div className="flex items-center justify-between">
          <h3 className="font-semibold text-gray-800">{t['management.teacherTraining.tab.exam']}</h3>
          {exam && (
            <span
              className={`rounded-full px-3 py-1 text-xs font-semibold ${
                exam.status === 'published' ? 'bg-success-50 text-success-600' : 'bg-gray-100 text-gray-500'
              }`}
            >
              {exam.status === 'published'
                ? t['management.teacherTraining.statusPublished']
                : t['management.teacherTraining.statusDraft']}
            </span>
          )}
        </div>
        <label className="block text-sm text-gray-600">
          {t['management.teacherTraining.passMark']}
          <input
            type="number"
            min={0}
            max={100}
            value={passMark}
            onChange={(event) => setPassMark(event.target.value)}
            className={`mt-1 w-full ${inputClass}`}
          />
        </label>
        <label className="block text-sm text-gray-600">
          {t['management.teacherTraining.timeLimit']}
          <input
            type="number"
            min={1}
            value={timeLimit}
            onChange={(event) => setTimeLimit(event.target.value)}
            className={`mt-1 w-full ${inputClass}`}
          />
        </label>
        <label className="block text-sm text-gray-600">
          {t['management.teacherTraining.maxAttempts']}
          <input
            type="number"
            min={1}
            value={maxAttempts}
            onChange={(event) => setMaxAttempts(event.target.value)}
            className={`mt-1 w-full ${inputClass}`}
          />
        </label>
        <div className="flex flex-wrap gap-2">
          <button type="submit" disabled={savingConfig} className={buttonPrimary}>
            {t['management.table.save']}
          </button>
          {exam && exam.status === 'draft' && (
            <button type="button" onClick={handlePublish} className={buttonNeutral}>
              {t['management.teacherTraining.publishExam']}
            </button>
          )}
        </div>
      </form>

      <div className="rounded-lg bg-white p-5 shadow-sm">
        <h3 className="mb-3 font-semibold text-gray-800">{t['management.teacherTraining.questions']}</h3>

        {(exam?.questions ?? []).length === 0 ? (
          <p className="rounded-md bg-gray-50 p-3 text-center text-sm text-gray-400">
            {t['management.teacherTraining.noQuestionsYet']}
          </p>
        ) : (
          <ul className="space-y-2">
            {(exam?.questions ?? []).map((question: TeacherTrainingExamQuestion) => (
              <li key={question.id} className="rounded-md border border-gray-100 p-3">
                <div className="flex items-start justify-between gap-2">
                  <p className="min-w-0 flex-1 break-words text-sm font-medium text-gray-800">
                    {question.question_text}
                  </p>
                  <button
                    type="button"
                    onClick={() => handleDeleteQuestion(question.id)}
                    className="inline-flex min-h-11 shrink-0 items-center justify-center text-xs text-danger-600 hover:underline"
                  >
                    {t['management.table.delete']}
                  </button>
                </div>
                <ul className="mt-2 flex flex-wrap gap-2">
                  {(question.options ?? []).map((option) => (
                    <li
                      key={option.id}
                      className={`max-w-full break-words rounded-full px-2.5 py-0.5 text-xs ${
                        option.is_correct ? 'bg-success-50 font-medium text-success-600' : 'bg-gray-100 text-gray-500'
                      }`}
                    >
                      {option.is_correct && '✓ '}
                      {option.option_text}
                    </li>
                  ))}
                </ul>
              </li>
            ))}
          </ul>
        )}

        <form onSubmit={handleAddQuestion} className="mt-4 space-y-2 border-t border-gray-100 pt-4">
          <input
            value={questionText}
            onChange={(event) => setQuestionText(event.target.value)}
            placeholder={t['management.teacherTraining.questionText']}
            className={`w-full ${inputClass}`}
            required
          />
          <div className="space-y-2">
            {options.map((option, index) => (
              <div key={index} className="flex flex-wrap items-center gap-2">
                <input
                  value={option.option_text}
                  onChange={(event) => updateOption(index, 'option_text', event.target.value)}
                  placeholder={`Option ${index + 1}`}
                  className={`min-w-0 flex-1 ${inputClass}`}
                />
                <label
                  className={`flex min-h-11 items-center gap-1 rounded-md px-2 py-2 text-xs font-medium ${
                    option.is_correct ? 'bg-success-50 text-success-600' : 'text-gray-500'
                  }`}
                >
                  <input
                    type="checkbox"
                    checked={option.is_correct}
                    onChange={(event) => updateOption(index, 'is_correct', event.target.checked)}
                  />
                  {t['management.teacherTraining.correct']}
                </label>
                {options.length > 2 && (
                  <button
                    type="button"
                    onClick={() => removeOption(index)}
                    className="inline-flex min-h-11 min-w-11 items-center justify-center rounded-full px-2 py-1 text-xs text-gray-400 hover:text-danger-600"
                    aria-label={t['management.table.delete']}
                  >
                    ✕
                  </button>
                )}
              </div>
            ))}
          </div>
          <button
            type="button"
            onClick={() => setOptions((previous) => [...previous, { option_text: '', is_correct: false }])}
            className="inline-flex min-h-11 items-center text-sm font-medium text-primary-600 hover:underline"
          >
            + {t['management.teacherTraining.addOption']}
          </button>
          {questionError && <p className="text-sm text-danger-600">{questionError}</p>}
          <div>
            <button
              type="submit"
              disabled={filledOptionCount < 2 || addingQuestion}
              className={buttonPrimary}
            >
              {t['management.teacherTraining.addQuestion']}
            </button>
            {filledOptionCount < 2 && (
              <p className="mt-1 text-xs text-gray-400">{t['management.teacherTraining.needTwoOptions']}</p>
            )}
          </div>
        </form>
      </div>
    </div>
  )
}
