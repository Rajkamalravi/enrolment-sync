import { useEffect, useMemo, useRef, useState } from 'react'
import { ConfirmDialog } from '../components/ConfirmDialog'
import { ErrorBanner } from '../components/ErrorBanner'
import { FileDropzone } from '../components/FileDropzone'
import { Pagination } from '../components/Pagination'
import { PreviewFilters } from '../components/PreviewFilters'
import { PreviewTable } from '../components/PreviewTable'
import { Stepper } from '../components/Stepper'
import { SummaryCards } from '../components/SummaryCards'
import {
  ApiError,
  applyImport,
  fetchHealth,
  isAbortError,
  previewImport,
  toApiError,
} from '../services/api'
import {
  DEFAULT_FILTERS,
  type ImportRow,
  type PreviewResponse,
  type ApplyResponse,
  type RowFilters,
} from '../types/import'
import { validateSelectedCsvFile } from '../utils/fileValidation'
import {
  countActions,
  downloadTextFile,
  filterRows,
  formatDateTime,
  formatNumber,
  isRejectRow,
  paginateRows,
  pluralise,
  rejectsCsv,
} from '../utils/importRows'

type Phase = 'idle' | 'previewing' | 'previewed' | 'applying' | 'applied'
type ApiStatus = 'checking' | 'online' | 'offline'

const REQUIRED_COLUMNS = [
  'email',
  'first_name',
  'last_name',
  'course_code',
  'role',
  'starts_at',
  'ends_at',
  'status',
  'source_updated_at',
] as const

const EMPTY_ROWS: readonly ImportRow[] = []

function BrandMark() {
  return (
    <svg
      viewBox="0 0 32 32"
      width="24"
      height="24"
      fill="none"
      stroke="currentColor"
      strokeWidth="2"
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden="true"
    >
      <path d="M6 8.5 16 4l10 4.5v15L16 28 6 23.5z" />
      <path d="m6 8.5 10 4.5 10-4.5" />
      <path d="M16 13v15" />
    </svg>
  )
}

function ApiStatusPill({ status }: { status: ApiStatus }) {
  const label =
    status === 'online'
      ? 'API connected'
      : status === 'offline'
        ? 'API offline'
        : 'Checking API'

  const title =
    status === 'online'
      ? 'The backend health endpoint responded successfully.'
      : status === 'offline'
        ? 'The backend health endpoint could not be reached.'
        : 'Checking the backend health endpoint.'

  return (
    <div className={`api-status api-status--${status}`} title={title}>
      <span className="api-status__dot" aria-hidden="true" />
      {label}
    </div>
  )
}

