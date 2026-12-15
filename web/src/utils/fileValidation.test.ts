import { describe, expect, it } from 'vitest'
import { validateSelectedCsvFile } from './fileValidation'

function makeFile(
  content: string,
  name = 'enrolments.csv',
  type = 'text/csv',
): File {
  return new File([content], name, { type })
}

describe('validateSelectedCsvFile', () => {
  it('accepts a CSV file with a CSV content type', () => {
    expect(validateSelectedCsvFile(makeFile('email\r\n'))).toBeNull()
    expect(
      validateSelectedCsvFile(
        makeFile('email\r\n', 'enrolments.csv', 'text/csv; charset=utf-8'),
      ),
    ).toBeNull()
  })

  it('rejects a file with a non-CSV content type even with a .csv name', () => {
    expect(
      validateSelectedCsvFile(
        makeFile('%PDF-1.4', 'enrolments.csv', 'application/pdf'),
      ),
    ).toBe('The selected file must be a CSV file (text/csv).')
  })

  it('rejects files without a .csv extension', () => {
    expect(
      validateSelectedCsvFile(makeFile('email\r\n', 'enrolments.txt')),
    ).toBe('Please choose a file with a .csv extension.')
  })

  it('rejects empty and oversized files', () => {
    expect(validateSelectedCsvFile(makeFile(''))).toBe(
      'The selected CSV file is empty.',
    )

    const oversized = makeFile('a')
    Object.defineProperty(oversized, 'size', {
      value: 64 * 1024 * 1024 + 1,
    })

    expect(validateSelectedCsvFile(oversized)).toBe(
      'The selected file is larger than 64 MB.',
    )
  })
})
