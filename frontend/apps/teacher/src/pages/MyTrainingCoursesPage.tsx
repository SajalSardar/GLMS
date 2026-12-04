import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { listMyTeacherTrainingCourses, type TeacherTrainingMyCourse } from '@ttla/api-client'
import { useAuth } from '@ttla/auth'
import { useLocale } from '../lib/locale'
import { pickLocalized } from '@ttla/i18n'

export default function MyTrainingCoursesPage() {
  const { t, locale } = useLocale()
  const { token } = useAuth()
  const [courses, setCourses] = useState<TeacherTrainingMyCourse[]>([])
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    if (!token) return
    listMyTeacherTrainingCourses(token)
      .then((result) => setCourses(result.data))
      .catch(() => setCourses([]))
      .finally(() => setLoading(false))
  }, [token])

  return (
    <div className="flex flex-col gap-4 px-4 py-6 lg:px-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-xl font-semibold text-gray-900">{t['teacher.training.title']}</h1>
        <Link
          to="/training/certificates"
          className="inline-flex min-h-11 items-center text-sm font-semibold text-primary-700 underline"
        >
          {t['teacher.training.myCertificates']}
        </Link>
      </div>

      {loading && <p className="text-sm text-gray-500">{t['teacher.training.loading']}</p>}

      {!loading && courses.length === 0 && (
        <p className="rounded-md bg-white p-5 text-sm text-gray-500 shadow-sm">{t['teacher.training.empty']}</p>
      )}

      {!loading && courses.length > 0 && (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {courses.map((course) => (
            <Link
              key={course.id}
              to={`/training/${course.id}`}
              className="rounded-lg border border-gray-100 bg-white p-5 shadow-sm transition-colors hover:border-primary-400"
            >
              <p className="font-semibold text-gray-900">{pickLocalized(locale, course.title, course.bn_title)}</p>
              <p className="mt-1 text-xs text-gray-500">{pickLocalized(locale, course.level.name, course.level.bn_name)}</p>
              <div className="mt-3 h-2 w-full rounded-full bg-gray-100">
                <div
                  className="h-2 rounded-full bg-primary-500"
                  style={{ width: `${course.video_progress_percent}%` }}
                />
              </div>
              <p className="mt-1 text-xs text-gray-500">{course.video_progress_percent}%</p>
              {course.completed && (
                <p className="mt-2 text-xs font-semibold text-success-600">{t['teacher.training.completed']}</p>
              )}
            </Link>
          ))}
        </div>
      )}
    </div>
  )
}