export function ImportPage() {
  const [phase, setPhase] = useState<Phase>('idle')
  const [file, setFile] = useState<File | null>(null)
  const [preview, setPreview] = useState<PreviewResponse | null>(null)
  const [result, setResult] = useState<ApplyResponse | null>(null)
  const [error, setError] = useState<ApiError | null>(null)
  const [filters, setFilters] = useState<RowFilters>(DEFAULT_FILTERS)
  const [page, setPage] = useState(1)
  const [pageSize, setPageSize] = useState(25)
  const [confirmOpen, setConfirmOpen] = useState(false)
  const [apiStatus, setApiStatus] = useState<ApiStatus>('checking')
  const [tokenCopied, setTokenCopied] = useState(false)

  const previewAbortRef = useRef<AbortController | null>(null)
  const applyAbortRef = useRef<AbortController | null>(null)
  const copyResetRef = useRef<number | null>(null)

  useEffect(() => {
    const controller = new AbortController()

    fetchHealth(controller.signal)
      .then(() => setApiStatus('online'))
      .catch((healthError: unknown) => {
        if (!isAbortError(healthError)) {
          setApiStatus('offline')
        }
      })

    return () => controller.abort()
  }, [])

  useEffect(
    () => () => {
      previewAbortRef.current?.abort()
      applyAbortRef.current?.abort()

      if (copyResetRef.current !== null) {
        window.clearTimeout(copyResetRef.current)
      }
    },
    [],
  )

  const isPreviewing = phase === 'previewing'
  const isApplying = phase === 'applying'
  const isApplied = phase === 'applied' && result !== null

  const activeRows = useMemo<readonly ImportRow[]>(
    () => result?.rows ?? preview?.rows ?? EMPTY_ROWS,
    [result, preview],
  )

  const counts = useMemo(() => countActions(activeRows), [activeRows])

  const filteredRows = useMemo(
    () => filterRows(activeRows, filters),
    [activeRows, filters],
  )

  const pagination = useMemo(
    () => paginateRows(filteredRows, page, pageSize),
    [filteredRows, page, pageSize],
  )

  const rejectCount = useMemo(
    () => activeRows.filter(isRejectRow).length,
    [activeRows],
  )

  const currentStep = isApplied ? 3 : preview ? 2 : isPreviewing ? 1 : 0

  function resetImport() {
    previewAbortRef.current?.abort()
    applyAbortRef.current?.abort()
    previewAbortRef.current = null
    applyAbortRef.current = null

    setPhase('idle')
    setFile(null)
    setPreview(null)
    setResult(null)
    setError(null)
    setFilters(DEFAULT_FILTERS)
    setPage(1)
    setConfirmOpen(false)
    setTokenCopied(false)
  }

  function handleFileSelected(selectedFile: File) {
    const validationError = validateSelectedCsvFile(selectedFile)

    if (validationError !== null) {
      setError(new ApiError(validationError))
      return
    }

    previewAbortRef.current?.abort()
    applyAbortRef.current?.abort()
    previewAbortRef.current = null
    applyAbortRef.current = null

    setFile(selectedFile)
    setPreview(null)
    setResult(null)
    setError(null)
    setFilters(DEFAULT_FILTERS)
    setPage(1)
    setPhase('idle')
    setConfirmOpen(false)
    setTokenCopied(false)
  }

  async function handlePreview() {
    if (file === null || isPreviewing || isApplying) {
      return
    }

    previewAbortRef.current?.abort()

    const controller = new AbortController()
    previewAbortRef.current = controller

    setError(null)
    setPreview(null)
    setResult(null)
    setFilters(DEFAULT_FILTERS)
    setPage(1)
    setPhase('previewing')
    setTokenCopied(false)

    try {
      const response = await previewImport(file, controller.signal)

      setPreview(response)
      setPhase('previewed')
    } catch (previewError) {
      if (isAbortError(previewError)) {
        return
      }

      setError(toApiError(previewError))
      setPhase('idle')
    } finally {
      if (previewAbortRef.current === controller) {
        previewAbortRef.current = null
      }
    }
  }

  async function handleCopyToken(token: string) {
    try {
      if (navigator.clipboard?.writeText) {
        await navigator.clipboard.writeText(token)
      } else {
        const textarea = document.createElement('textarea')
        textarea.value = token
        textarea.setAttribute('readonly', '')
        textarea.style.position = 'fixed'
        textarea.style.opacity = '0'
        document.body.appendChild(textarea)
        textarea.select()

        const copied = document.execCommand('copy')
        textarea.remove()

        if (!copied) {
          throw new Error('Copy command failed.')
        }
      }

      setTokenCopied(true)

      if (copyResetRef.current !== null) {
        window.clearTimeout(copyResetRef.current)
      }

      copyResetRef.current = window.setTimeout(() => {
        setTokenCopied(false)
        copyResetRef.current = null
      }, 2000)
    } catch {
      setError(
        new ApiError(
          'Could not copy the preview token. Select the text and copy it manually.',
        ),
      )
    }
  }

  async function handleApply() {
    if (preview === null || isApplying) {
      return
    }

    setConfirmOpen(false)
    applyAbortRef.current?.abort()

    const controller = new AbortController()
    applyAbortRef.current = controller

    setError(null)
    setPhase('applying')

    try {
      const response = await applyImport(preview.token, controller.signal)

      setResult(response)
      setFilters(DEFAULT_FILTERS)
      setPage(1)
      setPhase('applied')
    } catch (applyError) {
      if (isAbortError(applyError)) {
        return
      }

      setError(toApiError(applyError))
      setPhase('previewed')
    } finally {
      if (applyAbortRef.current === controller) {
        applyAbortRef.current = null
      }
    }
  }

  function handleFiltersChange(nextFilters: RowFilters) {
    setFilters(nextFilters)
    setPage(1)
  }

  function handlePageSizeChange(nextPageSize: number) {
    setPageSize(nextPageSize)
    setPage(1)
  }

  function handleDownloadRejects() {
    if (rejectCount === 0) {
      return
    }

    downloadTextFile('rejects.csv', rejectsCsv(activeRows))
  }

  return (
    <div className="app-shell">
      <header className="app-header">
        <div className="brand">
          <span className="brand__mark" aria-hidden="true">
            <BrandMark />
          </span>
          <div>
            <h1>Enrolment Sync</h1>
            <p>SIS CSV import console</p>
          </div>
        </div>
        <ApiStatusPill status={apiStatus} />
      </header>

      <main>
        <section className="hero" aria-labelledby="page-title">
          <div>
            <p className="eyebrow">Import workflow</p>
            <h2 id="page-title">Upload, preview, then apply — safely.</h2>
            <p className="hero__copy">
              Validate SIS enrolment exports, review every row classification,
              and apply changes in one transaction. Previewing never changes
              enrolment data.
            </p>
          </div>
          <aside className="hero__note">
            <strong>Safe by default</strong>
            <span>
              Rows are checked for missing fields, bad dates, duplicates and
              role conflicts before anything is written.
            </span>
          </aside>
        </section>

        <Stepper currentStep={currentStep} />

        {error !== null ? (
          <ErrorBanner error={error} onDismiss={() => setError(null)} />
        ) : null}

        {!isApplied ? (
          <section className="panel" aria-labelledby="upload-heading">
            <div className="panel-header">
              <div>
                <h2 id="upload-heading">1. Choose a CSV</h2>
                <p>
                  Drop an SIS export or browse for a file. The header row must
                  contain the required columns.
                </p>
              </div>
              {preview !== null ? (
                <span className="panel-chip">Preview loaded</span>
              ) : null}
            </div>

            <FileDropzone
              file={file}
              disabled={isPreviewing || isApplying}
              onFileSelected={handleFileSelected}
            />

            <div className="upload-actions">
              <button
                type="button"
                className="button button--primary"
                onClick={handlePreview}
                disabled={file === null || isPreviewing || isApplying}
              >
                {isPreviewing ? (
                  <>
                    <span className="spinner" aria-hidden="true" />
                    Parsing CSV…
                  </>
                ) : preview !== null ? (
                  'Refresh preview'
                ) : (
                  'Preview import'
                )}
              </button>

              {file !== null ? (
                <button
                  type="button"
                  className="button button--ghost"
                  onClick={resetImport}
                  disabled={isPreviewing || isApplying}
                >
                  Clear
                </button>
              ) : null}
            </div>

            <div className="column-hint">
              <span>Required columns</span>
              <ul>
                {REQUIRED_COLUMNS.map((column) => (
                  <li key={column}>
                    <code>{column}</code>
                  </li>
                ))}
              </ul>
            </div>
          </section>
        ) : null}

        {isPreviewing ? (
          <section className="panel loading-panel" role="status" aria-live="polite">
            <span className="spinner spinner--large" aria-hidden="true" />
            <div>
              <h2>Building preview…</h2>
              <p>
                Reading the CSV, validating rows and comparing them with the
                database. Nothing is being written.
              </p>
            </div>
          </section>
        ) : null}

        {preview !== null && !isApplied ? (
          <section className="panel" aria-labelledby="preview-heading">
            <div className="panel-header">
              <div>
                <h2 id="preview-heading">2. Review preview</h2>
                <p>
                  No database changes have been made yet. Review the
                  classifications before applying.
                </p>
              </div>
              <div className="preview-meta">
                <span className="preview-meta__label">Preview token</span>
                <button
                  type="button"
                  className="preview-meta__token"
                  onClick={() => void handleCopyToken(preview.token)}
                  title="Hover to reveal the full token. Click to copy."
                  aria-label={`Preview token: ${preview.token}. Click to copy.`}
                >
                  {preview.token}
                </button>
                <span className="preview-meta__expiry" aria-live="polite">
                  {tokenCopied
                    ? 'Copied to clipboard'
                    : `Expires ${formatDateTime(preview.expires_at)}`}
                </span>
              </div>
            </div>

            <SummaryCards counts={counts} totalRows={activeRows.length} />

            <div className="apply-callout">
              <div>
                <h3>Ready to apply?</h3>
                <p>
                  Applying writes create and update rows to PostgreSQL in a
                  single transaction. Skipped and conflicting rows are not
                  applied.
                </p>
              </div>
              <button
                type="button"
                className="button button--primary"
                onClick={() => setConfirmOpen(true)}
                disabled={isApplying || activeRows.length === 0}
              >
                {isApplying ? (
                  <>
                    <span className="spinner" aria-hidden="true" />
                    Applying…
                  </>
                ) : (
                  'Apply import'
                )}
              </button>
            </div>

            <PreviewFilters
              filters={filters}
              resultCount={filteredRows.length}
              totalCount={activeRows.length}
              onFiltersChange={handleFiltersChange}
            />

            <PreviewTable rows={pagination.items} />

            <Pagination
              page={pagination.page}
              pageCount={pagination.pageCount}
              total={pagination.total}
              start={pagination.start}
              end={pagination.end}
              pageSize={pageSize}
              onPageChange={setPage}
              onPageSizeChange={handlePageSizeChange}
            />
          </section>
        ) : null}

        {isApplied && result !== null ? (
          <>
            <section className="panel result-panel" aria-labelledby="result-heading">
              <div className="result-banner">
                <span className="result-banner__icon" aria-hidden="true">
                  ✓
                </span>
                <div>
                  <h2 id="result-heading">Import applied successfully</h2>
                  <p>
                    {pluralise(counts.create, 'row')} created and{' '}
                    {pluralise(counts.update, 'row')} updated.{' '}
                    {pluralise(counts.skip + counts.conflict, 'row')} skipped or
                    conflicted and were not applied.
                  </p>
                </div>
              </div>

              <SummaryCards counts={counts} totalRows={activeRows.length} />

              <div className="result-actions">
                <button
                  type="button"
                  className="button button--secondary"
                  onClick={handleDownloadRejects}
                  disabled={rejectCount === 0}
                >
                  Download rejects.csv
                  {rejectCount > 0 ? ` (${formatNumber(rejectCount)})` : ''}
                </button>
                <button
                  type="button"
                  className="button button--primary"
                  onClick={resetImport}
                >
                  Start new import
                </button>
              </div>
            </section>

            <section className="panel" aria-labelledby="applied-rows-heading">
              <div className="panel-header">
                <div>
                  <h2 id="applied-rows-heading">Applied rows</h2>
                  <p>
                    The same classifications returned by the apply operation.
                    Filter and page through the full result set.
                  </p>
                </div>
              </div>

              <PreviewFilters
                filters={filters}
                resultCount={filteredRows.length}
                totalCount={activeRows.length}
                onFiltersChange={handleFiltersChange}
              />

              <PreviewTable rows={pagination.items} />

              <Pagination
                page={pagination.page}
                pageCount={pagination.pageCount}
                total={pagination.total}
                start={pagination.start}
                end={pagination.end}
                pageSize={pageSize}
                onPageChange={setPage}
                onPageSizeChange={handlePageSizeChange}
              />
            </section>
          </>
        ) : null}
      </main>

      <footer className="app-footer">
        <span>Enrolment Sync</span>
        <span>CSV → Validate → Diff → Apply</span>
      </footer>

      {confirmOpen && preview !== null ? (
        <ConfirmDialog
          counts={counts}
          totalRows={activeRows.length}
          onCancel={() => setConfirmOpen(false)}
          onConfirm={handleApply}
        />
      ) : null}
    </div>
  )
}
