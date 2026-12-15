import {
  isImportAction,
  type ActionCounts,
  type ImportAction,
  type ImportRow,
  type RowFilters,
} from '../types/import'

const ACTION_LABELS: Record<ImportAction, string> = {
  create: 'Create',
  update: 'Update',
  unchanged: 'Unchanged',
  skip: 'Skip',
  conflict: 'Conflict',
}

const REASON_LABELS: Record<string, string> = {
  ok: 'OK',
  invalid_email: 'Invalid email',
  missing_field: 'Missing field',
  bad_date: 'Bad date',
  ends_before_start: 'Ends before start',
  role_conflict_in_file: 'Role conflict in file',
  stale_source: 'Stale source',
  duplicate_in_file: 'Duplicate in file',
}

export const ACTION_DESCRIPTIONS: Record<ImportAction, string> = {
  create: 'Will be inserted',
  update: 'Will be updated',
  unchanged: 'Already match stored data',
  skip: 'Not applied',
  conflict: 'Role conflicts in file',
}

export function actionLabel(action: string): string {
  return isImportAction(action) ? ACTION_LABELS[action] : action
}

export function reasonLabel(reason: string): string {
  return REASON_LABELS[reason] ?? reason
}

export function isRejectRow(row: ImportRow): boolean {
  return row.action === 'skip' || row.action === 'conflict'
}

export function emptyActionCounts(): ActionCounts {
  return {
    create: 0,
    update: 0,
    unchanged: 0,
    skip: 0,
    conflict: 0,
  }
}

export function countActions(rows: readonly ImportRow[]): ActionCounts {
  const counts = emptyActionCounts()

  for (const row of rows) {
    if (isImportAction(row.action)) {
      counts[row.action] += 1
    }
  }

  return counts
}

export function filterRows(
  rows: readonly ImportRow[],
  filters: RowFilters,
): ImportRow[] {
  const query = filters.query.trim().toLowerCase()

  return rows.filter((row) => {
    if (filters.action !== 'all' && row.action !== filters.action) {
      return false
    }

    if (filters.reason !== 'all' && row.reason !== filters.reason) {
      return false
    }

    if (query === '') {
      return true
    }

    const searchable = [
      String(row.line),
      row.action,
      actionLabel(row.action),
      row.reason,
      reasonLabel(row.reason),
      row.message,
      ...Object.values(row.source ?? {}),
    ]
      .join(' ')
      .toLowerCase()

    return searchable.includes(query)
  })
}

export interface PaginatedRows {
  items: ImportRow[]
  page: number
  pageCount: number
  total: number
  start: number
  end: number
}

export function paginateRows(
  rows: readonly ImportRow[],
  page: number,
  pageSize: number,
): PaginatedRows {
  const total = rows.length
  const pageCount = Math.max(1, Math.ceil(total / pageSize))
  const safePage = Math.min(Math.max(1, Math.trunc(page)), pageCount)
  const startIndex = (safePage - 1) * pageSize
  const items = rows.slice(startIndex, startIndex + pageSize)

  return {
    items,
    page: safePage,
    pageCount,
    total,
    start: total === 0 ? 0 : startIndex + 1,
    end: Math.min(startIndex + pageSize, total),
  }
}

function escapeCsvValue(value: string | number): string {
  const text = String(value)

  if (/[",\r\n]/.test(text)) {
    return `"${text.replaceAll('"', '""')}"`
  }

  return text
}

export function rejectsCsv(rows: readonly ImportRow[]): string {
  const sourceColumns: string[] = []

  for (const row of rows) {
    for (const column of Object.keys(row.source ?? {})) {
      if (!sourceColumns.includes(column)) {
        sourceColumns.push(column)
      }
    }
  }

  const header = ['line', 'action', 'reason', 'message', ...sourceColumns]
  const records = rows
    .filter(isRejectRow)
    .map((row) => [
      row.line,
      row.action,
      row.reason,
      row.message,
      ...sourceColumns.map((column) => row.source?.[column] ?? ''),
    ])

  const lines = [header, ...records].map((record) =>
    record.map(escapeCsvValue).join(','),
  )

  return `\uFEFF${lines.join('\r\n')}\r\n`
}

export function downloadTextFile(
  filename: string,
  content: string,
  mimeType = 'text/csv;charset=utf-8',
): void {
  const blob = new Blob([content], { type: mimeType })
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')

  link.href = url
  link.download = filename
  link.style.display = 'none'

  document.body.appendChild(link)
  link.click()
  link.remove()

  window.setTimeout(() => URL.revokeObjectURL(url), 0)
}

export function formatNumber(value: number): string {
  return new Intl.NumberFormat().format(value)
}

export function formatBytes(bytes: number): string {
  if (!Number.isFinite(bytes) || bytes < 0) {
    return 'Unknown size'
  }

  if (bytes < 1024) {
    return `${bytes} B`
  }

  const units = ['KB', 'MB', 'GB']
  let value = bytes / 1024
  let unitIndex = 0

  while (value >= 1024 && unitIndex < units.length - 1) {
    value /= 1024
    unitIndex += 1
  }

  const digits = value >= 10 ? 0 : 1

  return `${value.toFixed(digits)} ${units[unitIndex]}`
}

export function formatDateTime(value: string): string {
  if (value.trim() === '') {
    return 'Unknown'
  }

  const date = new Date(value)

  if (Number.isNaN(date.getTime())) {
    return value
  }

  return new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(date)
}

export function pluralise(
  count: number,
  singular: string,
  plural = `${singular}s`,
): string {
  return `${formatNumber(count)} ${count === 1 ? singular : plural}`
}

export const PAGE_SIZE_OPTIONS = [10, 25, 50, 100] as const
