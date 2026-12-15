import { useRef, useState, type DragEvent, type KeyboardEvent } from 'react'
import { formatBytes } from '../utils/importRows'

interface FileDropzoneProps {
  file: File | null
  disabled?: boolean
  onFileSelected: (file: File) => void
}

function UploadIcon() {
  return (
    <svg
      viewBox="0 0 24 24"
      width="24"
      height="24"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.8"
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden="true"
    >
      <path d="M12 16V4" />
      <path d="m7 9 5-5 5 5" />
      <path d="M20 16v2a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-2" />
    </svg>
  )
}

export function FileDropzone({
  file,
  disabled = false,
  onFileSelected,
}: FileDropzoneProps) {
  const inputRef = useRef<HTMLInputElement>(null)
  const [isDragging, setIsDragging] = useState(false)

  function openFilePicker() {
    if (!disabled) {
      inputRef.current?.click()
    }
  }

  function handleKeyDown(event: KeyboardEvent<HTMLDivElement>) {
    if (event.key === 'Enter' || event.key === ' ') {
      event.preventDefault()
      openFilePicker()
    }
  }

  function handleDragOver(event: DragEvent<HTMLDivElement>) {
    event.preventDefault()

    if (!disabled) {
      setIsDragging(true)
    }
  }

  function handleDragLeave(event: DragEvent<HTMLDivElement>) {
    event.preventDefault()
    setIsDragging(false)
  }

  function handleDrop(event: DragEvent<HTMLDivElement>) {
    event.preventDefault()
    setIsDragging(false)

    if (disabled) {
      return
    }

    const droppedFile = event.dataTransfer.files.item(0)

    if (droppedFile) {
      onFileSelected(droppedFile)
    }
  }

  return (
    <div
      className={[
        'dropzone',
        isDragging ? 'is-dragging' : '',
        file ? 'has-file' : '',
        disabled ? 'is-disabled' : '',
      ]
        .filter(Boolean)
        .join(' ')}
      role="button"
      tabIndex={disabled ? -1 : 0}
      aria-disabled={disabled}
      aria-label={file ? 'Choose a different CSV file' : 'Choose a CSV file'}
      onClick={openFilePicker}
      onKeyDown={handleKeyDown}
      onDragOver={handleDragOver}
      onDragEnter={handleDragOver}
      onDragLeave={handleDragLeave}
      onDrop={handleDrop}
    >
      <input
        ref={inputRef}
        className="dropzone__input"
        type="file"
        accept=".csv,text/csv,application/csv,application/vnd.ms-excel,text/plain"
        disabled={disabled}
        onChange={(event) => {
          const selectedFile = event.target.files?.item(0)

          if (selectedFile) {
            onFileSelected(selectedFile)
          }

          // Allow the same file to be selected again after a reset.
          event.target.value = ''
        }}
      />

      <span className="dropzone__icon" aria-hidden="true">
        <UploadIcon />
      </span>

      <span className="dropzone__text">
        <strong>{file ? file.name : 'Drop your CSV file here'}</strong>
        <span>
          {file
            ? `${formatBytes(file.size)} selected — click to choose another file`
            : 'or click to browse. CSV files only.'}
        </span>
      </span>

      {file ? <span className="dropzone__pill">CSV ready</span> : null}
    </div>
  )
}
