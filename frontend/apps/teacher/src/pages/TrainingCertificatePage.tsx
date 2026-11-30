import { useEffect, useState } from 'react'
import { useParams } from 'react-router-dom'
import { ApiError, getTeacherTrainingCertificate, type TeacherTrainingCertificate } from '@ttla/api-client'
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

export default function TrainingCertificatePage() {
  const { certificateId } = useParams<{ certificateId: string }>()
  const { token } = useAuth()
  const [certificate, setCertificate] = useState<TeacherTrainingCertificate | null>(null)
  // Without this, a 403/500/network failure would leave the teacher on
  // "Loading..." forever, since `certificate` stays null either way.
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    if (!token || !certificateId) return
    getTeacherTrainingCertificate(Number(certificateId), token)
      .then((result) => setCertificate(result.data))
      .catch((caught) => setError(messageFromApiError(caught, t['teacher.training.certificateLoadError'])))
  }, [token, certificateId])

  if (error) {
    return (
      <section className="px-4 py-6 lg:px-6">
        <p className="rounded-md bg-danger-50 px-4 py-3 text-sm text-danger-600">{error}</p>
      </section>
    )
  }

  if (!certificate) {
    return <p className="px-4 py-6 lg:px-6">{t['teacher.training.loading']}</p>
  }

  return (
    <section className="px-4 py-10 lg:px-6">
      <div className="mx-auto max-w-2xl rounded-lg border-4 border-primary-500 bg-white p-10 text-center shadow-sm print:shadow-none">
        <h1 className="text-3xl font-bold text-primary-800">{t['teacher.training.certificateOfCompletion']}</h1>
        <p className="mt-6 text-lg text-primary-700">{certificate.teacher_name}</p>
        <p className="mt-2 text-primary-600">{certificate.course_title}</p>
        <p className="mt-6 text-sm text-primary-500">
          {t['teacher.training.score']}: {certificate.score_percent}%
        </p>
        <p className="mt-1 text-xs text-primary-400">{certificate.certificate_number}</p>
        <p className="mt-1 text-xs text-primary-400">{new Date(certificate.issued_at).toLocaleDateString()}</p>
      </div>
      <div className="mt-6 text-center print:hidden">
        <button
          type="button"
          onClick={() => window.print()}
          className="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-md bg-primary-500 px-6 py-2 text-sm font-semibold text-white"
        >
          {t['teacher.training.print']}
        </button>
      </div>
    </section>
  )
}
