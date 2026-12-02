import { useEffect, useState } from 'react'
import { useParams } from 'react-router-dom'
import { getTeacherTrainingCourse, publishTeacherTrainingCourse, type TeacherTrainingCourse } from '@ttla/api-client'
import { useAuth } from '@ttla/auth'
import { getCommonStrings } from '@ttla/i18n'
import TeacherTrainingVideosTab from '../components/TeacherTrainingVideosTab'
import TeacherTrainingExamTab from '../components/TeacherTrainingExamTab'
import TeacherTrainingProgressTab from '../components/TeacherTrainingProgressTab'
import { buttonPrimary } from '../components/styles'

const t = getCommonStrings('en')

type Tab = 'videos' | 'exam' | 'progress'

const TAB_ICONS: Record<Tab, string> = { videos: '🎬', exam: '📝', progress: '📊' }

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
      <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-white p-5 shadow-sm">
        <div className="min-w-0 flex-1">
          <div className="flex flex-wrap items-center gap-2">
            <h1 className="break-words text-2xl font-bold text-gray-900">{course.title}</h1>
            <span
              className={`rounded-full px-3 py-1 text-xs font-semibold ${
                course.status === 'published' ? 'bg-success-50 text-success-600' : 'bg-gray-100 text-gray-500'
              }`}
            >
              {course.status === 'published'
                ? t['management.teacherTraining.statusPublished']
                : t['management.teacherTraining.statusDraft']}
            </span>
          </div>
          <p className="mt-1 text-sm text-gray-500">{course.level?.name}</p>
        </div>
        {course.status === 'draft' && (
          <button
            type="button"
            onClick={handlePublish}
            disabled={publishing}
            className={`shrink-0 ${buttonPrimary}`}
          >
            {t['management.teacherTraining.publishCourse']}
          </button>
        )}
      </div>

      <div className="mt-4 flex flex-wrap gap-1 rounded-lg bg-gray-100 p-1">
        {(['videos', 'exam', 'progress'] as Tab[]).map((value) => (
          <button
            key={value}
            type="button"
            onClick={() => setTab(value)}
            className={`flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-md py-2 text-sm font-semibold transition-colors ${
              tab === value ? 'bg-white text-primary-700 shadow-sm' : 'text-gray-500 hover:text-gray-700'
            }`}
          >
            <span aria-hidden>{TAB_ICONS[value]}</span>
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
