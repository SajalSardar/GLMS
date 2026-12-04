import { useEffect, useRef, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import {
  ApiError,
  getMyTeacherTrainingCourse,
  saveTeacherTrainingExamAttemptAnswer,
  startTeacherTrainingExamAttempt,
  submitTeacherTrainingExamAttempt,
  type TeacherTrainingExamAttemptResult,
  type TeacherTrainingMyCourseExam,
  type TeacherTrainingStartedAttempt,
} from '@ttla/api-client'
import { useAuth } from '@ttla/auth'
import { useLocale } from '../lib/locale'
import { pickLocalized } from '@ttla/i18n'

type RunnerStatus = 'setup' | 'in_progress' | 'submitted'

function messageFromApiError(error: unknown): string {
  if (error instanceof ApiError) {
    const firstFieldErrors = error.errors ? Object.values(error.errors)[0] : undefined
    return firstFieldErrors?.[0] ?? error.message
  }

  return error instanceof Error ? error.message : String(error)
}

export default function TrainingExamRunnerPage() {
  const { t, locale } = useLocale()
  const { courseId } = useParams<{ courseId: string }>()
  const { token } = useAuth()
  const navigate = useNavigate()

  const id = Number(courseId)

  // `exam` stays null both while the course is still loading AND for a
  // course that genuinely has no exam configured — `examLoaded` is what
  // tells those two cases apart (without it, a course with no exam would
  // show the loading message forever instead of a clear "no exam" state).
  const [examLoaded, setExamLoaded] = useState(false)
  const [exam, setExam] = useState<TeacherTrainingMyCourseExam | null>(null)
  const [loadError, setLoadError] = useState<string | null>(null)

  const [status, setStatus] = useState<RunnerStatus>('setup')
  const [attempt, setAttempt] = useState<TeacherTrainingStartedAttempt | null>(null)
  const [answers, setAnswers] = useState<Record<number, number[]>>({})
  const [remainingSeconds, setRemainingSeconds] = useState<number | null>(null)
  const [result, setResult] = useState<TeacherTrainingExamAttemptResult | null>(null)
  const [starting, setStarting] = useState(false)
  const [startError, setStartError] = useState<string | null>(null)
  const [submitting, setSubmitting] = useState(false)
  const [submitError, setSubmitError] = useState<string | null>(null)

  // The latest in-flight saveTeacherTrainingExamAttemptAnswer() promise per
  // question. handleOptionChange() fires that save on every click without
  // awaiting it (so selecting an option never blocks the UI), which means
  // selecting an answer and immediately clicking Submit could otherwise
  // have the submit call land before a still-in-flight answer save
  // commits. handleSubmit() awaits every promise still in this map (via
  // Promise.allSettled) before submitting.
  const pendingSaves = useRef<Map<number, Promise<unknown>>>(new Map())

  // Once the countdown reaches zero, further interaction is blocked (see
  // the `in_progress` render below and the guards in handleOptionChange/
  // handleSubmit) — the backend's finalizeIfExpired()/saveAnswer() already
  // enforce the time limit server-side regardless of what the frontend
  // does, but without this the UI would let a teacher keep clicking
  // options past the deadline while their saves silently 422 and get
  // swallowed, with no feedback that nothing is actually being saved.
  const timeExpired = remainingSeconds !== null && remainingSeconds <= 0

  useEffect(() => {
    if (!token || !id) return
    getMyTeacherTrainingCourse(id, token)
      .then((response) => {
        setExam(response.data.exam)
      })
      .catch((error) => {
        setLoadError(messageFromApiError(error))
      })
      .finally(() => setExamLoaded(true))
  }, [token, id])

  useEffect(() => {
    if (status !== 'in_progress' || remainingSeconds === null) return
    const timer = setInterval(
      () => setRemainingSeconds((seconds) => (seconds !== null ? Math.max(0, seconds - 1) : seconds)),
      1000
    )
    return () => clearInterval(timer)
  }, [status, remainingSeconds])

  // Deliberately never fired from an effect on mount: startTeacherTrainingExamAttempt()
  // is NOT idempotent — every call creates a brand new attempt row and
  // consumes one of the exam's max_attempts, so a page refresh mid-setup
  // must never silently burn an attempt. It only ever runs from this
  // explicit button click.
  function handleStart() {
    if (!token || !exam || starting) return
    setStarting(true)
    setStartError(null)
    startTeacherTrainingExamAttempt(exam.id, token)
      .then((response) => {
        setAttempt(response.data)
        setAnswers({})
        pendingSaves.current.clear()
        setRemainingSeconds(response.data.time_limit_minutes ? response.data.time_limit_minutes * 60 : null)
        setStatus('in_progress')
      })
      .catch((error) => setStartError(messageFromApiError(error)))
      .finally(() => setStarting(false))
  }

  function handleOptionChange(questionId: number, optionId: number) {
    // Belt-and-suspenders alongside the disabled radio inputs below (see
    // the in_progress render) — once time is up, no further answer
    // changes are accepted, tracked, or saved.
    if (timeExpired) return

    setAnswers((previous) => ({ ...previous, [questionId]: [optionId] }))
    if (!token || !attempt) return

    // Save-as-you-go convenience only — never awaited here, so a failure
    // is not worth surfacing as a user-facing error. The promise is still
    // tracked in pendingSaves so handleSubmit() can wait for it first.
    const savePromise = saveTeacherTrainingExamAttemptAnswer(attempt.id, questionId, [optionId], token).catch(
      (error) => {
        console.warn('Failed to save exam attempt answer', error)
      }
    )
    pendingSaves.current.set(questionId, savePromise)
  }

  function handleSubmit() {
    if (!token || !attempt || submitting || timeExpired) return
    setSubmitting(true)
    setSubmitError(null)
    // Let every answer save still in flight land before submitting —
    // otherwise the submit call can race a save that hasn't committed
    // yet, grading without an answer the teacher visibly selected.
    Promise.allSettled(Array.from(pendingSaves.current.values())).then(() =>
      submitTeacherTrainingExamAttempt(attempt.id, token)
        .then((response) => {
          setResult(response.data)
          setStatus('submitted')
        })
        .catch((error) => setSubmitError(messageFromApiError(error)))
        .finally(() => setSubmitting(false))
    )
  }

  if (!examLoaded) {
    return <p className="px-4 py-6 lg:px-6">{t['teacher.training.loading']}</p>
  }

  if (loadError) {
    return (
      <section className="px-4 py-6 lg:px-6">
        <p className="rounded-md bg-danger-50 px-4 py-3 text-sm text-danger-600">{loadError}</p>
      </section>
    )
  }

  if (!exam) {
    return (
      <section className="px-4 py-6 lg:px-6">
        <p className="rounded-md bg-primary-50 px-4 py-3 text-sm text-primary-700">{t['teacher.training.noExam']}</p>
      </section>
    )
  }

  if (!exam.is_takeable && status === 'setup') {
    return (
      <section className="px-4 py-6 lg:px-6">
        <p className="rounded-md bg-primary-50 px-4 py-3 text-sm text-primary-700">
          {t['teacher.training.examNotAvailable']}
        </p>
      </section>
    )
  }

  if (status === 'setup') {
    return (
      <section className="px-4 py-6 text-center lg:px-6">
        <h1 className="text-xl font-bold text-primary-800">{t['teacher.training.readyToStart']}</h1>
        <p className="mt-2 text-sm text-primary-600">
          {exam.time_limit_minutes
            ? `${exam.time_limit_minutes} ${t['teacher.training.minutes']}`
            : t['teacher.training.noTimeLimit']}
        </p>
        {startError && <p className="mt-2 text-sm text-danger-600">{startError}</p>}
        <button
          type="button"
          onClick={handleStart}
          disabled={starting}
          className="mt-4 inline-flex min-h-11 cursor-pointer items-center justify-center rounded-md bg-primary-500 px-6 py-2 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50"
        >
          {t['teacher.training.startExam']}
        </button>
      </section>
    )
  }

  if (status === 'in_progress' && attempt) {
    return (
      <section className="px-4 py-6 lg:px-6">
        {remainingSeconds !== null && (
          <p className="mb-4 text-right text-sm font-semibold text-primary-700">
            {Math.floor(remainingSeconds / 60)}:{String(remainingSeconds % 60).padStart(2, '0')}
          </p>
        )}
        {timeExpired && (
          <p className="mb-4 rounded-md bg-danger-50 px-4 py-3 text-sm font-medium text-danger-600">
            {t['teacher.training.timeUp']}
          </p>
        )}
        <div className="space-y-6">
          {attempt.questions.map((question) => (
            <div key={question.id} className="rounded-md bg-white p-4 shadow-sm">
              <p className="font-semibold text-primary-800">{pickLocalized(locale, question.question_text, question.bn_question_text)}</p>
              <div className="mt-2 space-y-1">
                {question.options.map((option) => (
                  <label key={option.id} className="flex min-h-11 items-center gap-2 text-sm">
                    <input
                      type="radio"
                      name={`question-${question.id}`}
                      checked={(answers[question.id] ?? [])[0] === option.id}
                      disabled={timeExpired}
                      onChange={() => handleOptionChange(question.id, option.id)}
                    />
                    {pickLocalized(locale, option.option_text, option.bn_option_text)}
                  </label>
                ))}
              </div>
            </div>
          ))}
        </div>
        {submitError && <p className="mt-4 text-sm text-danger-600">{submitError}</p>}
        <button
          type="button"
          onClick={handleSubmit}
          disabled={submitting || timeExpired}
          className="mt-6 inline-flex min-h-11 cursor-pointer items-center justify-center rounded-md bg-primary-500 px-6 py-2 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50"
        >
          {t['teacher.training.submitExam']}
        </button>
      </section>
    )
  }

  return (
    <section className="px-4 py-10 text-center lg:px-6">
      <h1 className="text-2xl font-bold text-primary-800">
        {result?.passed ? t['teacher.training.passed'] : t['teacher.training.failed']}
      </h1>
      <p className="mt-2 text-sm text-primary-600">
        {result?.score} / {result?.total_possible_marks}
      </p>
      <button
        type="button"
        onClick={() => navigate(`/training/${id}`)}
        className="mt-4 inline-flex min-h-11 cursor-pointer items-center justify-center rounded-md bg-primary-500 px-6 py-2 text-sm font-semibold text-white"
      >
        {t['teacher.training.backToCourse']}
      </button>
    </section>
  )
}
