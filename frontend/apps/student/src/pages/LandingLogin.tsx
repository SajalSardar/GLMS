import { Link } from 'react-router-dom'
import { useLocale } from '../lib/locale'

// Tone-color utility classes for the audience cards' left-border tint —
// the only remaining consumer now that the icon badges/cards/levels/
// subjects above use real image icons instead of tone-colored chips.
// Written out as literal strings (not built from template pieces) so
// Tailwind's build-time class scanner can see every one of them.
const TONE_STYLES: Record<string, { subtle: string }> = {
  green: {
    subtle: 'bg-[color:color-mix(in_srgb,var(--color-tone-green)_12%,white)] border-[color:var(--color-tone-green)]',
  },
  blue: {
    subtle: 'bg-[color:color-mix(in_srgb,var(--color-tone-blue)_12%,white)] border-[color:var(--color-tone-blue)]',
  },
  rose: {
    subtle: 'bg-[color:color-mix(in_srgb,var(--color-tone-rose)_12%,white)] border-[color:var(--color-tone-rose)]',
  },
}

export default function LandingLogin() {
  const { t } = useLocale()

  const HERO_BADGES: Array<{ image: string; label: string }> = [
    { image: '/f-video.png', label: t['landing.hero.badgeVideo'] },
    { image: '/f-study.png', label: t['landing.hero.badgeMaterial'] },
    { image: '/f-exam.png', label: t['landing.hero.badgeExam'] },
  ]

  const FEATURES: Array<{ image: string; title: string; desc: string }> = [
    { image: '/card-1.png', title: t['landing.features.classRangeTitle'], desc: t['landing.features.classRangeDesc'] },
    { image: '/card-2.png', title: t['landing.features.videoTitle'], desc: t['landing.features.videoDesc'] },
    { image: '/card-3.png', title: t['landing.features.materialTitle'], desc: t['landing.features.materialDesc'] },
    { image: '/card-4.png', title: t['landing.features.examTitle'], desc: t['landing.features.examDesc'] },
    { image: '/card-6.png', title: t['landing.features.anywhereTitle'], desc: t['landing.features.anywhereDesc'] },
  ]

  // Gradient backgrounds copied from the reference design's four class-level
  // cards (one per level, not a reusable tone — these exact gradients appear
  // nowhere else on the page).
  const CLASS_LEVELS: Array<{ gradient: string; pillText: string; image: string; label: string; range: string }> = [
    {
      gradient: 'bg-gradient-to-b from-[#43B85C] to-[#7FD38A]',
      pillText: 'text-[#14833B]',
      image: '/kid-1.png',
      label: t['landing.classes.primary'],
      range: t['landing.classes.primaryRange'],
    },
    {
      gradient: 'bg-gradient-to-b from-[#2E8DE6] to-[#8CC8F5]',
      pillText: 'text-[#1C6FC0]',
      image: '/kid-2.png',
      label: t['landing.classes.secondary'],
      range: t['landing.classes.secondaryRange'],
    },
    {
      gradient: 'bg-gradient-to-b from-[#F7941D] to-[#FCC77A]',
      pillText: 'text-[#D86F00]',
      image: '/kid-3.png',
      label: t['landing.classes.ssc'],
      range: t['landing.classes.sscRange'],
    },
    {
      gradient: 'bg-gradient-to-b from-[#9B4FD8] to-[#CFA6F0]',
      pillText: 'text-[#7A3BB5]',
      image: '/kid-4.png',
      label: t['landing.classes.hsc'],
      range: t['landing.classes.hscRange'],
    },
  ]

  const SUBJECTS: Array<{ image: string; label: string }> = [
    { image: '/sub-1.png', label: t['landing.subjects.math'] },
    { image: '/sub-2.png', label: t['landing.subjects.bangla'] },
    { image: '/sub-3.png', label: t['landing.subjects.english'] },
    { image: '/sub-4.png', label: t['landing.subjects.science'] },
    { image: '/sub-5.png', label: t['landing.subjects.ict'] },
    { image: '/sub-6.png', label: t['landing.subjects.social'] },
    { image: '/sub-7.png', label: t['landing.subjects.religion'] },
    { image: '/sub-8.png', label: t['landing.subjects.agriculture'] },
    { image: '/sub-9.png', label: t['landing.subjects.health'] },
  ]

  return (
    <div className="overflow-x-hidden text-[color:var(--color-ink)]">
      <section className="relative overflow-hidden bg-[url('/hero-banner.png')] bg-cover bg-center py-6 lg:py-10" id="top">
        <div className="relative mx-auto flex max-w-[76rem] flex-col gap-10 px-5 pt-8 pb-12 lg:items-start lg:pt-16 lg:pb-20">
          <div className="lg:max-w-[40rem] lg:text-left">
            <h1 className="text-center text-[clamp(1.75rem,6vw,2.6rem)] font-bold leading-[1.22] font-display [text-shadow:0_1px_3px_rgba(255,255,255,0.9),0_0_14px_rgba(255,255,255,0.85)] lg:text-left">
              {t['landing.hero.heading1']}
              <br />
              <span className="text-[color:var(--color-accent-dark)]">{t['landing.hero.heading2']}</span>
            </h1>
            <p className="mx-auto mt-4 max-w-[34ch] text-center text-[1.02rem] leading-[1.7] text-[color:var(--color-ink)] [text-shadow:0_1px_3px_rgba(255,255,255,0.9),0_0_14px_rgba(255,255,255,0.85)] lg:ml-0 lg:text-left">
              {t['landing.hero.sub1']}
              <br />
              {t['landing.hero.sub2']}
            </p>

            <div className="mt-6 flex justify-center lg:justify-start">
              <Link
                className="inline-flex min-h-11 items-center justify-center rounded-full bg-primary-500 px-7 py-2.5 text-[0.95rem] font-semibold text-white shadow-[0_10px_24px_-10px_rgba(20,131,59,0.6)] transition hover:-translate-y-0.5 hover:bg-[#EB1F27]"
                to="/login"
              >
                {t['landing.cta.button']}
              </Link>
            </div>

            <ul className="mt-7 grid list-none grid-cols-3 gap-3 p-0">
              {HERO_BADGES.map((badge) => (
                <li
                  key={badge.label}
                  className="flex flex-col items-center gap-1.5 rounded-2xl border border-white/60 bg-white/55 px-2 py-3 text-center text-[0.78rem] font-medium text-[color:var(--color-ink)] shadow-[0_8px_20px_-14px_rgba(18,59,34,0.5)] backdrop-blur-sm"
                >
                  <img src={badge.image} alt="" className="h-10 w-10 object-contain" />
                  {badge.label}
                </li>
              ))}
            </ul>
          </div>
        </div>
      </section>

      <section className="mx-auto max-w-[76rem] px-5 py-12" id="features">
        <h2 className="mb-7 text-center text-[1.6rem] font-display">{t['landing.features.heading']}</h2>
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-[repeat(auto-fit,minmax(9.5rem,1fr))]">
          {FEATURES.map((feature) => (
            <div
              className="rounded-2xl border border-[color:var(--color-border)] bg-white px-[1.1rem] py-6 text-center shadow-[0_14px_30px_-24px_rgba(20,36,32,0.25)] transition hover:-translate-y-1 hover:shadow-[0_18px_34px_-20px_rgba(20,36,32,0.35)]"
              key={feature.title}
            >
              <img src={feature.image} alt="" className="mx-auto mb-[0.9rem] h-16 w-16 object-contain" />
              <p className="m-0 font-semibold">{feature.title}</p>
              <p className="mt-[0.35rem] text-[0.85rem] text-[color:var(--color-muted)]">{feature.desc}</p>
            </div>
          ))}
        </div>
      </section>

      <section className="bg-[#f1f1f1] px-5 py-12" id="classes">
        <div className="mx-auto flex max-w-[76rem] flex-col gap-8 lg:flex-row lg:items-center">
          <div className="lg:flex-[0_0_18rem]">
            <h2 className="text-left text-[1.6rem] font-display">{t['landing.classes.heading']}</h2>
            <p className="mt-3 max-w-[34ch] text-[color:var(--color-muted)]">{t['landing.classes.body']}</p>
            <Link
              className="mt-5 inline-flex min-h-11 items-center justify-center rounded-[0.6rem] bg-primary-500 px-[1.4rem] py-[0.65rem] text-[0.9rem] font-semibold text-white"
              to="/login"
            >
              {t['landing.cta.button']}
            </Link>
          </div>
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-[repeat(auto-fit,minmax(9.5rem,1fr))] lg:flex-1">
            {CLASS_LEVELS.map((level) => (
              <Link
                to="/login"
                className={`block rounded-2xl px-[1.1rem] py-5 text-center text-white transition hover:-translate-y-1 ${level.gradient}`}
                key={level.label}
              >
                <p className="text-[1.1rem] font-semibold font-display">{level.label}</p>
                <p className="text-[0.8rem] opacity-[0.85]">{level.range}</p>
                <img src={level.image} alt="" className="mx-auto mt-2 h-[4.6rem] rounded object-contain" />
                <span className={`mt-2 block rounded-full bg-white py-1.5 text-[0.78rem] font-semibold ${level.pillText}`}>
                  {t['landing.classes.cta']}
                </span>
              </Link>
            ))}
          </div>
        </div>
      </section>

      <section className="mx-auto max-w-[76rem] px-5 py-12" id="subjects">
        <h2 className="mb-7 text-center text-[1.6rem] font-display">{t['landing.subjects.heading']}</h2>
        <ul className="grid list-none grid-cols-1 gap-4 p-0 sm:grid-cols-[repeat(auto-fit,minmax(9.5rem,1fr))]">
          {SUBJECTS.map((subject) => (
            <li
              key={subject.label}
              className="rounded-2xl border border-[color:var(--color-border)] bg-white px-[1.1rem] py-6 text-center text-[0.78rem] font-medium text-[color:var(--color-ink)] shadow-[0_14px_30px_-24px_rgba(20,36,32,0.25)] transition hover:-translate-y-1 hover:shadow-[0_18px_34px_-20px_rgba(20,36,32,0.35)]"
            >
              <img src={subject.image} alt="" className="mx-auto mb-[0.9rem] h-12 w-12 object-contain" />
              <p className="m-0">{subject.label}</p>
            </li>
          ))}
        </ul>
      </section>

      <section className="mx-auto grid max-w-[76rem] grid-cols-1 gap-5 px-5 pt-4 pb-12 lg:grid-cols-3">
        <div className="flex flex-col overflow-hidden rounded-[1.1rem] bg-primary-50 sm:flex-row">
          <img src="/banner.png" alt="" className="w-full object-cover sm:w-[42%]" />
          <div className="self-center px-4 py-6">
            <h2 className="text-[1.3rem] leading-snug font-display">{t['landing.cta.heading']}</h2>
            <p className="mt-2 text-[0.9rem] font-medium text-[color:var(--color-muted)]">{t['landing.cta.body']}</p>
            <Link
              className="mt-3 inline-flex min-h-11 items-center justify-center rounded-full bg-white px-4 py-1.5 text-[0.85rem] font-semibold text-primary-700 shadow-sm hover:shadow"
              to="/login"
            >
              {t['landing.cta.button']}
            </Link>
          </div>
        </div>

        <div className="rounded-[1.1rem] border border-[color:var(--color-border)] bg-white px-6 py-8">
          <h2 className="mb-7 text-center text-[1.4rem] font-display">{t['landing.stats.heading']}</h2>
          <div className="grid grid-cols-1 gap-3 text-center sm:grid-cols-3">
            <div className="flex flex-col items-center gap-1">
              <img src="/stat-1.png" alt="" className="h-8 w-8" />
              <strong className="mt-2 text-[1.6rem] text-primary-700 font-display">{t['landing.stats.studentsValue']}</strong>
              <span className="text-[0.75rem] text-[color:var(--color-muted)]">{t['landing.stats.studentsLabel']}</span>
            </div>
            <div className="flex flex-col items-center gap-1">
              <img src="/stat-2.png" alt="" className="h-8 w-8" />
              <strong className="mt-2 text-[1.6rem] text-primary-700 font-display">{t['landing.stats.publicationsValue']}</strong>
              <span className="text-[0.75rem] text-[color:var(--color-muted)]">{t['landing.stats.publicationsLabel']}</span>
            </div>
            <div className="flex flex-col items-center gap-1">
              <img src="/stat-3.png" alt="" className="h-8 w-8" />
              <strong className="mt-2 text-[1.6rem] text-primary-700 font-display">{t['landing.stats.questionsValue']}</strong>
              <span className="text-[0.75rem] text-[color:var(--color-muted)]">{t['landing.stats.questionsLabel']}</span>
            </div>
          </div>
        </div>

        <blockquote className="m-0 rounded-[1.1rem] bg-primary-50 px-6 py-8">
          <p className="m-0 text-base leading-[1.7] text-[color:var(--color-ink)]">&ldquo;{t['landing.quote.text']}&rdquo;</p>
          <div className="mt-4 flex items-center justify-between">
            <cite className="block text-[0.85rem] font-semibold text-primary-700 not-italic">— {t['landing.quote.author']}</cite>
            <img src="/avatar.png" alt="" className="h-12 w-12 rounded-full object-cover ring-4 ring-white" />
          </div>
        </blockquote>
      </section>

      <section className="mx-auto grid max-w-[76rem] grid-cols-1 gap-5 px-5 pt-4 pb-12 lg:grid-cols-[1fr_1.4fr_1fr] lg:items-start">
        <div className="rounded-[1.1rem] border border-[color:var(--color-border)] bg-white px-6 py-8" id="help">
          <h2 className="mb-7 text-left text-[1.4rem] font-display">{t['landing.onboarding.heading']}</h2>
          <ol className="m-0 flex list-none flex-col gap-3 pl-[1.2rem] text-[0.9rem] text-[color:var(--color-muted)]">
            <li>{t['landing.onboarding.step1']}</li>
            <li>{t['landing.onboarding.step2']}</li>
            <li>{t['landing.onboarding.step3']}</li>
          </ol>
        </div>

        <div className="rounded-[1.1rem] bg-primary-50 px-6 py-8">
          <h2 className="mb-7 text-center text-[1.4rem] font-display">{t['landing.audience.heading']}</h2>
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-[repeat(auto-fit,minmax(9rem,1fr))]">
            <div className={`rounded-xl border-l-[3px] px-4 py-[1.1rem] ${TONE_STYLES.green.subtle}`}>
              <img src="/aud-1.png" alt="" className="mx-auto h-8 w-8" />
              <p className="mt-2 mb-[0.6rem] text-center font-semibold">{t['landing.audience.studentTitle']}</p>
              <ul className="m-0 flex list-none flex-col gap-[0.3rem] pl-[1.1rem] text-[0.82rem] text-[color:var(--color-muted)]">
                <li>{t['landing.audience.studentItem1']}</li>
                <li>{t['landing.audience.studentItem2']}</li>
                <li>{t['landing.audience.studentItem3']}</li>
              </ul>
            </div>
            <div className={`rounded-xl border-l-[3px] px-4 py-[1.1rem] ${TONE_STYLES.blue.subtle}`}>
              <img src="/aud-2.png" alt="" className="mx-auto h-8 w-8" />
              <p className="mt-2 mb-[0.6rem] text-center font-semibold">{t['landing.audience.teacherTitle']}</p>
              <ul className="m-0 flex list-none flex-col gap-[0.3rem] pl-[1.1rem] text-[0.82rem] text-[color:var(--color-muted)]">
                <li>{t['landing.audience.teacherItem1']}</li>
                <li>{t['landing.audience.teacherItem2']}</li>
                <li>{t['landing.audience.teacherItem3']}</li>
              </ul>
            </div>
            <div className={`rounded-xl border-l-[3px] px-4 py-[1.1rem] ${TONE_STYLES.rose.subtle}`}>
              <img src="/aud-3.png" alt="" className="mx-auto h-8 w-8" />
              <p className="mt-2 mb-[0.6rem] text-center font-semibold">{t['landing.audience.guardianTitle']}</p>
              <ul className="m-0 flex list-none flex-col gap-[0.3rem] pl-[1.1rem] text-[0.82rem] text-[color:var(--color-muted)]">
                <li>{t['landing.audience.guardianItem1']}</li>
                <li>{t['landing.audience.guardianItem2']}</li>
                <li>{t['landing.audience.guardianItem3']}</li>
              </ul>
            </div>
          </div>
        </div>

        <div className="rounded-[1.1rem] bg-primary-50 px-6 py-8 text-center">
          {/* Both images have a near-white background baked in, not a
              transparent one — multiply-blending them onto this card's
              light tint hides that background instead of showing it as a
              mismatched box. */}
          <img src="/tree.png" alt="" className="mx-auto h-14 object-contain mix-blend-multiply" />
          <h2 className="mt-2 text-[1.15rem] font-display">{t['landing.closing.heading']}</h2>
          <p className="mt-2 text-[0.85rem] text-[color:var(--color-muted)]">{t['landing.closing.body']}</p>
          <img src="/book.png" alt="" className="mx-auto mt-1 h-8 object-contain mix-blend-multiply" />
        </div>
      </section>
    </div>
  )
}
