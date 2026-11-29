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
    <div className="overflow-x-auto rounded-md bg-white p-4 shadow-sm">
      <table className="w-full text-left text-sm">
        <thead>
          <tr className="border-b border-primary-100 text-primary-600">
            <th className="py-2">{t['management.teacherTraining.teacher']}</th>
            <th className="py-2">{t['management.teacherTraining.videoProgress']}</th>
            <th className="py-2">{t['management.teacherTraining.attempts']}</th>
            <th className="py-2">{t['management.teacherTraining.passed']}</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <tr key={row.teacher_user_id} className="border-b border-primary-50">
              <td className="py-2">{row.teacher_name}</td>
              <td className="py-2">{row.video_progress_percent}%</td>
              <td className="py-2">{row.attempt_count}</td>
              <td className="py-2">{row.passed ? t['management.fields.yes'] : t['management.fields.no']}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}
