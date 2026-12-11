import { useEffect, useMemo, useState } from 'react'
import { Link } from 'react-router-dom'
import DOMPurify from 'dompurify'
import katex from 'katex'
import 'katex/dist/katex.min.css'
import { ApiError, deleteQuestionPaper, listQuestionPapers, type QuestionPaper } from '@nep/api-client'
import { useAuth } from '@nep/auth'
import { pickLocalized } from '@nep/i18n'
import { useToast, ToastViewport } from '../components/Toast'
import { useLocale } from '../lib/locale'
import Pagination from '../components/Pagination'

const PAGE_SIZE = 10

/**
 * First row carrying each distinct, non-null id — same technique
 * StudentsPage/ClassMaterialsPage use to turn a flat list into cascading
 * filter options without a dedicated endpoint per level.
 */
function uniqueByKey<T, K>(items: T[], keyFn: (item: T) => K | null): T[] {
  const seen = new Set<K>()
  const result: T[] = []

  for (const item of items) {
    const key = keyFn(item)
    if (key === null || seen.has(key)) continue
    seen.add(key)
    result.push(item)
  }

  return result
}

// Question text is authored as rich HTML in the management portal's
// editor — Tailwind's preflight strips default list styling, so bullet/
// numbered lists need their own markers restored for display here too.
const richQuestionTextStyle = `
  .rich-question-text p { margin: 0 0 0.35em; }
  .rich-question-text p:last-child { margin-bottom: 0; }
  .rich-question-text ul { list-style: disc; padding-left: 1.25rem; }
  .rich-question-text ol { list-style: decimal; padding-left: 1.25rem; }
  .rich-question-text img { max-width: 100%; height: auto; }
  .rich-question-text table { border-collapse: collapse; margin: 0 0 0.35em; }
  .rich-question-text table td, .rich-question-text table th { border: 1px solid #9ca3af; padding: 0.2rem 0.4rem; }
  .rich-question-text table th { background-color: #f3f4f6; }
`

// The question bank's editor renders an equation live via a ProseMirror
// decoration (see the management app's RichTextEditor.tsx own comment) —
// the actual stored text is just literal "$x^2$", with nothing special
// for a non-editor context to key off. This page has no editor, so it
// reproduces the same regex the editor's Mathematics extension uses and
// swaps each match for KaTeX's own rendered HTML before sanitizing —
// sanitizing afterward (rather than trusting katex's output outright)
// still strips anything unsafe a crafted LaTeX string might otherwise
// smuggle through.
function renderMathInHtml(html: string): string {
  return html.replace(/\$([^$]*)\$/g, (match, latexSource: string) => {
    try {
      return katex.renderToString(latexSource, { throwOnError: false })
    } catch {
      return match
    }
  })
}

// Real Bangladeshi school papers are written in the medium of the
// subject itself — an English paper reads in English (option lettering
// included), everything else (Bangla, Mathematics, Science, ...) reads
// in Bangla — rather than following whatever language this portal's own
// chrome happens to be in. "English" is matched by Subject.name (the
// national catalog's canonical English name), not by the teacher's
// current locale.
function isEnglishSubjectPaper(paper: QuestionPaper): boolean {
  return paper.subject?.name === 'English'
}

const BANGLA_DIGITS = '০১২৩৪৫৬৭৮৯'

// Auto-numbered questions (no custom serial_label) follow the same
// medium convention as optionLetter() below — Bangla digits unless the
// paper's subject is English.
function toBanglaDigits(value: string): string {
  return value.replace(/[0-9]/g, (digit) => BANGLA_DIGITS[Number(digit)]!)
}

// ক/খ/গ/ঘ are four consecutive Unicode code points (U+0995..U+0998) —
// exactly matching the 4-option MCQ shape, same convention as the
// sample exam papers this feature's design was based on; A/B/C/D for
// an English-subject paper instead (see isEnglishSubjectPaper() above).
function optionLetter(index: number, english: boolean): string {
  return english ? String.fromCharCode(0x41 + index) : String.fromCharCode(0x0995 + index)
}

