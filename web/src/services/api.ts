import type {
  ApplyResponse,
  HealthResponse,
  ImportRow,
  PreviewResponse,
} from '../types/import'

const configuredBaseUrl = import.meta.env.VITE_API_BASE_URL

/**
 * Base URL for the enrolment sync HTTP API. The default works with the
 * Vite development proxy and with a same-origin production deployment.
 */
export const API_BASE_URL = (
  configuredBaseUrl && configuredBaseUrl.trim() !== ''
    ? configuredBaseUrl.trim()
    : '/api'
).replace(/\/+$/, '')


interface ApiErrorOptions {
  status?: number
  line?: number
}

export class ApiError extends Error {
  readonly status: number | null
  readonly line: number | null

  constructor(message: string, options: ApiErrorOptions = {}) {
    super(message)
    this.name = 'ApiError'
    this.status = options.status ?? null
    this.line = options.line ?? null
  }
}

export function isAbortError(error: unknown): boolean {
  return error instanceof DOMException && error.name === 'AbortError'
}

export function toApiError(error: unknown): ApiError {
  if (error instanceof ApiError) {
    return error
  }

  if (error instanceof Error) {
    return new ApiError(error.message)
  }

  return new ApiError('An unexpected error occurred.')
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null
}

function readLineNumber(value: unknown): number | null {
  if (typeof value === 'number' && Number.isFinite(value)) {
    return value
  }

  if (typeof value === 'string' && value.trim() !== '') {
    const parsed = Number(value)
    return Number.isFinite(parsed) ? parsed : null
  }

  return null
}

function describeErrorBody(
  body: unknown,
  status: number,
): { message: string; line: number | null } {
  if (isRecord(body)) {
    const title = typeof body.error === 'string' ? body.error : null
    const detail = typeof body.message === 'string' ? body.message : null
    const line = readLineNumber(body.line)

    const message = [title, detail]
      .filter((part): part is string => Boolean(part && part.trim() !== ''))
      .join(' ')

    return {
      message: message || `The API request failed with status ${status}.`,
      line,
    }
  }

  if (typeof body === 'string' && body.trim() !== '') {
    return { message: body.trim(), line: null }
  }

  return {
    message: `The API request failed with status ${status}.`,
    line: null,
  }
}

async function readResponseBody(response: Response): Promise<unknown> {
  const text = await response.text()

  if (text.trim() === '') {
    return null
  }

  try {
    return JSON.parse(text) as unknown
  } catch {
    return text
  }
}

async function request(path: string, init: RequestInit): Promise<unknown> {
  let response: Response

  try {
    response = await fetch(`${API_BASE_URL}${path}`, init)
  } catch (error) {
    if (isAbortError(error)) {
      throw error
    }

    throw new ApiError(
      'Could not reach the API. Check that the backend is running and try again.',
    )
  }

  const body = await readResponseBody(response)

  if (!response.ok) {
    const { message, line } = describeErrorBody(body, response.status)
    throw new ApiError(message, { status: response.status, line: line ?? undefined })
  }

  return body
}

function parseSourceRow(value: unknown): Record<string, string> {
  if (!isRecord(value)) {
    return {}
  }

  const source: Record<string, string> = {}

  for (const [key, cell] of Object.entries(value)) {
    source[key] = typeof cell === 'string' ? cell : String(cell ?? '')
  }

  return source
}

function parseRow(value: unknown): ImportRow {
  if (!isRecord(value)) {
    throw new ApiError('The API returned an invalid import row.')
  }

  if (
    typeof value.line !== 'number' ||
    typeof value.action !== 'string' ||
    typeof value.reason !== 'string'
  ) {
    throw new ApiError('The API returned an import row with missing fields.')
  }

  return {
    line: value.line,
    action: value.action,
    reason: value.reason,
    message: typeof value.message === 'string' ? value.message : '',
    source: parseSourceRow(value.source),
  }
}

function parseRows(value: unknown): ImportRow[] {
  if (!Array.isArray(value)) {
    throw new ApiError('The API response did not include import rows.')
  }

  return value.map(parseRow)
}

export async function previewImport(
  file: File,
  signal?: AbortSignal,
): Promise<PreviewResponse> {
  const formData = new FormData()
  formData.append('file', file)

  const body = await request('/imports/preview', {
    method: 'POST',
    body: formData,
    signal,
  })

  if (!isRecord(body) || typeof body.token !== 'string') {
    throw new ApiError('The API returned an unexpected preview response.')
  }

  return {
    token: body.token,
    expires_at: typeof body.expires_at === 'string' ? body.expires_at : '',
    rows: parseRows(body.rows),
  }
}

export async function applyImport(
  token: string,
  signal?: AbortSignal,
): Promise<ApplyResponse> {
  const body = await request(
    `/imports/${encodeURIComponent(token)}/apply`,
    {
      method: 'POST',
      signal,
    },
  )

  if (!isRecord(body) || typeof body.token !== 'string') {
    throw new ApiError('The API returned an unexpected apply response.')
  }

  return {
    token: body.token,
    status: typeof body.status === 'string' ? body.status : 'applied',
    rows: parseRows(body.rows),
  }
}

export async function fetchHealth(signal?: AbortSignal): Promise<HealthResponse> {
  const body = await request('/health', { signal })

  if (!isRecord(body) || typeof body.status !== 'string') {
    throw new ApiError('The API returned an unexpected health response.')
  }

  return {
    status: body.status,
    database: typeof body.database === 'string' ? body.database : 'unknown',
  }
}
