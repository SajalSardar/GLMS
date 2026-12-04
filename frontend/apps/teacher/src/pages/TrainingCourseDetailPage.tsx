import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { ApiError, getMyTeacherTrainingCourse, type TeacherTrainingMyCourseDetail } from '@ttla/api-client'
import { useAuth } from '@ttla/auth'
import { pickLocalized } from '@ttla/i18n'
import { useLocale } from '../lib/locale'
import TeacherTrainingVideoPlayer from '../components/TeacherTrainingVideoPlayer'

function messageFromApiError(error: unknown, fallback: string): string {
  if (error instanceof ApiError) {
    const firstFieldErrors = error.errors ? Object.values(error.errors)[0] : undefined
    return firstFieldErrors?.[0] ?? error.message ?? fallback
  }

  return fallback
}

export default function TrainingCourseDetailPage() {
  const { t, locale } = useLocale()
  const { courseId } = useParams<{ courseId: string }>()
  const { token } = useAuth()
  const [course, setCourse] = useState<TeacherTrainingMyCourseDetail | null>(null)
  const [activeVideoId, setActiveVideoId] = useState<number | null>(null)
  // `course` stays null both while loading and after a failed load, so the
  // error state is what keeps a 403/500/network failure from leaving the
  // teacher on "Loading..." forever.
  const [error, setError] = useState<string | null>(null)

  const id = Number(courseId)

  function reload() {
    if (!token || !id) return
    getMyTeacherTrainingCourse(id, token)
      .then((result) => {
        setError(null)
        setCourse(result.data)
        setActiveVideoId((current) => current ?? result.data.videos[0]?.id ?? null)
      })
      .catch((caught) => setError(messageFromApiError(caught, t['teacher.training.courseLoadError'])))
  }

  useEffect(reload, [token, id])

  if (error) {
    return (
      <section className="px-4 py-6 lg:px-6">
        <p className="rounded-md bg-danger-50 px-4 py-3 text-sm text-danger-600">{error}</p>
      </section>
    )
  }

  if (!course) {
    return <p className="px-4 py-6 lg:px-6">{t['teacher.training.loading']}</p>
  }

  const activeVideo = course.videos.find((video) => video.id === activeVideoId) ?? course.videos[0]

  return (
    <section className="px-4 py-6 lg:px-6">
      <h1 className="text-2xl font-bold text-primary-800">{pickLocalized(locale, course.title, course.bn_title)}</h1>

      <div className="mt-4 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div className="lg:col-span-2">
          {activeVideo && <TeacherTrainingVideoPlayer video={activeVideo} onProgressSaved={reload} />}
          {activeVideo && activeVideo.materials.length > 0 && (
            <div className="mt-4">
              <h2 className="font-semibold text-primary-800">{t['teacher.training.materials']}</h2>
              <ul className="mt-1 space-y-1">
                {activeVideo.materials.map((material) => (
                  <li key={material.id}>
                    {material.download_url ? (
                      <a
                        href={material.download_url}
                        target="_blank"
                        rel="noreferrer"
                        className="flex min-h-11 items-center text-sm text-primary-600 underline"
                      >
                        {material.title ?? material.original_filename}
                      </a>
                    ) : (
                      <p className="flex min-h-11 items-center text-sm text-primary-600">
                        {material.title ?? material.original_filename}
                      </p>
                    )}
                  </li>
                ))}
              </ul>
            </div>
          )}
        </div>

        <div className="space-y-2">
          <h2 className="font-semibold text-primary-800">{t['teacher.training.videos']}</h2>
          <ul className="space-y-1">
            {course.videos.map((video) => (
              <li key={video.id}>
                <button
                  type="button"
                  onClick={() => setActiveVideoId(video.id)}
                  className={`flex min-h-11 w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm ${
                    video.id === activeVideoId ? 'bg-primary-100 text-primary-800' : 'text-primary-600 hover:bg-primary-50'
                  }`}
                >
                  <span>{pickLocalized(locale, video.title, video.bn_title)}</span>
                  {video.progress_status === 'completed' && (
                    <span className="material-symbols-outlined !text-base text-secondary-600">check_circle</span>
                  )}
                </button>
              </li>
            ))}
          </ul>

          <div className="mt-4 rounded-md border border-primary-100 p-3">
            {course.exam === null ? (
              <p className="text-sm text-primary-500">{t['teacher.training.noExam']}</p>
            ) : course.exam.is_takeable ? (
              <Link
                to={`/training/${course.id}/exam`}
                className="flex min-h-11 items-center justify-center rounded-md bg-primary-500 px-3 py-2 text-center text-sm font-semibold text-white"
              >
                {t['teacher.training.startExam']}
              </Link>
            ) : (
              <p className="text-sm text-primary-500">
                {!course.exam.content_complete
                  ? t['teacher.training.examLockedContent']
                  : t['teacher.training.examLockedAttempts']}
              </p>
            )}
          </div>
        </div>
      </div>
    </section>
  )
}
