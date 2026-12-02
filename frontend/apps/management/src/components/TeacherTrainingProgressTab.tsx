import { useEffect, useState } from 'react'
import { ApiError, getTeacherTrainingCourseProgress, type TeacherTrainingCourseProgressRow } from '@ttla/api-client'
import { useAuth } from '@ttla/auth'
import { getCommonStrings } from '@ttla/i18n'

const t = getCommonStrings('en')

function messageFromApiError(error: unknown, fallback: string): string {
  if (error instanceof ApiError) {
    const firstFieldErrors = error.errors ? Object.values(error.errors)[0] : undefined
    return firstFieldErrors?.[0] ?? error.message ?? fallback
  }

  return fallback
}

export default function TeacherTrainingProgressTab({ courseId }: { courseId: number }) {
  const { token } = useAuth()
  const [rows, setRows] = useState<TeacherTrainingCourseProgressRow[]>([])
  // An empty roster and a failed load look identical in the table, so the
  // failure needs to say so rather than quietly rendering nothing.
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    if (!token) return
    getTeacherTrainingCourseProgress(courseId, token)
      .then((result) => {
        setError(null)
        setRows(result.data)
      })
      .catch((caught) => setError(messageFromApiError(caught, t['management.teacherTraining.progressLoadError'])))
  }, [token, courseId])

  if (error) {
    return <p className="rounded-md bg-danger-50 px-4 py-3 text-sm text-danger-600">{error}</p>
  }

  return (
    <div className="overflow-x-auto rounded-lg bg-white p-5 shadow-sm">
      <table className="w-full text-left text-sm">
        <thead>
          <tr className="border-b border-gray-100 text-gray-500">
            <th className="py-2 font-medium">{t['management.teacherTraining.teacher']}</th>
            <th className="py-2 font-medium">{t['management.teacherTraining.videoProgress']}</th>
            <th className="py-2 font-medium">{t['management.teacherTraining.attempts']}</th>
            <th className="py-2 font-medium">{t['management.teacherTraining.passed']}</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <tr key={row.teacher_user_id} className="border-b border-gray-50">
              <td className="py-3 text-gray-800">{row.teacher_name}</td>
              <td className="py-3">
                <div className="flex items-center gap-2">
                  <div className="h-2 w-28 overflow-hidden rounded-full bg-gray-100">
                    <div
                      className="h-full rounded-full bg-primary-500"
                      style={{ width: `${Math.min(100, Math.max(0, row.video_progress_percent))}%` }}
                    />
                  </div>
                  <span className="text-xs text-gray-500">{row.video_progress_percent}%</span>
                </div>
              </td>
              <td className="py-3 text-gray-600">{row.attempt_count}</td>
              <td className="py-3">
                <span
                  className={`rounded-full px-2.5 py-0.5 text-xs font-medium ${
                    row.passed ? 'bg-success-50 text-success-600' : 'bg-gray-100 text-gray-500'
                  }`}
                >
                  {row.passed ? t['management.fields.yes'] : t['management.fields.no']}
                </span>
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}
