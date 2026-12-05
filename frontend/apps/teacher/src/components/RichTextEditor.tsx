import { useRef, useState, useEffect } from 'react'
import { EditorContent, useEditor } from '@tiptap/react'
import StarterKit from '@tiptap/starter-kit'
import Image from '@tiptap/extension-image'
import Mathematics from '@tiptap/extension-mathematics'
import Subscript from '@tiptap/extension-subscript'
import Superscript from '@tiptap/extension-superscript'
import Table from '@tiptap/extension-table'
import TableCell from '@tiptap/extension-table-cell'
import TableHeader from '@tiptap/extension-table-header'
import TableRow from '@tiptap/extension-table-row'
import katex from 'katex'
import 'katex/dist/katex.min.css'
import { uploadQuestionPaperContentImage } from '@nep/api-client'

const toolbarButton =
  'flex min-h-11 min-w-11 cursor-pointer items-center justify-center rounded text-gray-600 transition-colors hover:bg-gray-100 disabled:cursor-not-allowed disabled:opacity-40'
const toolbarButtonActive = 'bg-primary-50 text-primary-600'

// Deliberately duplicated from the management app's own RichTextEditor —
// same convention as this feature's PrintableQuestionPaper duplication
// (see MyQuestionPapersPage.tsx's own comment): per-app duplication of
// shared rendering, not a cross-app packages/ui component.
//
// Tailwind's preflight strips default list/heading styling, and this
// codebase has no typography plugin configured — restyle the editor's
// own content area directly rather than pulling one in for a single field.
const editorContentStyle = `
  .rich-text-editor-content .ProseMirror { min-height: 4rem; outline: none; }
  .rich-text-editor-content .ProseMirror p { margin: 0 0 0.5em; }
  .rich-text-editor-content .ProseMirror p:last-child { margin-bottom: 0; }
  .rich-text-editor-content .ProseMirror ul { list-style: disc; padding-left: 1.5rem; margin: 0 0 0.5em; }
  .rich-text-editor-content .ProseMirror ol { list-style: decimal; padding-left: 1.5rem; margin: 0 0 0.5em; }
  .rich-text-editor-content .ProseMirror h1, .rich-text-editor-content .ProseMirror h2, .rich-text-editor-content .ProseMirror h3 { font-weight: 600; margin: 0 0 0.4em; }
  .rich-text-editor-content .ProseMirror blockquote { border-left: 3px solid #e5e7eb; padding-left: 0.75rem; color: #6b7280; }
  .rich-text-editor-content .ProseMirror img { max-width: 100%; height: auto; border-radius: 0.25rem; }
  .rich-text-editor-content .ProseMirror table { border-collapse: collapse; margin: 0 0 0.5em; width: 100%; table-layout: fixed; }
  .rich-text-editor-content .ProseMirror table td, .rich-text-editor-content .ProseMirror table th { border: 1px solid #d1d5db; padding: 0.3rem 0.5rem; vertical-align: top; position: relative; }
  .rich-text-editor-content .ProseMirror table th { background-color: #f3f4f6; font-weight: 600; text-align: left; }
`

