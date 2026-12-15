import { formatBytes } from './importRows'

export const MAX_FILE_BYTES = 64 * 1024 * 1024

const ALLOWED_CSV_MIME_TYPES = new Set([
  'text/csv',
  'text/plain',
  'text/comma-separated-values',
  'text/x-csv',
  'application/csv',
  'application/x-csv',
  'application/vnd.ms-excel',
])

export function validateSelectedCsvFile(file: File): string | null {
  if (!file.name.toLowerCase().endsWith('.csv')) {
    return 'Please choose a file with a .csv extension.'
  }

  const contentType = file.type.split(';')[0]?.trim().toLowerCase() ?? ''

  if (contentType !== '' && !ALLOWED_CSV_MIME_TYPES.has(contentType)) {
    return 'The selected file must be a CSV file (text/csv).'
  }

  if (file.size === 0) {
    return 'The selected CSV file is empty.'
  }

  if (file.size > MAX_FILE_BYTES) {
    return `The selected file is larger than ${formatBytes(MAX_FILE_BYTES)}.`
  }

  return null
}
