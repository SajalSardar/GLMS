import { useEffect, useState } from 'react'
import { useParams } from 'react-router-dom'
import { getTeacherTrainingCourse, publishTeacherTrainingCourse, type TeacherTrainingCourse } from '@ttla/api-client'
import { useAuth } from '@ttla/auth'
import { getCommonStrings } from '@ttla/i18n'
import TeacherTrainingVideosTab from '../components/TeacherTrainingVideosTab'
import TeacherTrainingExamTab from '../components/TeacherTrainingExamTab'
import TeacherTrainingProgressTab from '../components/TeacherTrainingProgressTab'

const t = getCommonStrings('en')

type Tab = 'videos' | 'exam' | 'progress'

export default function TeacherTrainingCourseDetailPage() {
  const { courseId } = useParams<{ courseId: string }>()
  const { token } = useAuth()
  const [course, setCourse] = useState<TeacherTrainingCourse | null>(null)
  const [tab, setTab] = useState<Tab>('videos')
  const [publishing, setPublishing] = useState(false)

  const id = Number(courseId)

  useEffect(() => {
    if (!token || !id) return
    getTeacherTrainingCourse(id, token)
      .then((result) => setCourse(result.data))
      .catch(() => setCourse(null))
  }, [token, id])

  function handlePublish() {
    if (!token) return
    setPublishing(true)
    publishTeacherTrainingCourse(id, token)
      .then((result) => setCourse(result.data))
      .finally(() => setPublishing(false))
  }

  if (!course) {
    return <p className="px-4 py-6">{t['management.table.loading']}</p>
  }

  return (
    <section className="px-4 py-6 lg:px-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="min-w-0 flex-1">
          <h1 className="break-words text-2xl font-bold text-primary-800">{course.title}</h1>
          <p className="text-sm text-primary-600">
            {course.level?.name} · {course.status}
          </p>
        </div>
        {course.status === 'draft' && (
          <button
            type="button"
            onClick={handlePublish}
            disabled={publishing}
            className="min-h-11 shrink-0 rounded-md bg-primary-500 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-600 disabled:opacity-50"
          >
            {t['management.teacherTraining.publishCourse']}
          </button>
        )}
      </div>

      <div className="mt-4 flex flex-wrap gap-2 border-b border-primary-100">
        {(['videos', 'exam', 'progress'] as Tab[]).map((value) => (
          <button
            key={value}
            type="button"
            onClick={() => setTab(value)}
            className={`inline-flex min-h-11 items-center justify-center px-4 py-2 text-sm font-semibold ${tab === value ? 'border-b-2 border-primary-500 text-primary-800' : 'text-primary-500'}`}
          >
            {t[`management.teacherTraining.tab.${value}` as keyof typeof t]}
          </button>
        ))}
      </div>

      <div className="mt-4">
        {tab === 'videos' && <TeacherTrainingVideosTab courseId={id} />}
        {tab === 'exam' && <TeacherTrainingExamTab courseId={id} />}
        {tab === 'progress' && <TeacherTrainingProgressTab courseId={id} />}
      </div>
    </section>
  )
}