// Deliberately duplicated in the management app's QuestionPapersPage —
// see this plan's Global Constraints on per-app duplication of shared
// rendering, not a cross-app packages/ui component.
function PrintableQuestionPaper({ paper }: { paper: QuestionPaper }) {
  const items = paper.items ?? []
  let questionNumber = 0
  const english = isEnglishSubjectPaper(paper)
  const className = english ? paper.school_class?.name : (paper.school_class?.bn_name ?? paper.school_class?.name)
  const subjectName = english ? paper.subject?.name : (paper.subject?.bn_name ?? paper.subject?.name)
  const schoolName = english ? paper.school?.name : (paper.school?.bn_name ?? paper.school?.name)

  return (
    <div className="mx-auto max-w-3xl bg-white p-8 text-gray-900 print:p-0">
      <style>{richQuestionTextStyle}</style>
      <div className="text-center">
        {schoolName && <p className="text-xl font-bold">{schoolName}</p>}
        {paper.school?.address && <p className="text-sm text-gray-600">{paper.school.address}</p>}
        <h1 className="mt-2 text-lg font-bold">{paper.title}</h1>
        <p className="mt-1 text-sm">
          {className ?? ''} — {subjectName ?? ''}
        </p>
        <div className="mt-2 flex justify-center gap-6 text-sm">
          {paper.time_duration_minutes !== null && (
            <span>
              {english ? 'Time' : 'সময়'}: {paper.time_duration_minutes} {english ? 'min' : 'মিনিট'}
            </span>
          )}
          {paper.full_marks !== null && (
            <span>
              {english ? 'Full Marks' : 'পূর্ণমান'}: {paper.full_marks}
            </span>
          )}
        </div>
        {paper.instructions && <p className="mt-2 text-sm italic">{paper.instructions}</p>}
      </div>

      <div className="mt-6 flex flex-col gap-3">
        {items.map((item) => {
          // Every item's own indent_level pushes it right, like a nested
          // <li> — a sub-question under a main one, say.
          const indentStyle = { marginLeft: `${item.indent_level * 1.5}rem` }

          // Section headings are always centered — a real exam paper's
          // headings (গদ্য, ব্যাকরণ, ...) read that way regardless of
          // subject/medium, unlike the Time/Marks labels and option
          // lettering above, which do switch with it.
          if (item.item_type === 'heading') {
            return (
              <h2 key={item.id} style={indentStyle} className="mt-4 text-center text-base font-semibold underline">
                {item.text_content}
              </h2>
            )
          }

          // A plain inserted note/instruction — reads like ordinary
          // paper text, never numbered alongside the real questions.
          if (item.item_type === 'text') {
            return (
              <p key={item.id} style={indentStyle} className="text-sm">
                {item.text_content}
              </p>
            )
          }

          questionNumber += 1
          const displayNumber = item.serial_label ?? (english ? String(questionNumber) : toBanglaDigits(String(questionNumber)))

          return (
            <div key={item.id} style={indentStyle} className="flex items-start justify-between gap-4">
              <div className="flex min-w-0 flex-1 items-start gap-1.5">
                <span className="shrink-0 font-medium">{displayNumber}.</span>
                <div className="min-w-0 flex-1 break-words">
                  <div
                    className="rich-question-text"
                    dangerouslySetInnerHTML={{ __html: DOMPurify.sanitize(renderMathInHtml(item.question_text ?? '')) }}
                  />
                  {item.question_type === 'mcq' && item.options && (
                    <ol className="mt-1 ml-5 grid grid-cols-1 gap-x-4 sm:grid-cols-2 list-none">
                      {item.options.map((option, index) => (
                        <li key={index}>
                          {optionLetter(index, english)}) {option}
                        </li>
                      ))}
                    </ol>
                  )}
                </div>
              </div>
              <span className="shrink-0 text-sm">{item.marks}</span>
            </div>
          )
        })}
      </div>
    </div>
  )
}

