export const IMPORT_ACTIONS = [
  'create',
  'update',
  'unchanged',
  'skip',
  'conflict',
] as const

export type ImportAction = (typeof IMPORT_ACTIONS)[number]

export const IMPORT_REASONS = [
  'ok',
  'invalid_email',
  'missing_field',
  'bad_date',
  'ends_before_start',
  'role_conflict_in_file',
  'stale_source',
  'duplicate_in_file',
] as const

export type ImportReason = (typeof IMPORT_REASONS)[number]

export interface ImportRow {
  line: number
  action: string
  reason: string
  message: string
  source: Record<string, string>
}

export interface PreviewResponse {
  token: string
  expires_at: string
  rows: ImportRow[]
}

export interface ApplyResponse {
  token: string
  status: string
  rows: ImportRow[]
}

export interface HealthResponse {
  status: string
  database: string
}

export type ActionCounts = Record<ImportAction, number>

export interface RowFilters {
  action: ImportAction | 'all'
  reason: ImportReason | 'all'
  query: string
}

export const DEFAULT_FILTERS: RowFilters = {
  action: 'all',
  reason: 'all',
  query: '',
}

export function isImportAction(value: string): value is ImportAction {
  return (IMPORT_ACTIONS as readonly string[]).includes(value)
}

export function isImportReason(value: string): value is ImportReason {
  return (IMPORT_REASONS as readonly string[]).includes(value)
}
