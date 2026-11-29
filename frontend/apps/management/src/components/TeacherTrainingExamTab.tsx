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

export default function TeacherTrainingExamTab({ courseId }: { courseId: number }) {
  const { token } = useAuth()
  const [exam, setExam] = useState<TeacherTrainingExam | null>(null)
  const [passMark, setPassMark] = useState('60')
  const [timeLimit, setTimeLimit] = useState('')
  const [maxAttempts, setMaxAttempts] = useState('')
  const [questionText, setQuestionText] = useState('')
  const [options, setOptions] = useState<OptionDraft[]>([
    { option_text: '', is_correct: false },
    { option_text: '', is_correct: false },
  ])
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

  function handleAddQuestion(event: FormEvent) {
    event.preventDefault()
    if (!token || !exam) return

    setQuestionError(null)

    const filledOptions = options.filter((option) => option.option_text.trim() !== '')
    if (filledOptions.length < 2) return

    // The backend rejects a question with no correct option; without this
    // the submit looked like it silently did nothing.
    if (!filledOptions.some((option) => option.is_correct)) {
      setQuestionError(t['management.teacherTraining.correctOptionRequired'])

      return
    }

    createTeacherTrainingExamQuestion(
      {
        teacher_training_exam_id: exam.id,
        question_text: questionText,
        options: filledOptions,
      },
      token
    )
      .then(() => {
        setQuestionText('')
        setOptions([
          { option_text: '', is_correct: false },
          { option_text: '', is_correct: false },
        ])
        reload()
      })
      .catch((caught) => setQuestionError(messageFromApiError(caught, t['management.teacherTraining.saveError'])))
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

      <form onSubmit={handleSaveConfig} className="space-y-3 rounded-md bg-white p-4 shadow-sm">
        <label className="block text-sm">
          {t['management.teacherTraining.passMark']}
          <input type="number" min={0} max={100} value={passMark} onChange={(event) => setPassMark(event.target.value)} />
        </label>
        <label className="block text-sm">
          {t['management.teacherTraining.timeLimit']}
          <input type="number" min={1} value={timeLimit} onChange={(event) => setTimeLimit(event.target.value)} />
        </label>
        <label className="block text-sm">
          {t['management.teacherTraining.maxAttempts']}
          <input type="number" min={1} value={maxAttempts} onChange={(event) => setMaxAttempts(event.target.value)} />
        </label>
        <div className="flex gap-2">
          <button type="submit" className="rounded-md bg-primary-500 px-4 py-2 text-sm font-semibold text-white">
            {t['management.table.save']}
          </button>
          {exam && exam.status === 'draft' && (
            <button
              type="button"
              onClick={handlePublish}
              className="rounded-md bg-secondary-500 px-4 py-2 text-sm font-semibold text-white"
            >
              {t['management.teacherTraining.publishExam']}
            </button>
          )}
        </div>
      </form>

      <div className="rounded-md bg-white p-4 shadow-sm">
        <h3 className="mb-2 font-semibold text-primary-800">{t['management.teacherTraining.questions']}</h3>
        <ul className="space-y-2">
          {(exam?.questions ?? []).map((question: TeacherTrainingExamQuestion) => (
            <li key={question.id} className="flex items-center justify-between text-sm">
              <span>{question.question_text}</span>
              <button type="button" onClick={() => handleDeleteQuestion(question.id)} className="text-danger-600">
                {t['management.table.delete']}
              </button>
            </li>
          ))}
        </ul>

        <form onSubmit={handleAddQuestion} className="mt-4 space-y-2">
          <input
            value={questionText}
            onChange={(event) => setQuestionText(event.target.value)}
            placeholder={t['management.teacherTraining.questionText']}
            required
          />
          {options.map((option, index) => (
            <div key={index} className="flex items-center gap-2">
              <input
                value={option.option_text}
                onChange={(event) => updateOption(index, 'option_text', event.target.value)}
                placeholder={`Option ${index + 1}`}
              />
              <label className="flex items-center gap-1 text-xs">
                <input
                  type="checkbox"
                  checked={option.is_correct}
                  onChange={(event) => updateOption(index, 'is_correct', event.target.checked)}
                />
                {t['management.teacherTraining.correct']}
              </label>
              {options.length > 2 && (
                <button type="button" onClick={() => removeOption(index)} className="text-xs text-danger-600">
                  {t['management.table.delete']}
                </button>
              )}
            </div>
          ))}
          <button
            type="button"
            onClick={() => setOptions((previous) => [...previous, { option_text: '', is_correct: false }])}
            className="text-sm text-primary-700 underline"
          >
            {t['management.teacherTraining.addOption']}
          </button>
          {questionError && <p className="text-sm text-danger-600">{questionError}</p>}
          <button
            type="submit"
            disabled={filledOptionCount < 2}
            className="block rounded-md bg-primary-500 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
          >
            {t['management.teacherTraining.addQuestion']}
          </button>
        </form>
      </div>
    </div>
  )
}
