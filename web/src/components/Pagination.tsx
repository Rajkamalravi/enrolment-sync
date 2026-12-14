import { PAGE_SIZE_OPTIONS, formatNumber } from '../utils/importRows'

interface PaginationProps {
  page: number
  pageCount: number
  total: number
  start: number
  end: number
  pageSize: number
  onPageChange: (page: number) => void
  onPageSizeChange: (pageSize: number) => void
}

export function Pagination({
  page,
  pageCount,
  total,
  start,
  end,
  pageSize,
  onPageChange,
  onPageSizeChange,
}: PaginationProps) {
  return (
    <nav className="pagination" aria-label="Preview pagination">
      <p className="pagination__info" aria-live="polite">
        {total === 0
          ? 'No rows to display'
          : `Showing ${formatNumber(start)}–${formatNumber(end)} of ${formatNumber(total)} rows`}
      </p>

      <div className="pagination__controls">
        <label className="page-size" htmlFor="page-size">
          Rows per page
          <select
            id="page-size"
            value={pageSize}
            onChange={(event) => onPageSizeChange(Number(event.target.value))}
          >
            {PAGE_SIZE_OPTIONS.map((option) => (
              <option key={option} value={option}>
                {option}
              </option>
            ))}
          </select>
        </label>

        <button
          type="button"
          className="button button--secondary button--small"
          onClick={() => onPageChange(page - 1)}
          disabled={page <= 1}
        >
          ← Previous
        </button>

        <span className="pagination__page">
          Page <strong>{formatNumber(page)}</strong> of{' '}
          <strong>{formatNumber(pageCount)}</strong>
        </span>

        <button
          type="button"
          className="button button--secondary button--small"
          onClick={() => onPageChange(page + 1)}
          disabled={page >= pageCount}
        >
          Next →
        </button>
      </div>
    </nav>
  )
}
