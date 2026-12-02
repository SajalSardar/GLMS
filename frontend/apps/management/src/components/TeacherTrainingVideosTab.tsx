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
import FileDropzone from './FileDropzone'
import { buttonPrimary, inputClass } from './styles'

const t = getCommonStrings('en')

function messageFromApiError(error: unknown, fallback: string): string {
  if (error instanceof ApiError) {
    const firstFieldErrors = error.errors ? Object.values(error.errors)[0] : undefined
    return firstFieldErrors?.[0] ?? error.message ?? fallback
  }

  return fallback
}

function formatDuration(seconds: number | null): string {
  if (!seconds) return '—'
  return `${Math.round(seconds / 60)} min`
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
  const [uploadingMaterialFor, setUploadingMaterialFor] = useState<number | null>(null)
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
    if (sourceType === 'upload' && !file) return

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
    setUploadingMaterialFor(videoId)
    const formData = new FormData()
    formData.append('teacher_training_video_id', String(videoId))
    formData.append('type', 'pdf')
    formData.append('file', materialFile)
    createTeacherTrainingMaterial(formData, token)
      .then(reload)
      .catch((caught) => setError(messageFromApiError(caught, t['management.teacherTraining.uploadError'])))
      .finally(() => setUploadingMaterialFor(null))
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

      <form onSubmit={handleAddVideo} className="space-y-3 rounded-lg bg-white p-5 shadow-sm">
        <div className="flex flex-wrap gap-2 rounded-md bg-gray-50 p-1 text-sm">
          <button
            type="button"
            onClick={() => setSourceType('youtube')}
            className={`min-h-11 flex-1 rounded-md py-1.5 font-medium transition-colors ${
              sourceType === 'youtube' ? 'bg-white text-primary-700 shadow-sm' : 'text-gray-500'
            }`}
          >
            ▶ YouTube
          </button>
          <button
            type="button"
            onClick={() => setSourceType('upload')}
            className={`min-h-11 flex-1 rounded-md py-1.5 font-medium transition-colors ${
              sourceType === 'upload' ? 'bg-white text-primary-700 shadow-sm' : 'text-gray-500'
            }`}
          >
            ⬆ {t['management.teacherTraining.uploadFile']}
          </button>
        </div>
        <input
          value={title}
          onChange={(event) => setTitle(event.target.value)}
          placeholder={t['management.teacherTraining.videoTitle']}
          className={`w-full ${inputClass}`}
          required
        />
        {sourceType === 'youtube' ? (
          <input
            value={youtubeVideoId}
            onChange={(event) => setYoutubeVideoId(event.target.value)}
            placeholder="YouTube video ID"
            className={`w-full ${inputClass}`}
            required
          />
        ) : (
          <FileDropzone
            accept="video/mp4,video/quicktime,video/webm"
            icon="video"
            hint={t['management.teacherTraining.dropzoneVideoHint']}
            selectedFile={file}
            onFileSelected={setFile}
            onClear={() => setFile(null)}
          />
        )}
        {/* Required for both source types: without a duration the backend can
            never mark the video completed, so the exam never unlocks. */}
        <label className="block text-sm text-gray-600">
          {t['management.teacherTraining.durationMinutes']}
          <input
            type="number"
            min={1}
            value={durationMinutes}
            onChange={(event) => setDurationMinutes(event.target.value)}
            className={`mt-1 w-full ${inputClass}`}
            required
          />
        </label>
        <button type="submit" disabled={submitting} className={buttonPrimary}>
          {t['management.teacherTraining.addVideo']}
        </button>
      </form>

      {videos.length === 0 ? (
        <p className="rounded-lg bg-white p-5 text-center text-sm text-gray-400 shadow-sm">
          {t['management.teacherTraining.noVideosYet']}
        </p>
      ) : (
        <ul className="space-y-4">
          {videos.map((video) => (
            <li key={video.id} className="rounded-lg bg-white p-5 shadow-sm">
              <div className="flex items-center gap-3">
                <span
                  className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary-50 text-primary-600"
                  aria-hidden
                >
                  {video.source_type === 'youtube' ? '▶' : '⬆'}
                </span>
                <div className="min-w-0 flex-1 break-words">
                  <p className="font-semibold text-gray-800">{video.title}</p>
                  <p className="text-xs text-gray-400">{formatDuration(video.duration_seconds)}</p>
                </div>
                <button
                  type="button"
                  onClick={() => handleDeleteVideo(video.id)}
                  className="inline-flex min-h-11 shrink-0 items-center justify-center text-sm text-danger-600 hover:underline"
                >
                  {t['management.table.delete']}
                </button>
              </div>

              {(video.materials ?? []).length > 0 && (
                <div className="mt-3 flex flex-wrap gap-2">
                  {(video.materials ?? []).map((material) => (
                    <span
                      key={material.id}
                      className="flex max-w-full items-center gap-1 rounded-full bg-gray-100 px-3 py-1 text-xs text-gray-600"
                    >
                      <span className="min-w-0 flex-1 break-words">
                        📄 {material.title ?? material.original_filename}
                      </span>
                      <button
                        type="button"
                        onClick={() => handleDeleteMaterial(material.id)}
                        className="ml-1 inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center text-gray-400 hover:text-danger-600"
                        aria-label={t['management.table.delete']}
                      >
                        ✕
                      </button>
                    </span>
                  ))}
                </div>
              )}

              <div className="mt-3">
                <FileDropzone
                  accept="application/pdf"
                  icon="pdf"
                  hint={t['management.teacherTraining.dropzoneMaterialHint']}
                  busy={uploadingMaterialFor === video.id}
                  onFileSelected={(selected) => handleUploadMaterial(video.id, selected)}
                />
              </div>
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}
