import { isImportReason, type ImportRow } from '../types/import'
import { actionLabel, reasonLabel } from '../utils/importRows'

interface PreviewTableProps {
  rows: readonly ImportRow[]
  emptyTitle?: string
  emptyMessage?: string
}

export function PreviewTable({
  rows,
  emptyTitle = 'No rows match these filters',
  emptyMessage = 'Try changing the action, reason or search filter.',
}: PreviewTableProps) {
  if (rows.length === 0) {
    return (
      <div className="empty-state">
        <div className="empty-state__icon" aria-hidden="true">
          ⌕
        </div>
        <h3>{emptyTitle}</h3>
        <p>{emptyMessage}</p>
      </div>
    )
  }

  return (
    <div className="table-wrap">
      <table className="preview-table">
        <caption className="sr-only">
          Import preview rows with action, reason and message
        </caption>
        <thead>
          <tr>
            <th scope="col">Line</th>
            <th scope="col">Action</th>
            <th scope="col">Reason</th>
            <th scope="col">Message</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <tr key={row.line}>
              <td className="cell-line">{row.line}</td>
              <td>
                <span className={`badge badge--${row.action}`}>
                  {actionLabel(row.action)}
                </span>
              </td>
              <td>
                <code
                  className="reason-code"
                  title={isImportReason(row.reason) ? row.reason : undefined}
                >
                  {reasonLabel(row.reason)}
                </code>
              </td>
              <td className="cell-message">{row.message}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}