export default function MyQuestionPapersPage() {
  const { t, locale } = useLocale()
  const { token } = useAuth()
  const { toast, showToast } = useToast()
  const [papers, setPapers] = useState<QuestionPaper[]>([])
  const [loading, setLoading] = useState(true)
  const [printingPaper, setPrintingPaper] = useState<QuestionPaper | null>(null)
  const [deletingId, setDeletingId] = useState<number | null>(null)

  const [search, setSearch] = useState('')
  const [classFilter, setClassFilter] = useState<number | null>(null)
  const [subjectFilter, setSubjectFilter] = useState<number | null>(null)
  const [page, setPage] = useState(1)

  function loadPapers() {
    if (!token) return

    setLoading(true)
    listQuestionPapers(token)
      .then((result) => setPapers(result.data))
      .catch(() => setPapers([]))
      .finally(() => setLoading(false))
  }

  useEffect(() => {
    loadPapers()
  }, [token])

  function handlePrint(paper: QuestionPaper) {
    setPrintingPaper(paper)
    requestAnimationFrame(() => window.print())
  }

  async function handleDelete(paper: QuestionPaper) {
    if (!token || !window.confirm(t['teacher.myQuestionPapers.deleteConfirm'])) return

    setDeletingId(paper.id)

    try {
      await deleteQuestionPaper(paper.id, token)
      showToast({ type: 'success', message: t['teacher.myQuestionPapers.deleteSuccess'] })
      loadPapers()
    } catch (caught) {
      showToast({ type: 'error', message: caught instanceof ApiError ? caught.message : t['teacher.myQuestionPapers.deleteError'] })
    } finally {
      setDeletingId(null)
    }
  }

  const classOptions = useMemo(
    () =>
      uniqueByKey(papers, (paper) => paper.school_class_id).map((paper) => ({
        id: paper.school_class_id,
        name: paper.school_class ? pickLocalized(locale, paper.school_class.name, paper.school_class.bn_name) : '—',
      })),
    [papers, locale],
  )

  const subjectOptions = useMemo(
    () =>
      uniqueByKey(papers, (paper) => paper.subject_id).map((paper) => ({
        id: paper.subject_id,
        name: paper.subject?.name ?? '—',
      })),
    [papers],
  )

  const filteredPapers = useMemo(() => {
    const query = search.trim().toLowerCase()

    return papers.filter((paper) => {
      if (classFilter !== null && paper.school_class_id !== classFilter) return false
      if (subjectFilter !== null && paper.subject_id !== subjectFilter) return false
      if (query && !paper.title.toLowerCase().includes(query)) return false
      return true
    })
  }, [papers, search, classFilter, subjectFilter])

  const totalPages = Math.max(1, Math.ceil(filteredPapers.length / PAGE_SIZE))
  const currentPage = Math.min(page, totalPages)
  const visiblePapers = filteredPapers.slice((currentPage - 1) * PAGE_SIZE, currentPage * PAGE_SIZE)

  return (
    <div className="px-4 py-6 print:px-0 print:py-0 lg:px-6">
      <style>{`
        @media print {
          @page { size: A4; margin: 12mm; }
          body { background: white !important; }
        }
      `}</style>

      <div className="flex flex-wrap items-center justify-between gap-3 print:hidden">
        <h1 className="text-xl font-semibold text-gray-900">{t['teacher.myQuestionPapers.title']}</h1>
        <Link
          to="/question-builder"
          className="inline-flex h-11 items-center gap-1.5 rounded-md bg-primary-500 px-4 text-sm font-semibold text-white hover:bg-primary-400"
        >
          <span className="material-symbols-outlined !text-[18px] leading-none">add</span>
          {t['teacher.myQuestionPapers.createNew']}
        </Link>
      </div>

      {!loading && papers.length > 0 && !printingPaper && (
        <div className="mt-4 flex flex-wrap items-center gap-3 rounded-md bg-white p-4 shadow-sm print:hidden">
          <input
            type="search"
            placeholder={t['teacher.myQuestionPapers.searchPlaceholder']}
            className="h-11 min-w-[220px] flex-1 rounded-md border border-gray-200 bg-white px-3 text-sm text-gray-800 outline-none transition-colors focus:border-primary-500"
            value={search}
            onChange={(event) => {
              setSearch(event.target.value)
              setPage(1)
            }}
          />

          <select
            className="h-11 min-w-[9rem] rounded-md border border-gray-200 bg-white px-3 text-sm text-gray-800 outline-none transition-colors focus:border-primary-500"
            value={classFilter ?? ''}
            onChange={(event) => {
              setClassFilter(event.target.value ? Number(event.target.value) : null)
              setPage(1)
            }}
          >
            <option value="">{t['teacher.myQuestionPapers.allClasses']}</option>
            {classOptions.map((option) => (
              <option key={option.id} value={option.id}>
                {option.name}
              </option>
            ))}
          </select>

          <select
            className="h-11 min-w-[9rem] rounded-md border border-gray-200 bg-white px-3 text-sm text-gray-800 outline-none transition-colors focus:border-primary-500"
            value={subjectFilter ?? ''}
            onChange={(event) => {
              setSubjectFilter(event.target.value ? Number(event.target.value) : null)
              setPage(1)
            }}
          >
            <option value="">{t['teacher.myQuestionPapers.allSubjects']}</option>
            {subjectOptions.map((option) => (
              <option key={option.id} value={option.id}>
                {option.name}
              </option>
            ))}
          </select>
        </div>
      )}

      {loading && <p className="mt-4 text-sm text-gray-500 print:hidden">{t['teacher.myQuestionPapers.loading']}</p>}

      {!loading && papers.length === 0 && (
        <p className="mt-4 rounded-md bg-white p-5 text-sm text-gray-500 shadow-sm print:hidden">
          {t['teacher.myQuestionPapers.empty']}
        </p>
      )}

      {!loading && papers.length > 0 && filteredPapers.length === 0 && !printingPaper && (
        <p className="mt-4 rounded-md bg-white p-5 text-sm text-gray-500 shadow-sm print:hidden">
          {t['teacher.myQuestionPapers.noMatches']}
        </p>
      )}

      {!loading && filteredPapers.length > 0 && !printingPaper && (
        <div className="mt-4 overflow-x-auto rounded-md bg-white shadow-sm print:hidden">
          <table className="w-full min-w-[48rem] text-sm">
            <thead className="bg-primary-50 text-xs font-medium tracking-wide text-gray-500 uppercase">
              <tr>
                <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.myQuestionPapers.colTitle']}</th>
                <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.myQuestionPapers.colClass']}</th>
                <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.myQuestionPapers.colSubject']}</th>
                <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.myQuestionPapers.colCreated']}</th>
                <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.myQuestionPapers.colActions']}</th>
              </tr>
            </thead>
            <tbody>
              {visiblePapers.map((paper) => (
                <tr key={paper.id} className="border-t border-gray-100">
                  <td className="px-5 py-3.5 whitespace-nowrap text-gray-700">{paper.title}</td>
                  <td className="px-5 py-3.5 whitespace-nowrap text-gray-700">
                    {paper.school_class ? pickLocalized(locale, paper.school_class.name, paper.school_class.bn_name) : '—'}
                  </td>
                  <td className="px-5 py-3.5 whitespace-nowrap text-gray-700">{paper.subject?.name ?? '—'}</td>
                  <td className="px-5 py-3.5 whitespace-nowrap text-gray-500">{paper.created_at.slice(0, 10)}</td>
                  <td className="px-5 py-3.5 whitespace-nowrap">
                    <div className="flex items-center gap-1">
                      <button
                        type="button"
                        onClick={() => handlePrint(paper)}
                        aria-label={t['teacher.myQuestionPapers.print']}
                        title={t['teacher.myQuestionPapers.print']}
                        className="inline-flex h-11 w-11 cursor-pointer items-center justify-center text-gray-500 transition-colors hover:text-primary-500"
                      >
                        <span className="material-symbols-outlined !text-[18px]">print</span>
                      </button>
                      {paper.can_edit && (
                        <Link
                          to={`/question-builder/${paper.id}`}
                          aria-label={t['teacher.myQuestionPapers.edit']}
                          title={t['teacher.myQuestionPapers.edit']}
                          className="inline-flex h-11 w-11 items-center justify-center text-gray-500 transition-colors hover:text-primary-500"
                        >
                          <span className="material-symbols-outlined !text-[18px]">edit</span>
                        </Link>
                      )}
                      {paper.can_delete && (
                        <button
                          type="button"
                          disabled={deletingId === paper.id}
                          onClick={() => handleDelete(paper)}
                          aria-label={t['teacher.myQuestionPapers.delete']}
                          title={t['teacher.myQuestionPapers.delete']}
                          className="inline-flex h-11 w-11 cursor-pointer items-center justify-center text-danger-500 transition-colors hover:text-danger-600 disabled:cursor-not-allowed disabled:opacity-40"
                        >
                          <span className="material-symbols-outlined !text-[18px]">
                            {deletingId === paper.id ? 'hourglass_top' : 'delete'}
                          </span>
                        </button>
                      )}
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          <div className="px-5 py-4">
            <Pagination
              currentPage={currentPage}
              totalPages={totalPages}
              onPageChange={setPage}
              visibleCount={visiblePapers.length}
              total={filteredPapers.length}
              showingLabel={t['management.table.showing']}
              ofLabel={t['management.table.of']}
              resultsLabel={t['management.table.results']}
              previousLabel={t['teacher.students.previousPage']}
              nextLabel={t['teacher.students.nextPage']}
            />
          </div>
        </div>
      )}

      {printingPaper && (
        <>
          <button
            type="button"
            onClick={() => setPrintingPaper(null)}
            aria-label={t['management.table.close']}
            className="mt-4 flex h-11 cursor-pointer items-center rounded-md border border-gray-200 px-4 text-sm text-gray-600 hover:border-primary-500 print:hidden"
          >
            ×
          </button>
          <PrintableQuestionPaper paper={printingPaper} />
        </>
      )}

      <ToastViewport toast={toast} />
    </div>
  )
}
