import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { listMyTeacherTrainingCertificates, type TeacherTrainingCertificate } from '@ttla/api-client'
import { useAuth } from '@ttla/auth'
import { getCommonStrings } from '@ttla/i18n'

const t = getCommonStrings('en')

export default function TrainingCertificatesPage() {
  const { token } = useAuth()
  const [certificates, setCertificates] = useState<TeacherTrainingCertificate[]>([])
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    if (!token) return
    listMyTeacherTrainingCertificates(token)
      .then((result) => setCertificates(result.data))
      .catch(() => setCertificates([]))
      .finally(() => setLoading(false))
  }, [token])

  return (
    <section className="px-4 py-6 lg:px-6">
      <h1 className="text-2xl font-bold text-primary-800">{t['teacher.training.myCertificates']}</h1>

      {loading && <p className="mt-4 text-sm text-primary-600">{t['teacher.training.loading']}</p>}

      {!loading && certificates.length === 0 && (
        <p className="mt-4 text-sm text-primary-600">{t['teacher.training.noCertificates']}</p>
      )}

      {!loading && certificates.length > 0 && (
        <ul className="mt-4 space-y-2">
          {certificates.map((certificate) => (
            <li key={certificate.id}>
              <Link
                to={`/training/certificates/${certificate.id}`}
                className="block rounded-md bg-white p-4 shadow-sm transition-colors hover:border-primary-400"
              >
                <p className="font-semibold text-primary-800">{certificate.course_title}</p>
                <p className="text-xs text-primary-500">{certificate.certificate_number}</p>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </section>
  )
}
