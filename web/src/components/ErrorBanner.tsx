import type { ApiError } from '../services/api'

interface ErrorBannerProps {
  error: ApiError
  onDismiss: () => void
}

export function ErrorBanner({ error, onDismiss }: ErrorBannerProps) {
  return (
    <div className="error-banner" role="alert">
      <span className="error-banner__icon" aria-hidden="true">
        !
      </span>
      <div className="error-banner__content">
        <h2>Something went wrong</h2>
        <p>{error.message}</p>
        {error.line !== null ? (
          <p className="error-banner__meta">Data row {error.line}</p>
        ) : null}
      </div>
      <button
        type="button"
        className="button button--ghost button--small"
        onClick={onDismiss}
      >
        Dismiss
      </button>
    </div>
  )
}
