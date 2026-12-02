import { type DragEvent, useId, useRef, useState } from 'react'
import { getCommonStrings } from '@ttla/i18n'

const t = getCommonStrings('en')

function formatFileSize(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`
}

interface FileDropzoneProps {
  accept?: string
  hint: string
  icon?: 'video' | 'pdf'
  selectedFile?: File | null
  busy?: boolean
  disabled?: boolean
  onFileSelected: (file: File) => void
  onClear?: () => void
}

/**
 * Drag-and-drop file picker with a click-to-browse fallback. Purely
 * presentational/controlled: the caller owns `selectedFile` (or leaves it
 * undefined for a fire-and-forget upload, e.g. a per-row material upload
 * that has no form submit step of its own).
 */
export default function FileDropzone({
  accept,
  hint,
  icon = 'pdf',
  selectedFile,
  busy = false,
  disabled = false,
  onFileSelected,
  onClear,
}: FileDropzoneProps) {
  const inputId = useId()
  const inputRef = useRef<HTMLInputElement>(null)
  const [isDragOver, setIsDragOver] = useState(false)

  function handleDrop(event: DragEvent<HTMLLabelElement>) {
    event.preventDefault()
    setIsDragOver(false)
    if (disabled || busy) return

    const dropped = event.dataTransfer.files?.[0]
    if (dropped) onFileSelected(dropped)
  }

  if (selectedFile) {
    return (
      <div className="flex items-center gap-3 rounded-md border border-primary-200 bg-primary-50 px-3 py-2">
        <span className="text-lg" aria-hidden>
          {icon === 'video' ? '🎬' : '📄'}
        </span>
        <div className="flex-1 overflow-hidden">
          <p className="truncate text-sm font-medium text-primary-800">{selectedFile.name}</p>
          <p className="text-xs text-primary-500">{formatFileSize(selectedFile.size)}</p>
        </div>
        {busy ? (
          <span className="text-xs font-medium text-primary-600">{t['management.teacherTraining.uploading']}</span>
        ) : (
          onClear && (
            <button
              type="button"
              onClick={onClear}
              className="rounded-full px-2 py-1 text-sm text-primary-500 hover:bg-primary-100 hover:text-danger-600"
              aria-label={t['management.teacherTraining.removeFile']}
            >
              ✕
            </button>
          )
        )}
      </div>
    )
  }

  return (
    <label
      htmlFor={inputId}
      onDragOver={(event) => {
        event.preventDefault()
        if (!disabled && !busy) setIsDragOver(true)
      }}
      onDragLeave={() => setIsDragOver(false)}
      onDrop={handleDrop}
      className={`flex cursor-pointer flex-col items-center justify-center gap-1 rounded-md border-2 border-dashed px-4 py-6 text-center transition-colors ${
        isDragOver ? 'border-primary-500 bg-primary-50' : 'border-gray-200 bg-gray-50 hover:border-primary-300'
      } ${disabled || busy ? 'pointer-events-none opacity-60' : ''}`}
    >
      <span className="text-2xl" aria-hidden>
        {icon === 'video' ? '🎬' : '📄'}
      </span>
      <span className="text-sm font-medium text-gray-600">{hint}</span>
      <span className="text-xs text-gray-400">{t['management.teacherTraining.dropzoneBrowse']}</span>
      <input
        ref={inputRef}
        id={inputId}
        type="file"
        accept={accept}
        disabled={disabled || busy}
        className="sr-only"
        onChange={(event) => {
          const picked = event.target.files?.[0]
          if (picked) onFileSelected(picked)
          event.target.value = ''
        }}
      />
    </label>
  )
}
