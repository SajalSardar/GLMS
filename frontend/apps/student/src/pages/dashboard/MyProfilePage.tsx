import { useEffect, useState, type ReactNode } from 'react'
import { ApiError, getMe, getStudentProfile, updateMe, updateMyPassword, type GuardianRelation, type Me, type StudentProfile } from '@nep/api-client'
import { pickLocalized } from '@nep/i18n'
import { useAuth } from '@nep/auth'
import { useActiveStudentProfile } from '../../lib/useActiveStudentProfile'
import { useLocale } from '../../lib/locale'

const inputClass =
  'h-11 w-full rounded-md border border-gray-200 bg-white px-3 text-sm text-gray-800 outline-none transition-colors focus:border-primary-500'
const buttonPrimary =
  'cursor-pointer self-start rounded-md bg-primary-500 px-5 py-3 text-sm font-semibold text-white transition-colors hover:bg-[#EB1F27] disabled:cursor-not-allowed disabled:opacity-60'

function Field({ label, value }: { label: string; value: ReactNode }) {
  return (
    <div className="flex flex-col gap-1">
      <span className="text-xs text-gray-500">{label}</span>
      <span className="text-sm font-medium text-gray-800">{value}</span>
    </div>
  )
}

function SectionCard({ title, children }: { title: string; children: ReactNode }) {
  return (
    <div className="rounded-md bg-white p-5 shadow-sm md:p-6">
      <h3 className="mb-4 text-base font-semibold text-gray-800">{title}</h3>
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">{children}</div>
    </div>
  )
}

// Read-only for a student session — a student can only change their
// password here (see ChangePasswordForm below), never their own name/
// email/phone. Account identity comes from /me (whoever is actually
// authenticated).
function AccountInfoView({ me, t }: { me: Me; t: ReturnType<typeof useLocale>['t'] }) {
  return (
    <SectionCard title={t['student.profile.accountInfo']}>
      <Field label={t['student.profile.name']} value={me.name} />
      <Field label={t['student.profile.bnName']} value={me.bn_name ?? t['student.profile.notAvailable']} />
      <Field label={t['student.profile.email']} value={me.email ?? t['student.profile.notAvailable']} />
      <Field label={t['student.profile.phone']} value={me.phone ?? t['student.profile.notAvailable']} />
    </SectionCard>
  )
}

