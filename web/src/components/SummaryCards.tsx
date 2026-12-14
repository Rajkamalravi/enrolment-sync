import { IMPORT_ACTIONS, type ActionCounts } from '../types/import'
import {
  ACTION_DESCRIPTIONS,
  actionLabel,
  formatNumber,
} from '../utils/importRows'

interface SummaryCardsProps {
  counts: ActionCounts
  totalRows: number
}

export function SummaryCards({ counts, totalRows }: SummaryCardsProps) {
  return (
    <div className="summary-grid" aria-label="Import row counts">
      <article className="summary-card summary-card--total">
        <span className="summary-card__label">Total rows</span>
        <strong className="summary-card__value">{formatNumber(totalRows)}</strong>
        <span className="summary-card__hint">Rows read from the CSV</span>
      </article>

      {IMPORT_ACTIONS.map((action) => (
        <article
          key={action}
          className={`summary-card summary-card--${action}`}
          title={ACTION_DESCRIPTIONS[action]}
        >
          <span className="summary-card__label">{actionLabel(action)}</span>
          <strong className="summary-card__value">
            {formatNumber(counts[action])}
          </strong>
          <span className="summary-card__hint">{ACTION_DESCRIPTIONS[action]}</span>
        </article>
      ))}
    </div>
  )
}