// Mirrors the management app's own RichTextEditor — same Mathematics
// extension (the installed 2.x line: a plain regex/decoration plugin,
// "$x^2$" stored as literal text, no node/commands — see that file's own
// comment for the full explanation), same insert-equation popover with a
// live KaTeX preview. Image uploads go through this app's own
// question-papers/content-images endpoint instead, scoped to a teacher's
// own question_papers.create/update permission rather than the question
// bank's academic_questions.* one.
export default function RichTextEditor({
  value,
  onChange,
  token,
}: {
  value: string
  onChange: (html: string) => void
  token?: string | null
}) {
  const fileInputRef = useRef<HTMLInputElement>(null)
  const [uploading, setUploading] = useState(false)
  const [uploadError, setUploadError] = useState<string | null>(null)
  const [mathDraft, setMathDraft] = useState<{ latex: string } | null>(null)
  const mathPreviewRef = useRef<HTMLDivElement>(null)

  const editor = useEditor({
    extensions: [
      StarterKit,
      Image.configure({ inline: false }),
      Table.configure({ resizable: false }),
      TableRow,
      TableHeader,
      TableCell,
      Superscript,
      Subscript,
      Mathematics.configure({ katexOptions: { throwOnError: false } }),
    ],
    content: value,
    // TipTap's "empty" document still serializes to "<p></p>", not "" —
    // report it as an empty string instead, so a caller's plain
    // `!value.trim()` required-field check still works without
    // special-casing rich text.
    onUpdate: ({ editor }) => onChange(editor.isEmpty ? '' : editor.getHTML()),
  })

  // Keep the editor's content in sync when `value` changes from outside
  // the user's own typing (e.g. dropping a different bank question onto
  // this same canvas slot) — never while the editor has focus, or this
  // would overwrite the cursor position mid-keystroke.
  useEffect(() => {
    if (!editor || editor.isFocused) return
    if (editor.getHTML() === value) return
    editor.commands.setContent(value, false)
  }, [editor, value])

  // Live preview of whatever LaTeX is currently being typed in the
  // equation popover — throwOnError: false renders invalid/incomplete
  // input as KaTeX's own red error text instead of throwing.
  useEffect(() => {
    if (!mathDraft || !mathPreviewRef.current) return

    try {
      katex.render(mathDraft.latex.trim() || ' ', mathPreviewRef.current, { throwOnError: false })
    } catch {
      // Malformed input that KaTeX itself can't recover from even with
      // throwOnError: false — leave the previous preview on screen.
    }
  }, [mathDraft])

  async function handleImageSelected(file: File) {
    if (!token) {
      setUploadError('Sign-in required to upload an image.')
      return
    }

    setUploadError(null)
    setUploading(true)
    try {
      const { url } = await uploadQuestionPaperContentImage(file, token)
      editor?.chain().focus().setImage({ src: url }).run()
    } catch {
      setUploadError('Image upload failed. Please try again.')
    } finally {
      setUploading(false)
    }
  }

  function confirmMath() {
    if (!editor || !mathDraft || !mathDraft.latex.trim()) return

    // Inserted as a plain text node (not an HTML string) so LaTeX's own
    // special characters (<, >, & show up constantly in real expressions
    // — comparisons, matrices) never get misread as markup. The trailing
    // space matters: insertContent leaves the cursor right after the
    // closing "$", which the plugin's own isEditing check (selection
    // anchor <= match end) still counts as "inside" the equation — so
    // without it, the equation would sit there showing raw "$...$" text
    // instead of rendering, until the user happened to click elsewhere.
    editor
      .chain()
      .focus()
      .insertContent({ type: 'text', text: `$${mathDraft.latex.trim()}$ ` })
      .run()

    setMathDraft(null)
  }

  const inTable = editor?.isActive('table') ?? false

  return (
    <div className="rounded-md border border-gray-200 bg-white focus-within:border-primary-500">
      <style>{editorContentStyle}</style>
      {editor && (
        <div className="flex flex-wrap items-center gap-1 border-b border-gray-100 px-2 py-1">
          <button
            type="button"
            className={`${toolbarButton} ${editor.isActive('bold') ? toolbarButtonActive : ''}`}
            onClick={() => editor.chain().focus().toggleBold().run()}
            aria-label="Bold"
          >
            <span className="material-symbols-outlined !text-[18px]">format_bold</span>
          </button>
          <button
            type="button"
            className={`${toolbarButton} ${editor.isActive('italic') ? toolbarButtonActive : ''}`}
            onClick={() => editor.chain().focus().toggleItalic().run()}
            aria-label="Italic"
          >
            <span className="material-symbols-outlined !text-[18px]">format_italic</span>
          </button>
          <button
            type="button"
            className={`${toolbarButton} ${editor.isActive('superscript') ? toolbarButtonActive : ''}`}
            onClick={() => editor.chain().focus().toggleSuperscript().run()}
            aria-label="Superscript"
          >
            <span className="material-symbols-outlined !text-[18px]">superscript</span>
          </button>
          <button
            type="button"
            className={`${toolbarButton} ${editor.isActive('subscript') ? toolbarButtonActive : ''}`}
            onClick={() => editor.chain().focus().toggleSubscript().run()}
            aria-label="Subscript"
          >
            <span className="material-symbols-outlined !text-[18px]">subscript</span>
          </button>
          <button
            type="button"
            className={`${toolbarButton} ${editor.isActive('bulletList') ? toolbarButtonActive : ''}`}
            onClick={() => editor.chain().focus().toggleBulletList().run()}
            aria-label="Bullet list"
          >
            <span className="material-symbols-outlined !text-[18px]">format_list_bulleted</span>
          </button>
          <button
            type="button"
            className={`${toolbarButton} ${editor.isActive('orderedList') ? toolbarButtonActive : ''}`}
            onClick={() => editor.chain().focus().toggleOrderedList().run()}
            aria-label="Numbered list"
          >
            <span className="material-symbols-outlined !text-[18px]">format_list_numbered</span>
          </button>

          <span className="mx-1 h-5 w-px bg-gray-200" aria-hidden="true" />

          <button
            type="button"
            className={toolbarButton}
            disabled={inTable}
            onClick={() => editor.chain().focus().insertTable({ rows: 3, cols: 3, withHeaderRow: true }).run()}
            aria-label="Insert table"
          >
            <span className="material-symbols-outlined !text-[18px]">table</span>
          </button>
          {inTable && (
            <>
              <button
                type="button"
                className={toolbarButton}
                onClick={() => editor.chain().focus().addRowAfter().run()}
                aria-label="Add row"
              >
                <span className="material-symbols-outlined !text-[18px]">table_rows</span>
              </button>
              <button
                type="button"
                className={toolbarButton}
                onClick={() => editor.chain().focus().addColumnAfter().run()}
                aria-label="Add column"
              >
                <span className="material-symbols-outlined !text-[18px]">view_column</span>
              </button>
              <button
                type="button"
                className={toolbarButton}
                onClick={() => editor.chain().focus().deleteTable().run()}
                aria-label="Delete table"
              >
                <span className="material-symbols-outlined !text-[18px]">delete</span>
              </button>
            </>
          )}

          <button
            type="button"
            className={toolbarButton}
            disabled={uploading}
            onClick={() => fileInputRef.current?.click()}
            aria-label="Insert image"
          >
            <span className="material-symbols-outlined !text-[18px]">{uploading ? 'progress_activity' : 'image'}</span>
          </button>
          <input
            ref={fileInputRef}
            type="file"
            accept="image/jpeg,image/png"
            className="hidden"
            onChange={(event) => {
              const file = event.target.files?.[0]
              event.target.value = ''
              if (file) void handleImageSelected(file)
            }}
          />

          <button
            type="button"
            className={toolbarButton}
            onClick={() => setMathDraft({ latex: '' })}
            aria-label="Insert equation"
          >
            <span className="material-symbols-outlined !text-[18px]">functions</span>
          </button>
        </div>
      )}
      {uploadError && <p className="px-3 pt-2 text-xs text-red-600">{uploadError}</p>}
      {mathDraft && (
        <div className="flex flex-col gap-2 border-b border-gray-100 bg-gray-50 px-3 py-2">
          <label className="text-xs font-medium text-gray-500" htmlFor="teacher-rich-text-editor-math-input">
            LaTeX
          </label>
          <input
            id="teacher-rich-text-editor-math-input"
            type="text"
            autoFocus
            className="h-9 rounded border border-gray-200 px-2 font-mono text-sm outline-none focus:border-primary-500"
            placeholder="e.g. \frac{a}{b} + \sqrt{x}"
            value={mathDraft.latex}
            onChange={(event) => setMathDraft({ ...mathDraft, latex: event.target.value })}
            onKeyDown={(event) => {
              if (event.key === 'Enter') {
                event.preventDefault()
                confirmMath()
              } else if (event.key === 'Escape') {
                setMathDraft(null)
              }
            }}
          />
          <div ref={mathPreviewRef} className="min-h-8 rounded border border-gray-100 bg-white px-2 py-1.5 text-base" />
          <div className="flex justify-end gap-2">
            <button
              type="button"
              onClick={() => setMathDraft(null)}
              className="rounded-md border border-gray-200 px-3 py-1 text-xs text-gray-600 hover:border-primary-500"
            >
              Cancel
            </button>
            <button
              type="button"
              disabled={!mathDraft.latex.trim()}
              onClick={confirmMath}
              className="rounded-md bg-primary-500 px-3 py-1 text-xs font-medium text-white hover:bg-primary-400 disabled:cursor-not-allowed disabled:opacity-50"
            >
              Insert
            </button>
          </div>
        </div>
      )}
      <EditorContent editor={editor} className="rich-text-editor-content px-3 py-2 text-sm text-gray-800" />
    </div>
  )
}
