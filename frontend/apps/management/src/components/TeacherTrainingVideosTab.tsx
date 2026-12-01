import { type FormEvent, useEffect, useState } from 'react'
import {
  ApiError,
  createTeacherTrainingMaterial,
  createTeacherTrainingVideo,
  deleteTeacherTrainingMaterial,
  deleteTeacherTrainingVideo,
  getTeacherTrainingCourse,
  type TeacherTrainingVideo,
} from '@ttla/api-client'
import { useAuth } from '@ttla/auth'
import { getCommonStrings } from '@ttla/i18n'
import { inputClass } from './styles'

const t = getCommonStrings('en')

function messageFromApiError(error: unknown, fallback: string): string {
  if (error instanceof ApiError) {
    const firstFieldErrors = error.errors ? Object.values(error.errors)[0] : undefined
    return firstFieldErrors?.[0] ?? error.message ?? fallback
  }

  return fallback
}

export default function TeacherTrainingVideosTab({ courseId }: { courseId: number }) {
  const { token } = useAuth()
  const [videos, setVideos] = useState<TeacherTrainingVideo[]>([])
  const [sourceType, setSourceType] = useState<'youtube' | 'upload'>('youtube')
  const [title, setTitle] = useState('')
  const [youtubeVideoId, setYoutubeVideoId] = useState('')
  const [durationMinutes, setDurationMinutes] = useState('')
  const [file, setFile] = useState<File | null>(null)
  const [submitting, setSubmitting] = useState(false)
  const [error, setError] = useState<string | null>(null)

  function reload() {
    if (!token) return
    getTeacherTrainingCourse(courseId, token)
      .then((result) => {
        setError(null)
        setVideos(result.data.videos ?? [])
      })
      .catch((caught) => setError(messageFromApiError(caught, t['management.teacherTraining.loadError'])))
  }

  useEffect(reload, [token, courseId])

  function handleAddVideo(event: FormEvent) {
    event.preventDefault()
    if (!token) return

    const formData = new FormData()
    formData.append('teacher_training_course_id', String(courseId))
    formData.append('source_type', sourceType)
    formData.append('title', title)
    // The backend stores (and does its completion math against) seconds, but
    // minutes is what a trainer actually knows about a video — same conversion
    // the class-video form does.
    formData.append('duration_seconds', String(Number(durationMinutes) * 60))
    if (sourceType === 'youtube') {
      formData.append('youtube_video_id', youtubeVideoId)
    } else if (file) {
      formData.append('file', file)
    }

    setSubmitting(true)
    setError(null)
    createTeacherTrainingVideo(formData, token)
      .then(() => {
        setTitle('')
        setYoutubeVideoId('')
        setDurationMinutes('')
        setFile(null)
        reload()
      })
      .catch((caught) => setError(messageFromApiError(caught, t['management.teacherTraining.saveError'])))
      .finally(() => setSubmitting(false))
  }

  function handleDeleteVideo(id: number) {
    if (!token) return
    setError(null)
    deleteTeacherTrainingVideo(id, token)
      .then(reload)
      .catch((caught) => setError(messageFromApiError(caught, t['management.teacherTraining.deleteError'])))
  }

  function handleUploadMaterial(videoId: number, materialFile: File) {
    if (!token) return
    setError(null)
    const formData = new FormData()
    formData.append('teacher_training_video_id', String(videoId))
    formData.append('type', 'pdf')
    formData.append('file', materialFile)
    createTeacherTrainingMaterial(formData, token)
      .then(reload)
      .catch((caught) => setError(messageFromApiError(caught, t['management.teacherTraining.uploadError'])))
  }

  function handleDeleteMaterial(id: number) {
    if (!token) return
    setError(null)
    deleteTeacherTrainingMaterial(id, token)
      .then(reload)
      .catch((caught) => setError(messageFromApiError(caught, t['management.teacherTraining.deleteError'])))
  }

  return (
    <div className="space-y-6">
      {error && <p className="rounded-md bg-danger-50 px-4 py-3 text-sm text-danger-600">{error}</p>}

      <form onSubmit={handleAddVideo} className="space-y-3 rounded-md bg-white p-4 shadow-sm">
        <div className="flex gap-4">
          <label className="flex min-h-11 items-center gap-1 text-sm">
            <input type="radio" checked={sourceType === 'youtube'} onChange={() => setSourceType('youtube')} /> YouTube
          </label>
          <label className="flex min-h-11 items-center gap-1 text-sm">
            <input type="radio" checked={sourceType === 'upload'} onChange={() => setSourceType('upload')} />{' '}
            {t['management.teacherTraining.uploadFile']}
          </label>
        </div>
        <input
          className={`${inputClass} w-full`}
          value={title}
          onChange={(event) => setTitle(event.target.value)}
          placeholder={t['management.teacherTraining.videoTitle']}
          required
        />
        {sourceType === 'youtube' ? (
          <input
            className={`${inputClass} w-full`}
            value={youtubeVideoId}
            onChange={(event) => setYoutubeVideoId(event.target.value)}
            placeholder="YouTube video ID"
            required
          />
        ) : (
          <input
            type="file"
            accept="video/mp4,video/quicktime,video/webm"
            onChange={(event) => setFile(event.target.files?.[0] ?? null)}
            required
            className="h-11 w-full text-sm"
          />
        )}
        {/* Required for both source types: without a duration the backend can
            never mark the video completed, so the exam never unlocks. */}
        <label className="flex flex-col gap-1.5 text-sm text-primary-700">
          {t['management.teacherTraining.durationMinutes']}
          <input
            type="number"
            min={1}
            className={inputClass}
            value={durationMinutes}
            onChange={(event) => setDurationMinutes(event.target.value)}
            required
          />
        </label>
        <button
          type="submit"
          disabled={submitting}
          className="inline-flex min-h-11 items-center justify-center rounded-md bg-primary-500 px-4 py-2 text-sm font-semibold text-white"
        >
          {t['management.teacherTraining.addVideo']}
        </button>
      </form>

      <ul className="space-y-4">
        {videos.map((video) => (
          <li key={video.id} className="rounded-md bg-white p-4 shadow-sm">
            <div className="flex items-center justify-between gap-2">
              <span className="min-w-0 flex-1 break-words font-semibold text-primary-800">{video.title}</span>
              <button
                type="button"
                onClick={() => handleDeleteVideo(video.id)}
                className="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center text-sm text-danger-600"
              >
                {t['management.table.delete']}
              </button>
            </div>
            <ul className="mt-2 space-y-1">
              {(video.materials ?? []).map((material) => (
                <li key={material.id} className="flex items-center justify-between gap-2 text-sm text-primary-600">
                  <span className="min-w-0 flex-1 break-words">{material.title ?? material.original_filename}</span>
                  <button
                    type="button"
                    onClick={() => handleDeleteMaterial(material.id)}
                    className="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center text-danger-600"
                  >
                    {t['management.table.delete']}
                  </button>
                </li>
              ))}
            </ul>
            <input
              type="file"
              accept="application/pdf"
              className="mt-2 h-11 w-full text-sm"
              onChange={(event) => {
                const selected = event.target.files?.[0]
                if (selected) handleUploadMaterial(video.id, selected)
              }}
            />
          </li>
        ))}
      </ul>
    </div>
  )
}
