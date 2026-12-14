import type { ChangeEvent } from 'react'
import {
  IMPORT_ACTIONS,
  IMPORT_REASONS,
  type ImportAction,
  type ImportReason,
  type RowFilters,
} from '../types/import'
import {
  actionLabel,
  formatNumber,
  reasonLabel,
} from '../utils/importRows'

interface PreviewFiltersProps {
  filters: RowFilters
  resultCount: number
  totalCount: number
  onFiltersChange: (filters: RowFilters) => void
}

export function PreviewFilters({
  filters,
  resultCount,
  totalCount,
  onFiltersChange,
}: PreviewFiltersProps) {
  function handleActionChange(event: ChangeEvent<HTMLSelectElement>) {
    const value = event.target.value
    onFiltersChange({
      ...filters,
      action: value === 'all' ? 'all' : (value as ImportAction),
    })
  }

  function handleReasonChange(event: ChangeEvent<HTMLSelectElement>) {
    const value = event.target.value
    onFiltersChange({
      ...filters,
      reason: value === 'all' ? 'all' : (value as ImportReason),
    })
  }

  return (
    <div className="filters" role="search" aria-label="Filter import rows">
      <div className="field">
        <label htmlFor="action-filter">Action</label>
        <select
          id="action-filter"
          value={filters.action}
          onChange={handleActionChange}
        >
          <option value="all">All actions</option>
          {IMPORT_ACTIONS.map((action) => (
            <option key={action} value={action}>
              {actionLabel(action)}
            </option>
          ))}
        </select>
      </div>

      <div className="field">
        <label htmlFor="reason-filter">Reason</label>
        <select
          id="reason-filter"
          value={filters.reason}
          onChange={handleReasonChange}
        >
          <option value="all">All reasons</option>
          {IMPORT_REASONS.map((reason) => (
            <option key={reason} value={reason}>
              {reasonLabel(reason)}
            </option>
          ))}
        </select>
      </div>

      <div className="field field--search">
        <label htmlFor="row-search">Search</label>
        <input
          id="row-search"
          type="search"
          placeholder="Line, action, reason or message…"
          value={filters.query}
          onChange={(event) =>
            onFiltersChange({ ...filters, query: event.target.value })
          }
        />
      </div>

      <p className="filter-summary" aria-live="polite">
        Showing <strong>{formatNumber(resultCount)}</strong> of{' '}
        <strong>{formatNumber(totalCount)}</strong> rows
      </p>
    </div>
  )
}
