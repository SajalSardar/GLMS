interface PaginationProps {
  currentPage: number
  totalPages: number
  onPrevious: () => void
  onNext: () => void
  previousLabel: string
  nextLabel: string
  pageOfLabel: string
}

// Simple prev/next pager for the public website pages (SiteShell) — kept
// deliberately plain, distinct from the dashboard's numbered pager in
// pages/dashboard/components/Pagination.tsx. The two contexts have
// different visual styles on purpose and must not share this component.
export default function Pagination({
  currentPage,
  totalPages,
  onPrevious,
  onNext,
  previousLabel,
  nextLabel,
  pageOfLabel,
}: PaginationProps) {
  return (
    <div className="mt-4 flex flex-wrap items-center justify-center gap-3">
      <button
        type="button"
        onClick={onPrevious}
        disabled={currentPage <= 1}
        className="flex min-h-11 cursor-pointer items-center justify-center rounded-md border border-primary-200 px-3 py-1.5 text-sm font-medium text-primary-700 disabled:cursor-default disabled:opacity-40"
      >
        {previousLabel}
      </button>
      <span className="text-sm text-primary-600">
        {pageOfLabel.replace('{current}', String(currentPage)).replace('{total}', String(totalPages))}
      </span>
      <button
        type="button"
        onClick={onNext}
        disabled={currentPage >= totalPages}
        className="flex min-h-11 cursor-pointer items-center justify-center rounded-md border border-primary-200 px-3 py-1.5 text-sm font-medium text-primary-700 disabled:cursor-default disabled:opacity-40"
      >
        {nextLabel}
      </button>
    </div>
  )
}
