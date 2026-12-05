import { useEffect, useMemo, useRef, useState, type DragEvent, type FormEvent, type ReactNode } from 'react'
import {
  ApiError,
  createChapterMaterial,
  deleteChapterMaterial,
  getChapterMaterialDownloadLink,
  listAcademicYears,
  listBooks,
  listChapters,
  listMyChapterMaterialAssignments,
  listMyUploadedChapterMaterials,
  updateChapterMaterial,
  type Book,
  type Chapter,
  type ChapterMaterial,
  type ChapterMaterialAssignment,
  type ChapterMaterialLinks,
} from '@nep/api-client'
import { useAuth } from '@nep/auth'
import { pickLocalized } from '@nep/i18n'
import { useLocale } from '../lib/locale'
import { useToast, ToastViewport } from '../components/Toast'

const ACCEPTED_FILE_TYPES = 'application/pdf,image/jpeg,image/png'

/**
 * First row carrying each distinct, non-null key — same technique
 * MarksEntryPage uses to turn a flat assignment list into cascading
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

type MaterialType = 'primary' | 'supplementary'

function fileTypeIcon(filename: string | null | undefined): string {
  const extension = filename?.split('.').pop()?.toLowerCase()
  return extension === 'jpg' || extension === 'jpeg' || extension === 'png' ? 'image' : 'picture_as_pdf'
}

// Mirrors GeoField in the management portal's GeoCrudTable — same label +
// required-asterisk + error-message shape, kept local here since that
// component lives only in the management app, not a shared package.
function Field({
  label,
  required,
  error,
  children,
}: {
  label: string
  required?: boolean
  error?: string
  children: ReactNode
}) {
  return (
    <label className="flex flex-col gap-1.5 text-sm">
      <span className="font-medium text-gray-700">
        {label}
        {required && <span className="text-danger-500"> *</span>}
      </span>
      {children}
      {error && (
        <span className="text-xs text-danger-500" role="alert">
          {error}
        </span>
      )}
    </label>
  )
}

function FileDropZone({
  file,
  placeholderName,
  onFileChange,
  label,
}: {
  file: File | null
  placeholderName?: string | null
  onFileChange: (file: File | null) => void
  label: string
}) {
  const { t } = useLocale()
  const inputRef = useRef<HTMLInputElement>(null)
  const [dragOver, setDragOver] = useState(false)

  const displayName = file?.name ?? placeholderName ?? null

  function handleDrop(event: DragEvent<HTMLDivElement>) {
    event.preventDefault()
    setDragOver(false)
    const dropped = event.dataTransfer.files?.[0]
    if (dropped) onFileChange(dropped)
  }

  return (
    <div
      role="button"
      tabIndex={0}
      onClick={() => inputRef.current?.click()}
      onKeyDown={(event) => {
        if (event.key === 'Enter' || event.key === ' ') inputRef.current?.click()
      }}
      onDragOver={(event) => {
        event.preventDefault()
        setDragOver(true)
      }}
      onDragLeave={() => setDragOver(false)}
      onDrop={handleDrop}
      className={`flex cursor-pointer flex-col items-center justify-center gap-1.5 rounded-md border-2 border-dashed px-4 py-6 text-center transition-colors ${
        dragOver ? 'border-primary-500 bg-primary-50' : 'border-gray-200 hover:border-primary-500'
      }`}
    >
      <span className="material-symbols-outlined !text-3xl text-primary-500">{fileTypeIcon(displayName) === 'image' ? 'image' : 'upload_file'}</span>
      <p className="max-w-full truncate text-sm font-medium text-gray-700">{displayName ?? label}</p>
      {!displayName && <p className="text-xs text-gray-400">{t['teacher.classMaterials.fileHint']}</p>}
      {file && <p className="text-xs text-primary-500">{t['teacher.classMaterials.fileChangeHint']}</p>}
      <input
        ref={inputRef}
        type="file"
        accept={ACCEPTED_FILE_TYPES}
        className="hidden"
        onChange={(event) => onFileChange(event.target.files?.[0] ?? null)}
      />
    </div>
  )
}

function StatusBadge({ status, onClick, busy }: { status: string; onClick: () => void; busy: boolean }) {
  const { t } = useLocale()
  const isActive = status === 'active'

  return (
    <button
      type="button"
      disabled={busy}
      onClick={onClick}
      title={t['teacher.classMaterials.statusToggleHint']}
      className={`inline-flex min-h-11 items-center gap-1 rounded-full px-2.5 text-xs font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-60 ${
        isActive ? 'bg-success-50 text-success-600 hover:bg-success-100' : 'bg-gray-100 text-gray-500 hover:bg-gray-200'
      }`}
    >
      <span className="material-symbols-outlined !text-[14px] leading-none">{isActive ? 'check_circle' : 'archive'}</span>
      {isActive ? t['teacher.classMaterials.statusActive'] : t['teacher.classMaterials.statusArchived']}
    </button>
  )
}

function DetailRow({ label, value }: { label: string; value: ReactNode }) {
  return (
    <div className="flex items-start justify-between gap-4 border-b border-gray-100 py-2 last:border-0">
      <span className="text-sm text-gray-500">{label}</span>
      <span className="text-right text-sm font-medium text-gray-800">{value}</span>
    </div>
  )
}

const selectClass =
  'h-11 w-full rounded-md border border-gray-200 bg-white px-3 text-sm text-gray-800 outline-none transition-colors focus:border-primary-500 disabled:cursor-not-allowed disabled:bg-gray-50 disabled:opacity-60'
const buttonPrimary =
  'inline-flex h-11 cursor-pointer items-center gap-1.5 rounded-md bg-primary-500 px-4 text-sm font-medium text-white transition-colors hover:bg-primary-400 disabled:cursor-not-allowed disabled:opacity-60'
const buttonNeutral =
  'inline-flex h-11 cursor-pointer items-center rounded-md border border-gray-200 px-4 text-sm font-medium text-gray-600 transition-colors hover:border-primary-500'

export default function ClassMaterialsPage() {
  const { t, locale } = useLocale()
  const { token } = useAuth()
  const { toast, showToast } = useToast()

  const [assignments, setAssignments] = useState<ChapterMaterialAssignment[]>([])
  const [myUploads, setMyUploads] = useState<ChapterMaterial[]>([])
  const [currentAcademicYearId, setCurrentAcademicYearId] = useState<number | null>(null)
  const [loadingFilters, setLoadingFilters] = useState(true)
  const [search, setSearch] = useState('')
  const [classFilter, setClassFilter] = useState<number | null>(null)
  const [subjectFilter, setSubjectFilter] = useState<number | null>(null)
  const [chapterFilter, setChapterFilter] = useState<number | null>(null)

  const [sectionId, setSectionId] = useState<number | null>(null)
  const [subjectId, setSubjectId] = useState<number | null>(null)
  const [books, setBooks] = useState<Book[]>([])
  const [bookId, setBookId] = useState<number | null>(null)
  const [chapters, setChapters] = useState<Chapter[]>([])
  const [chapterId, setChapterId] = useState<number | null>(null)

  const [type, setType] = useState<MaterialType>('primary')
  const [title, setTitle] = useState('')
  const [orderIndex, setOrderIndex] = useState('')
  const [status, setStatus] = useState('active')
  const [editStatus, setEditStatus] = useState('active')
  const [file, setFile] = useState<File | null>(null)
  const [saving, setSaving] = useState(false)

  const [formOpen, setFormOpen] = useState(false)
  const [editingMaterial, setEditingMaterial] = useState<ChapterMaterial | null>(null)
  const [deletingId, setDeletingId] = useState<number | null>(null)
  const [viewingId, setViewingId] = useState<number | null>(null)
  const [statusTogglingId, setStatusTogglingId] = useState<number | null>(null)
  const [viewingMaterial, setViewingMaterial] = useState<ChapterMaterial | null>(null)
  const [viewingLinks, setViewingLinks] = useState<ChapterMaterialLinks | null>(null)
  const [viewingLinkError, setViewingLinkError] = useState<string | null>(null)

  function refreshMyUploads() {
    if (!token) return
    listMyUploadedChapterMaterials(token)
      .then((result) => setMyUploads(result.data))
      .catch(() => setMyUploads([]))
  }

  useEffect(() => {
    if (!token) return

    Promise.all([
      listMyChapterMaterialAssignments(token),
      listMyUploadedChapterMaterials(token),
      listAcademicYears({ currentOnly: true }),
    ])
      .then(([assignmentResult, uploadsResult, yearResult]) => {
        setAssignments(assignmentResult.data)
        setMyUploads(uploadsResult.data)
        setCurrentAcademicYearId(yearResult.data[0]?.id ?? null)
      })
      .catch(() => {
        setAssignments([])
        setMyUploads([])
      })
      .finally(() => setLoadingFilters(false))
  }, [token])

  const sections = useMemo(() => uniqueByKey(assignments, (row) => row.section_id), [assignments])
  const subjectsForSection = useMemo(
    () => assignments.filter((row) => row.section_id === sectionId),
    [assignments, sectionId],
  )
  const selectedAssignment = useMemo(
    () => assignments.find((row) => row.section_id === sectionId && row.subject_id === subjectId) ?? null,
    [assignments, sectionId, subjectId],
  )

  // Only the current academic year's books, plus "evergreen" books that
  // have no academic_year_id at all — a distant year's book never shows
  // up here even though it technically matches the subject/class/version.
  useEffect(() => {
    if (!selectedAssignment || selectedAssignment.class_id === null || selectedAssignment.version_id === null) {
      setBooks([])
      setBookId(null)
      return
    }

    let active = true
    listBooks({ classId: selectedAssignment.class_id, versionId: selectedAssignment.version_id, subjectId: selectedAssignment.subject_id })
      .then((result) => {
        if (!active) return
        setBooks(result.data.filter((book) => book.academic_year_id === null || book.academic_year_id === currentAcademicYearId))
      })
      .catch(() => {
        if (active) setBooks([])
      })

    return () => {
      active = false
    }
  }, [selectedAssignment, currentAcademicYearId])

  useEffect(() => {
    if (bookId === null) {
      setChapters([])
      setChapterId(null)
      return
    }

    let active = true
    listChapters({ bookId })
      .then((result) => {
        if (active) setChapters(result.data)
      })
      .catch(() => {
        if (active) setChapters([])
      })

    return () => {
      active = false
    }
  }, [bookId])

  function materialSearchText(material: ChapterMaterial): string {
    const row = assignments.find((assignment) => assignment.section_id === material.section_id)
    return [
      material.chapter?.name,
      material.chapter?.book?.subject?.name,
      material.original_filename,
      material.title,
      material.type,
      material.status,
      row ? [row.class_name, row.class_version, row.shift, row.section_name].filter(Boolean).join(' ') : '',
    ]
      .filter(Boolean)
      .join(' ')
      .toLowerCase()
  }

  // class_id lives on the material itself (one of the scope columns), but
  // only the assignments list carries its display name, so resolve it
  // the same way materialSectionLabel() resolves the section's name.
  function materialClassName(material: ChapterMaterial): string {
    const row = assignments.find((assignment) => assignment.class_id === material.class_id)
    return row?.class_name ?? '—'
  }

  // Class → Subject → Chapter filters cascade the same way the upload
  // form's own picker does: narrowing the class hides subjects/chapters
  // that have no upload under it, and picking a subject narrows chapters
  // the same way.
  const classFilterOptions = useMemo(
    () =>
      uniqueByKey(
        myUploads.filter((material) => material.class_id !== null),
        (material) => material.class_id,
      ).map((material) => ({ id: material.class_id as number, name: materialClassName(material) })),
    [myUploads, assignments],
  )

  const subjectFilterOptions = useMemo(
    () =>
      uniqueByKey(
        myUploads.filter(
          (material) =>
            material.chapter?.book?.subject?.id !== undefined &&
            (classFilter === null || material.class_id === classFilter),
        ),
        (material) => material.chapter?.book?.subject?.id ?? null,
      ).map((material) => ({
        id: material.chapter!.book!.subject!.id,
        name: pickLocalized(locale, material.chapter!.book!.subject!.name, material.chapter!.book!.subject!.bn_name),
      })),
    [myUploads, classFilter, locale],
  )

  const chapterFilterOptions = useMemo(
    () =>
      uniqueByKey(
        myUploads.filter(
          (material) =>
            material.chapter !== null &&
            material.chapter !== undefined &&
            (classFilter === null || material.class_id === classFilter) &&
            (subjectFilter === null || material.chapter?.book?.subject?.id === subjectFilter),
        ),
        (material) => material.chapter?.id ?? null,
      ).map((material) => ({
        id: material.chapter!.id,
        name: pickLocalized(locale, material.chapter!.name, material.chapter!.bn_name),
      })),
    [myUploads, classFilter, subjectFilter, locale],
  )

  const filteredUploads = useMemo(() => {
    const query = search.trim().toLowerCase()

    return myUploads.filter((material) => {
      if (classFilter !== null && material.class_id !== classFilter) return false
      if (subjectFilter !== null && material.chapter?.book?.subject?.id !== subjectFilter) return false
      if (chapterFilter !== null && material.chapter?.id !== chapterFilter) return false
      if (query && !materialSearchText(material).includes(query)) return false
      return true
    })
  }, [myUploads, search, assignments, classFilter, subjectFilter, chapterFilter])

  function openCreateForm() {
    setEditingMaterial(null)
    setSectionId(null)
    setSubjectId(null)
    setBookId(null)
    setChapterId(null)
    setType('primary')
    setTitle('')
    setOrderIndex('')
    setStatus('active')
    setFile(null)
    setFormOpen(true)
  }

  function openEditForm(material: ChapterMaterial) {
    setEditingMaterial(material)
    setTitle(material.title ?? '')
    setOrderIndex(material.order_index === null ? '' : String(material.order_index))
    setEditStatus(material.status)
    setFile(null)
    setFormOpen(true)
  }

  function closeForm() {
    setFormOpen(false)
    setEditingMaterial(null)
    setFile(null)
  }

  async function handleSubmit(event: FormEvent) {
    event.preventDefault()
    if (!token) return

    setSaving(true)

    try {
      if (editingMaterial) {
        const formData = new FormData()
        formData.append('title', title)
        if (orderIndex.trim() !== '') formData.append('order_index', orderIndex)
        formData.append('status', editStatus)
        if (file) formData.append('file', file)

        await updateChapterMaterial(editingMaterial.id, formData, token)
        showToast({ type: 'success', message: t['teacher.classMaterials.saveSuccess'] })
      } else {
        if (sectionId === null || chapterId === null || !file) return

        const formData = new FormData()
        formData.append('chapter_id', String(chapterId))
        formData.append('section_id', String(sectionId))
        formData.append('type', type)
        formData.append('title', title)
        if (orderIndex.trim() !== '') formData.append('order_index', orderIndex)
        formData.append('status', status)
        formData.append('file', file)

        await createChapterMaterial(formData, token)
        showToast({ type: 'success', message: t['teacher.classMaterials.uploadSuccess'] })
      }

      closeForm()
      refreshMyUploads()
    } catch (caught) {
      const fallback = editingMaterial ? t['teacher.classMaterials.saveError'] : t['teacher.classMaterials.uploadError']
      showToast({ type: 'error', message: caught instanceof ApiError ? caught.message : fallback })
    } finally {
      setSaving(false)
    }
  }

  async function handleDelete(materialId: number) {
    if (!token) return

    setDeletingId(materialId)

    try {
      await deleteChapterMaterial(materialId, token)
      showToast({ type: 'success', message: t['teacher.classMaterials.deleteSuccess'] })
      refreshMyUploads()
    } catch (caught) {
      showToast({ type: 'error', message: caught instanceof ApiError ? caught.message : t['teacher.classMaterials.deleteError'] })
    } finally {
      setDeletingId(null)
    }
  }

  async function handleStatusToggle(material: ChapterMaterial) {
    if (!token) return

    const formData = new FormData()
    formData.append('status', material.status === 'active' ? 'archived' : 'active')

    setStatusTogglingId(material.id)

    try {
      await updateChapterMaterial(material.id, formData, token)
      showToast({ type: 'success', message: t['teacher.classMaterials.saveSuccess'] })
      refreshMyUploads()
    } catch (caught) {
      showToast({ type: 'error', message: caught instanceof ApiError ? caught.message : t['teacher.classMaterials.saveError'] })
    } finally {
      setStatusTogglingId(null)
    }
  }

  // Always opens a details popup (title, chapter, subject, section, type,
  // status, file name) — an image additionally renders inline inside
  // that same popup; a PDF gets an "Open file" link that opens the
  // browser's own PDF viewer in a new tab, rather than trying to embed one.
  async function handleView(material: ChapterMaterial) {
    if (!token) return

    setViewingId(material.id)
    setViewingMaterial(material)
    setViewingLinks(null)
    setViewingLinkError(null)

    try {
      const links = await getChapterMaterialDownloadLink(material.id, token)
      setViewingLinks(links)
    } catch (caught) {
      setViewingLinkError(caught instanceof ApiError ? caught.message : t['teacher.classMaterials.viewError'])
    } finally {
      setViewingId(null)
    }
  }

  function closeView() {
    setViewingMaterial(null)
    setViewingLinks(null)
    setViewingLinkError(null)
  }

  function sectionLabel(row: ChapterMaterialAssignment) {
    return [row.class_name, row.class_version, row.shift, row.section_name].filter(Boolean).join(' - ')
  }

  function materialSectionLabel(material: ChapterMaterial) {
    const row = assignments.find((assignment) => assignment.section_id === material.section_id)
    return row ? sectionLabel(row) : '—'
  }

  const isEditing = editingMaterial !== null

  return (
    <div className="flex flex-col gap-4 px-4 py-6 lg:px-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-semibold text-gray-900">{t['teacher.nav.classMaterials']}</h1>
          <p className="mt-1 text-sm text-gray-500">{t['teacher.classMaterials.subtitle']}</p>
        </div>
        <button type="button" className={buttonPrimary} onClick={openCreateForm} disabled={loadingFilters}>
          <span className="material-symbols-outlined !text-[18px] leading-none">add</span>
          {t['teacher.classMaterials.addNew']}
        </button>
      </div>

      <div className="flex flex-wrap items-center gap-3 rounded-md bg-white p-4 shadow-sm">
        <input
          type="search"
          placeholder={t['teacher.classMaterials.searchPlaceholder']}
          className="h-11 min-w-[220px] flex-1 rounded-md border border-gray-200 bg-white px-3 text-sm text-gray-800 outline-none transition-colors focus:border-primary-500"
          value={search}
          onChange={(event) => setSearch(event.target.value)}
        />

        <select
          className="h-11 min-w-[9rem] rounded-md border border-gray-200 bg-white px-3 text-sm text-gray-800 outline-none transition-colors focus:border-primary-500"
          value={classFilter ?? ''}
          onChange={(event) => {
            setClassFilter(event.target.value ? Number(event.target.value) : null)
            setSubjectFilter(null)
            setChapterFilter(null)
          }}
        >
          <option value="">{t['teacher.classMaterials.allClasses']}</option>
          {classFilterOptions.map((option) => (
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
            setChapterFilter(null)
          }}
        >
          <option value="">{t['teacher.classMaterials.allSubjects']}</option>
          {subjectFilterOptions.map((option) => (
            <option key={option.id} value={option.id}>
              {option.name}
            </option>
          ))}
        </select>

        <select
          className="h-11 min-w-[9rem] rounded-md border border-gray-200 bg-white px-3 text-sm text-gray-800 outline-none transition-colors focus:border-primary-500"
          value={chapterFilter ?? ''}
          onChange={(event) => setChapterFilter(event.target.value ? Number(event.target.value) : null)}
        >
          <option value="">{t['teacher.classMaterials.allChapters']}</option>
          {chapterFilterOptions.map((option) => (
            <option key={option.id} value={option.id}>
              {option.name}
            </option>
          ))}
        </select>
      </div>

      {loadingFilters && <p className="text-sm text-gray-500">{t['teacher.classMaterials.loading']}</p>}

      {!loadingFilters && myUploads.length === 0 && (
        <p className="rounded-md bg-white p-5 text-sm text-gray-500 shadow-sm">{t['teacher.classMaterials.empty']}</p>
      )}

      {!loadingFilters && myUploads.length > 0 && filteredUploads.length === 0 && (
        <p className="rounded-md bg-white p-5 text-sm text-gray-500 shadow-sm">{t['teacher.classMaterials.noMatches']}</p>
      )}

      {!loadingFilters && filteredUploads.length > 0 && (
        <div className="overflow-x-auto rounded-md bg-white shadow-sm">
          <table className="w-full min-w-[52rem] text-sm">
            <thead className="bg-primary-50 text-xs font-medium tracking-wide text-gray-500 uppercase">
              <tr>
                <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.classMaterials.colFile']}</th>
                <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.classMaterials.colChapter']}</th>
                <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.classMaterials.colSubject']}</th>
                <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.classMaterials.colSection']}</th>
                <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.classMaterials.colType']}</th>
                <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.classMaterials.colStatus']}</th>
                <th className="px-5 py-3 text-left whitespace-nowrap">{t['teacher.classMaterials.colActions']}</th>
              </tr>
            </thead>
            <tbody>
              {filteredUploads.map((material) => (
                <tr key={material.id} className="border-t border-gray-100 align-top">
                  <td className="px-5 py-3.5 whitespace-nowrap text-gray-700">
                    <span className="inline-flex items-center gap-1.5">
                      <span className="material-symbols-outlined !text-[18px] text-gray-400">{fileTypeIcon(material.original_filename)}</span>
                      {material.original_filename ?? '—'}
                    </span>
                  </td>
                  <td className="px-5 py-3.5 whitespace-nowrap text-gray-700">
                    {material.chapter ? pickLocalized(locale, material.chapter.name, material.chapter.bn_name) : '—'}
                  </td>
                  <td className="px-5 py-3.5 whitespace-nowrap text-gray-700">{material.chapter?.book?.subject?.name ?? '—'}</td>
                  <td className="px-5 py-3.5 whitespace-nowrap text-gray-700">{materialSectionLabel(material)}</td>
                  <td className="px-5 py-3.5 whitespace-nowrap text-gray-700">
                    {material.type === 'primary' ? t['teacher.classMaterials.typePrimary'] : t['teacher.classMaterials.typeSupplementary']}
                  </td>
                  <td className="px-5 py-3.5 whitespace-nowrap">
                    <StatusBadge
                      status={material.status}
                      busy={statusTogglingId === material.id}
                      onClick={() => handleStatusToggle(material)}
                    />
                  </td>
                  <td className="px-5 py-3.5 whitespace-nowrap">
                    <div className="flex items-center gap-1">
                      <button
                        type="button"
                        disabled={viewingId === material.id}
                        onClick={() => handleView(material)}
                        aria-label={t['teacher.classMaterials.view']}
                        title={t['teacher.classMaterials.view']}
                        className="inline-flex h-11 w-11 cursor-pointer items-center justify-center text-gray-500 transition-colors hover:text-primary-500 disabled:cursor-not-allowed disabled:opacity-40"
                      >
                        <span className="material-symbols-outlined !text-[18px]">visibility</span>
                      </button>
                      <button
                        type="button"
                        onClick={() => openEditForm(material)}
                        aria-label={t['teacher.classMaterials.edit']}
                        title={t['teacher.classMaterials.edit']}
                        className="inline-flex h-11 w-11 cursor-pointer items-center justify-center text-gray-500 transition-colors hover:text-primary-500"
                      >
                        <span className="material-symbols-outlined !text-[18px]">edit</span>
                      </button>
                      <button
                        type="button"
                        disabled={deletingId === material.id}
                        onClick={() => {
                          if (window.confirm(t['teacher.classMaterials.deleteConfirm'])) handleDelete(material.id)
                        }}
                        aria-label={t['teacher.classMaterials.delete']}
                        title={t['teacher.classMaterials.delete']}
                        className="inline-flex h-11 w-11 cursor-pointer items-center justify-center text-danger-500 transition-colors hover:text-danger-600 disabled:cursor-not-allowed disabled:opacity-40"
                      >
                        <span className="material-symbols-outlined !text-[18px]">{deletingId === material.id ? 'hourglass_top' : 'delete'}</span>
                      </button>
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {formOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/45 p-5">
          <div
            className="flex max-h-[calc(100vh-2.5rem)] w-full max-w-2xl flex-col overflow-hidden rounded-md bg-white shadow-2xl"
            role="dialog"
            aria-modal="true"
            aria-label={isEditing ? t['teacher.classMaterials.edit'] : t['teacher.classMaterials.addNew']}
          >
            <div className="flex items-center justify-between border-b border-gray-100 px-5 py-4">
              <h3 className="text-base font-semibold text-gray-800">
                {isEditing ? t['teacher.classMaterials.edit'] : t['teacher.classMaterials.addNew']}
              </h3>
              <button
                type="button"
                className="flex min-h-11 min-w-11 cursor-pointer items-center justify-center text-xl leading-none text-gray-400 transition-colors hover:text-gray-600"
                onClick={closeForm}
                aria-label={t['teacher.classMaterials.cancel']}
              >
                ×
              </button>
            </div>

            <form onSubmit={handleSubmit} className="flex flex-col gap-4 overflow-y-auto p-5">
              {!isEditing && (
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                  <Field label={t['teacher.classMaterials.titleLabel']} required={type === 'supplementary'}>
                    <input
                      type="text"
                      placeholder={t['teacher.classMaterials.titlePlaceholder']}
                      className={selectClass}
                      value={title}
                      onChange={(event) => setTitle(event.target.value)}
                    />
                  </Field>

                  <Field label={t['teacher.classMaterials.selectSection']} required>
                    <select
                      className={selectClass}
                      value={sectionId ?? ''}
                      onChange={(event) => {
                        setSectionId(event.target.value ? Number(event.target.value) : null)
                        setSubjectId(null)
                        setBookId(null)
                        setChapterId(null)
                      }}
                    >
                      <option value="">{t['teacher.classMaterials.selectSection']}</option>
                      {sections.map((row) => (
                        <option key={row.section_id} value={row.section_id}>
                          {sectionLabel(row)}
                        </option>
                      ))}
                    </select>
                  </Field>

                  <Field label={t['teacher.classMaterials.selectSubject']} required>
                    <select
                      className={selectClass}
                      value={subjectId ?? ''}
                      disabled={sectionId === null}
                      onChange={(event) => {
                        setSubjectId(event.target.value ? Number(event.target.value) : null)
                        setBookId(null)
                        setChapterId(null)
                      }}
                    >
                      <option value="">{t['teacher.classMaterials.selectSubject']}</option>
                      {subjectsForSection.map((row) => (
                        <option key={row.subject_id} value={row.subject_id}>
                          {row.subject_name}
                        </option>
                      ))}
                    </select>
                  </Field>

                  <Field label={t['teacher.classMaterials.selectBook']} required>
                    <select
                      className={selectClass}
                      value={bookId ?? ''}
                      disabled={subjectId === null}
                      onChange={(event) => {
                        setBookId(event.target.value ? Number(event.target.value) : null)
                        setChapterId(null)
                      }}
                    >
                      <option value="">{t['teacher.classMaterials.selectBook']}</option>
                      {books.map((book) => (
                        <option key={book.id} value={book.id}>
                          {pickLocalized(locale, book.name, book.bn_name)}
                        </option>
                      ))}
                    </select>
                  </Field>

                  <Field label={t['teacher.classMaterials.selectChapter']} required>
                    <select
                      className={selectClass}
                      value={chapterId ?? ''}
                      disabled={bookId === null}
                      onChange={(event) => setChapterId(event.target.value ? Number(event.target.value) : null)}
                    >
                      <option value="">{t['teacher.classMaterials.selectChapter']}</option>
                      {chapters.map((chapter) => (
                        <option key={chapter.id} value={chapter.id}>
                          {pickLocalized(locale, chapter.name, chapter.bn_name)}
                        </option>
                      ))}
                    </select>
                  </Field>

                  <Field label={t['teacher.classMaterials.materialType']} required>
                    <select className={selectClass} value={type} onChange={(event) => setType(event.target.value as MaterialType)}>
                      <option value="primary">{t['teacher.classMaterials.typePrimary']}</option>
                      <option value="supplementary">{t['teacher.classMaterials.typeSupplementary']}</option>
                    </select>
                  </Field>

                  <Field label={t['teacher.classMaterials.orderIndex']}>
                    <input
                      type="number"
                      min={0}
                      max={255}
                      className={selectClass}
                      value={orderIndex}
                      onChange={(event) => setOrderIndex(event.target.value)}
                    />
                  </Field>

                  <Field label={t['teacher.classMaterials.colStatus']} required>
                    <select className={selectClass} value={status} onChange={(event) => setStatus(event.target.value)}>
                      <option value="active">{t['teacher.classMaterials.statusActive']}</option>
                      <option value="archived">{t['teacher.classMaterials.statusArchived']}</option>
                    </select>
                  </Field>
                </div>
              )}

              {isEditing && editingMaterial && (
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                  <Field
                    label={t['teacher.classMaterials.titleLabel']}
                    required={editingMaterial.type === 'supplementary'}
                  >
                    <input
                      type="text"
                      placeholder={t['teacher.classMaterials.titlePlaceholder']}
                      className={selectClass}
                      value={title}
                      onChange={(event) => setTitle(event.target.value)}
                    />
                  </Field>

                  <Field label={t['teacher.classMaterials.selectSection']}>
                    <input type="text" disabled className={selectClass} value={materialSectionLabel(editingMaterial)} />
                  </Field>

                  <Field label={t['teacher.classMaterials.selectSubject']}>
                    <input
                      type="text"
                      disabled
                      className={selectClass}
                      value={pickLocalized(locale, editingMaterial.chapter?.book?.subject?.name, editingMaterial.chapter?.book?.subject?.bn_name) || '—'}
                    />
                  </Field>

                  <Field label={t['teacher.classMaterials.selectBook']}>
                    <input
                      type="text"
                      disabled
                      className={selectClass}
                      value={pickLocalized(locale, editingMaterial.chapter?.book?.name, editingMaterial.chapter?.book?.bn_name) || '—'}
                    />
                  </Field>

                  <Field label={t['teacher.classMaterials.selectChapter']}>
                    <input
                      type="text"
                      disabled
                      className={selectClass}
                      value={pickLocalized(locale, editingMaterial.chapter?.name, editingMaterial.chapter?.bn_name) || '—'}
                    />
                  </Field>

                  <Field label={t['teacher.classMaterials.materialType']}>
                    <input
                      type="text"
                      disabled
                      className={selectClass}
                      value={editingMaterial.type === 'primary' ? t['teacher.classMaterials.typePrimary'] : t['teacher.classMaterials.typeSupplementary']}
                    />
                  </Field>

                  <Field label={t['teacher.classMaterials.orderIndex']}>
                    <input
                      type="number"
                      min={0}
                      max={255}
                      className={selectClass}
                      value={orderIndex}
                      onChange={(event) => setOrderIndex(event.target.value)}
                    />
                  </Field>

                  <Field label={t['teacher.classMaterials.colStatus']} required>
                    <select className={selectClass} value={editStatus} onChange={(event) => setEditStatus(event.target.value)}>
                      <option value="active">{t['teacher.classMaterials.statusActive']}</option>
                      <option value="archived">{t['teacher.classMaterials.statusArchived']}</option>
                    </select>
                  </Field>
                </div>
              )}

              {isEditing && <p className="text-xs text-gray-400">{t['teacher.classMaterials.immutableFieldsNote']}</p>}

              <Field label={t['teacher.classMaterials.fileLabel']} required={!isEditing}>
                <FileDropZone
                  file={file}
                  placeholderName={editingMaterial?.original_filename}
                  onFileChange={setFile}
                  label={t['teacher.classMaterials.fileDropLabel']}
                />
                {isEditing && <p className="mt-1.5 text-xs text-gray-400">{t['teacher.classMaterials.replaceFileNote']}</p>}
              </Field>

              <div className="flex justify-end gap-3 border-t border-gray-100 pt-4">
                <button type="button" className={buttonNeutral} onClick={closeForm} disabled={saving}>
                  {t['teacher.classMaterials.cancel']}
                </button>
                <button
                  type="submit"
                  disabled={saving || (!isEditing && (sectionId === null || chapterId === null || !file))}
                  className={buttonPrimary}
                >
                  {saving ? t['teacher.classMaterials.saving'] : t['teacher.classMaterials.save']}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {viewingMaterial && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/45 p-5" onClick={closeView}>
          <div
            className="flex max-h-[calc(100vh-2.5rem)] w-full max-w-xl flex-col overflow-hidden rounded-md bg-white shadow-2xl"
            role="dialog"
            aria-modal="true"
            aria-label={t['teacher.classMaterials.view']}
            onClick={(event) => event.stopPropagation()}
          >
            <div className="flex items-center justify-between border-b border-gray-100 px-5 py-4">
              <h3 className="text-base font-semibold text-gray-800">{t['teacher.classMaterials.view']}</h3>
              <button
                type="button"
                className="flex min-h-11 min-w-11 cursor-pointer items-center justify-center text-xl leading-none text-gray-400 transition-colors hover:text-gray-600"
                onClick={closeView}
                aria-label={t['teacher.classMaterials.cancel']}
              >
                ×
              </button>
            </div>

            <div className="flex flex-col gap-1 overflow-y-auto p-5">
              <DetailRow label={t['teacher.classMaterials.titleLabel']} value={viewingMaterial.title ?? '—'} />
              <DetailRow
                label={t['teacher.classMaterials.colChapter']}
                value={viewingMaterial.chapter ? pickLocalized(locale, viewingMaterial.chapter.name, viewingMaterial.chapter.bn_name) : '—'}
              />
              <DetailRow label={t['teacher.classMaterials.colSubject']} value={viewingMaterial.chapter?.book?.subject?.name ?? '—'} />
              <DetailRow label={t['teacher.classMaterials.colSection']} value={materialSectionLabel(viewingMaterial)} />
              <DetailRow
                label={t['teacher.classMaterials.colType']}
                value={viewingMaterial.type === 'primary' ? t['teacher.classMaterials.typePrimary'] : t['teacher.classMaterials.typeSupplementary']}
              />
              <DetailRow
                label={t['teacher.classMaterials.colStatus']}
                value={viewingMaterial.status === 'active' ? t['teacher.classMaterials.statusActive'] : t['teacher.classMaterials.statusArchived']}
              />
              <DetailRow label={t['teacher.classMaterials.colFile']} value={viewingMaterial.original_filename ?? '—'} />

              {!viewingLinks && !viewingLinkError && <p className="mt-3 text-sm text-gray-500">{t['teacher.classMaterials.loading']}</p>}

              {viewingLinkError && <p className="mt-3 text-sm text-danger-500">{viewingLinkError}</p>}

              {viewingLinks && fileTypeIcon(viewingMaterial.original_filename) === 'image' && (
                <img
                  src={viewingLinks.preview_url}
                  alt={viewingMaterial.original_filename ?? ''}
                  className="mt-3 max-h-80 w-full rounded-md border border-gray-100 object-contain"
                />
              )}

              {viewingLinks && fileTypeIcon(viewingMaterial.original_filename) !== 'image' && (
                <a
                  href={viewingLinks.preview_url}
                  target="_blank"
                  rel="noopener noreferrer"
                  className={`${buttonPrimary} mt-3 justify-center`}
                >
                  <span className="material-symbols-outlined !text-[18px]">open_in_new</span>
                  {t['teacher.classMaterials.openFile']}
                </a>
              )}
            </div>

            <div className="flex justify-end border-t border-gray-100 px-5 py-4">
              <button type="button" className={buttonNeutral} onClick={closeView}>
                {t['teacher.classMaterials.cancel']}
              </button>
            </div>
          </div>
        </div>
      )}

      <ToastViewport toast={toast} />
    </div>
  )
}