// Editable — unlike a student session, a guardian session may update
// their own account details (the child's record below stays read-only
// either way; only the signed-in guardian's own identity is editable).
function AccountInfoForm({
  me,
  onUpdated,
  t,
}: {
  me: Me
  onUpdated: (me: Me) => void
  t: ReturnType<typeof useLocale>['t']
}) {
  const { token, setName } = useAuth()
  const [name, setNameField] = useState(me.name)
  const [bnName, setBnName] = useState(me.bn_name ?? '')
  const [email, setEmail] = useState(me.email ?? '')
  const [phone, setPhone] = useState(me.phone ?? '')
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [formError, setFormError] = useState<string | null>(null)
  const [success, setSuccess] = useState(false)
  const [submitting, setSubmitting] = useState(false)

  async function handleSubmit() {
    if (!token) return

    setSubmitting(true)
    setErrors({})
    setFormError(null)
    setSuccess(false)

    try {
      const result = await updateMe({ name, bn_name: bnName || null, email: email || null, phone: phone || null }, token)
      onUpdated(result.data)
      setName(result.data.name)
      setSuccess(true)
    } catch (caught) {
      if (caught instanceof ApiError && caught.errors) {
        const mapped: Record<string, string> = {}
        for (const [key, messages] of Object.entries(caught.errors)) {
          mapped[key] = messages[0]
        }
        setErrors(mapped)
      } else {
        setFormError(caught instanceof Error ? caught.message : String(caught))
      }
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div className="rounded-md bg-white p-5 shadow-sm md:p-6">
      <h3 className="mb-4 text-base font-semibold text-gray-800">{t['student.profile.accountInfo']}</h3>
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <label className="flex flex-col gap-1.5 text-sm">
          <span className="font-medium text-gray-700">{t['student.profile.name']}</span>
          <input className={inputClass} value={name} onChange={(event) => setNameField(event.target.value)} />
          {errors.name && <span className="text-xs text-danger-500">{errors.name}</span>}
        </label>
        <label className="flex flex-col gap-1.5 text-sm">
          <span className="font-medium text-gray-700">{t['student.profile.bnName']}</span>
          <input className={inputClass} value={bnName} onChange={(event) => setBnName(event.target.value)} />
          {errors.bn_name && <span className="text-xs text-danger-500">{errors.bn_name}</span>}
        </label>
        <label className="flex flex-col gap-1.5 text-sm">
          <span className="font-medium text-gray-700">{t['student.profile.email']}</span>
          <input className={inputClass} type="email" value={email} onChange={(event) => setEmail(event.target.value)} />
          {errors.email && <span className="text-xs text-danger-500">{errors.email}</span>}
        </label>
        <label className="flex flex-col gap-1.5 text-sm">
          <span className="font-medium text-gray-700">{t['student.profile.phone']}</span>
          <input className={inputClass} value={phone} onChange={(event) => setPhone(event.target.value)} />
          {errors.phone && <span className="text-xs text-danger-500">{errors.phone}</span>}
        </label>
      </div>

      {formError && <p className="mt-4 rounded-md bg-danger-50 px-4 py-3 text-sm text-danger-600">{formError}</p>}
      {success && <p className="mt-4 rounded-md bg-success-50 px-4 py-3 text-sm text-success-700">{t['student.profile.updateSuccess']}</p>}

      <div className="mt-5">
        <button type="button" className={buttonPrimary} onClick={handleSubmit} disabled={submitting}>
          {submitting ? t['student.profile.saving'] : t['student.profile.save']}
        </button>
      </div>
    </div>
  )
}

function StudentInfoView({ profile, t, locale }: { profile: StudentProfile; t: ReturnType<typeof useLocale>['t']; locale: ReturnType<typeof useLocale>['locale'] }) {
  const genderLabels: Record<'male' | 'female' | 'other', string> = {
    male: t['student.profile.gender.male'],
    female: t['student.profile.gender.female'],
    other: t['student.profile.gender.other'],
  }
  const na = t['student.profile.notAvailable']

  return (
    <SectionCard title={t['student.profile.studentInfo']}>
      <Field label={t['student.profile.name']} value={profile.user?.name ?? na} />
      <Field label={t['student.profile.bnName']} value={profile.user?.bn_name ?? na} />
      <Field label={t['student.profile.school']} value={profile.school ? pickLocalized(locale, profile.school.name, profile.school.bn_name) : na} />
      <Field label={t['student.profile.district']} value={profile.district ? pickLocalized(locale, profile.district.name, profile.district.bn_name) : na} />
      <Field label={t['student.profile.class']} value={profile.class ? pickLocalized(locale, profile.class.name, profile.class.bn_name) : na} />
      <Field label={t['student.profile.section']} value={profile.section ? pickLocalized(locale, profile.section.name, profile.section.bn_name) : na} />
      <Field label={t['student.profile.studentId']} value={profile.student_id ?? na} />
      <Field label={t['student.profile.rollNumber']} value={profile.roll_number ?? na} />
      <Field label={t['student.profile.admissionDate']} value={profile.admission_date ?? na} />
      <Field label={t['student.profile.dateOfBirth']} value={profile.date_of_birth ?? na} />
      <Field label={t['student.profile.gender']} value={profile.gender ? genderLabels[profile.gender] : na} />
      <Field label={t['student.profile.bloodGroup']} value={profile.blood_group ?? na} />
      <Field label={t['student.profile.presentAddress']} value={profile.present_address ?? na} />
      <Field label={t['student.profile.permanentAddress']} value={profile.permanent_address ?? na} />
    </SectionCard>
  )
}

function GuardiansView({ profile, t }: { profile: StudentProfile; t: ReturnType<typeof useLocale>['t'] }) {
  const relationLabels: Record<GuardianRelation, string> = {
    father: t['student.profile.relation.father'],
    mother: t['student.profile.relation.mother'],
    guardian: t['student.profile.relation.guardian'],
    other: t['student.profile.relation.other'],
  }
  const guardians = profile.guardians ?? []

  return (
    <div className="rounded-md bg-white p-5 shadow-sm md:p-6">
      <h3 className="mb-4 text-base font-semibold text-gray-800">{t['student.profile.guardiansSection']}</h3>
      {guardians.length === 0 ? (
        <p className="text-sm text-gray-500">{t['student.profile.noGuardiansYet']}</p>
      ) : (
        <div className="flex flex-col gap-3">
          {guardians.map((guardian) => (
            <div key={guardian.id} className="flex items-center justify-between gap-3 rounded-md border border-gray-100 px-4 py-3">
              <div>
                <p className="text-sm font-medium text-gray-800">
                  {guardian.name}
                  {guardian.bn_name && <span className="ml-1 text-gray-500">({guardian.bn_name})</span>}
                  {guardian.is_primary && (
                    <span className="ml-2 rounded-full bg-primary-50 px-2 py-0.5 text-xs font-medium text-primary-600">
                      {t['student.profile.relation.guardian']}
                    </span>
                  )}
                </p>
                <p className="text-xs text-gray-500">
                  {relationLabels[guardian.relation ?? 'other']} • {guardian.phone}
                  {guardian.email ? ` • ${guardian.email}` : ''}
                </p>
              </div>
            </div>
          ))}
        </div>
      )}
    </div>
  )
}

function ChangePasswordForm({ t }: { t: ReturnType<typeof useLocale>['t'] }) {
  const { token } = useAuth()
  const [currentPassword, setCurrentPassword] = useState('')
  const [password, setPassword] = useState('')
  const [passwordConfirmation, setPasswordConfirmation] = useState('')
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [formError, setFormError] = useState<string | null>(null)
  const [success, setSuccess] = useState(false)
  const [submitting, setSubmitting] = useState(false)

  async function handleSubmit() {
    if (!token) return

    setSubmitting(true)
    setErrors({})
    setFormError(null)
    setSuccess(false)

    try {
      await updateMyPassword(
        { current_password: currentPassword, password, password_confirmation: passwordConfirmation },
        token,
      )
      setCurrentPassword('')
      setPassword('')
      setPasswordConfirmation('')
      setSuccess(true)
    } catch (caught) {
      if (caught instanceof ApiError && caught.errors) {
        const mapped: Record<string, string> = {}
        for (const [key, messages] of Object.entries(caught.errors)) {
          mapped[key] = messages[0]
        }
        setErrors(mapped)
      } else {
        setFormError(caught instanceof Error ? caught.message : String(caught))
      }
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div className="rounded-md bg-white p-5 shadow-sm md:p-6">
      <h3 className="mb-4 text-base font-semibold text-gray-800">{t['student.profile.changePassword']}</h3>
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <label className="flex flex-col gap-1.5 text-sm">
          <span className="font-medium text-gray-700">{t['student.profile.currentPassword']}</span>
          <input
            className={inputClass}
            type="password"
            value={currentPassword}
            onChange={(event) => setCurrentPassword(event.target.value)}
          />
          {errors.current_password && <span className="text-xs text-danger-500">{errors.current_password}</span>}
        </label>
        <label className="flex flex-col gap-1.5 text-sm">
          <span className="font-medium text-gray-700">{t['student.profile.newPassword']}</span>
          <input className={inputClass} type="password" value={password} onChange={(event) => setPassword(event.target.value)} />
          {errors.password && <span className="text-xs text-danger-500">{errors.password}</span>}
        </label>
        <label className="flex flex-col gap-1.5 text-sm">
          <span className="font-medium text-gray-700">{t['student.profile.confirmPassword']}</span>
          <input
            className={inputClass}
            type="password"
            value={passwordConfirmation}
            onChange={(event) => setPasswordConfirmation(event.target.value)}
          />
        </label>
      </div>

      {formError && <p className="mt-4 rounded-md bg-danger-50 px-4 py-3 text-sm text-danger-600">{formError}</p>}
      {success && (
        <p className="mt-4 rounded-md bg-success-50 px-4 py-3 text-sm text-success-700">
          {t['student.profile.passwordUpdateSuccess']}
        </p>
      )}

      <div className="mt-5">
        <button type="button" className={buttonPrimary} onClick={handleSubmit} disabled={submitting}>
          {submitting ? t['student.profile.saving'] : t['student.profile.save']}
        </button>
      </div>
    </div>
  )
}

export default function MyProfilePage() {
  const { token, role } = useAuth()
  const { t, locale } = useLocale()
  const { studentProfileId } = useActiveStudentProfile()
  const isGuardian = role === 'parent_guardian'
  const [me, setMe] = useState<Me | null>(null)
  const [profile, setProfile] = useState<StudentProfile | null>(null)
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    if (!token) return
    let cancelled = false

    getMe(token).then((result) => {
      if (!cancelled) setMe(result.data)
    })

    return () => {
      cancelled = true
    }
  }, [token])

  useEffect(() => {
    if (!token || !studentProfileId) return
    let cancelled = false
    setLoading(true)

    getStudentProfile(studentProfileId, token)
      .then((result) => {
        if (!cancelled) setProfile(result.data)
      })
      .catch(() => {
        if (!cancelled) setProfile(null)
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })

    return () => {
      cancelled = true
    }
  }, [token, studentProfileId])

  return (
    <section className="space-y-5 px-4 py-6 lg:px-6">
      <div>
        <h2 className="text-xl font-semibold text-gray-800">{t['student.profile.title']}</h2>
        <p className="mt-1 text-sm text-gray-500">{t[isGuardian ? 'student.profile.subtitleGuardian' : 'student.profile.subtitle']}</p>
      </div>

      {me && (isGuardian ? <AccountInfoForm me={me} onUpdated={setMe} t={t} /> : <AccountInfoView me={me} t={t} />)}

      {loading && <p className="text-sm text-gray-500">{t['student.profile.loading']}</p>}

      {!loading && profile && (
        <>
          <StudentInfoView profile={profile} t={t} locale={locale} />
          {/* A guardian viewing their child's profile already knows who
              the child's guardians are — this section is only useful to
              the student themselves. */}
          {!isGuardian && <GuardiansView profile={profile} t={t} />}
        </>
      )}

      {!loading && !profile && <p className="rounded-md bg-white p-5 text-sm text-gray-500 shadow-sm md:p-6">{t['student.profile.noProfileYet']}</p>}

      {me && <ChangePasswordForm t={t} />}
    </section>
  )
}
