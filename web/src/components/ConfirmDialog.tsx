import { useEffect } from 'react'
import type { ActionCounts } from '../types/import'
import { formatNumber } from '../utils/importRows'

interface ConfirmDialogProps {
  counts: ActionCounts
  totalRows: number
  onCancel: () => void
  onConfirm: () => void
}

export function ConfirmDialog({
  counts,
  totalRows,
  onCancel,
  onConfirm,
}: ConfirmDialogProps) {
  useEffect(() => {
    const previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'

    function handleKeyDown(event: KeyboardEvent) {
      if (event.key === 'Escape') {
        onCancel()
      }
    }

    document.addEventListener('keydown', handleKeyDown)

    return () => {
      document.body.style.overflow = previousOverflow
      document.removeEventListener('keydown', handleKeyDown)
    }
  }, [onCancel])

  const writableRows = counts.create + counts.update

  return (
    <div className="modal-backdrop" onMouseDown={onCancel}>
      <div
        className="modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="apply-dialog-title"
        aria-describedby="apply-dialog-description"
        onMouseDown={(event) => event.stopPropagation()}
      >
        <div className="modal__icon" aria-hidden="true">
          !
        </div>
        <h2 id="apply-dialog-title">Apply this import?</h2>
        <p id="apply-dialog-description">
          This writes to the database and cannot be undone. The preview token
          can only be applied once.
        </p>

        <dl className="confirm-stats">
          <div>
            <dt>Create</dt>
            <dd>{formatNumber(counts.create)}</dd>
          </div>
          <div>
            <dt>Update</dt>
            <dd>{formatNumber(counts.update)}</dd>
          </div>
          <div>
            <dt>Unchanged</dt>
            <dd>{formatNumber(counts.unchanged)}</dd>
          </div>
          <div>
            <dt>Total rows</dt>
            <dd>{formatNumber(totalRows)}</dd>
          </div>
        </dl>

        <p className="modal__note">
          {writableRows === 0
            ? 'No new enrolments will be created or updated, but source timestamps may still be refreshed.'
            : `${formatNumber(writableRows)} new or updated enrolment${writableRows === 1 ? '' : 's'} will be written; skipped and conflicting rows are not applied.`}
        </p>

        <div className="modal__actions">
          <button
            type="button"
            className="button button--ghost"
            onClick={onCancel}
            autoFocus
          >
            Cancel
          </button>
          <button
            type="button"
            className="button button--primary"
            onClick={onConfirm}
          >
            Yes, apply import
          </button>
        </div>
      </div>
    </div>
  )
}
