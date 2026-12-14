import { describe, expect, it } from 'vitest'
import type { ImportRow } from '../types/import'
import {
  actionLabel,
  countActions,
  filterRows,
  formatBytes,
  paginateRows,
  reasonLabel,
  rejectsCsv,
} from './importRows'

const rows: ImportRow[] = [
  { line: 1, action: 'create', reason: 'ok', message: 'New enrolment.' },
  { line: 2, action: 'update', reason: 'ok', message: 'Existing enrolment.' },
  { line: 3, action: 'unchanged', reason: 'ok', message: 'Already matches.' },
  {
    line: 4,
    action: 'skip',
    reason: 'invalid_email',
    message: 'Invalid email address.',
  },
  {
    line: 5,
    action: 'conflict',
    reason: 'role_conflict_in_file',
    message: 'Conflicting roles.',
  },
  {
    line: 6,
    action: 'skip',
    reason: 'missing_field',
    message: 'Required field "last_name" is empty.',
  },
]

describe('countActions', () => {
  it('counts every known action and ignores unknown actions', () => {
    const counts = countActions([
      ...rows,
      { line: 7, action: 'future-action', reason: 'ok', message: '' },
    ])

    expect(counts).toEqual({
      create: 1,
      update: 1,
      unchanged: 1,
      skip: 2,
      conflict: 1,
    })
  })
})

describe('filterRows', () => {
  it('filters by action and reason together', () => {
    const result = filterRows(rows, {
      action: 'skip',
      reason: 'missing_field',
      query: '',
    })

    expect(result.map((row) => row.line)).toEqual([6])
  })

  it('searches line numbers, labels and messages case-insensitively', () => {
    expect(
      filterRows(rows, { action: 'all', reason: 'all', query: 'ROLE CONFLICT' }),
    ).toHaveLength(1)

    expect(
      filterRows(rows, { action: 'all', reason: 'all', query: '3' }).map(
        (row) => row.line,
      ),
    ).toEqual([3])

    expect(
      filterRows(rows, { action: 'all', reason: 'all', query: 'invalid email' }),
    ).toHaveLength(1)
  })

  it('returns every row for the default filters', () => {
    expect(
      filterRows(rows, { action: 'all', reason: 'all', query: '   ' }),
    ).toHaveLength(rows.length)
  })
})

describe('paginateRows', () => {
  it('returns the requested page and a display range', () => {
    const page = paginateRows(rows, 2, 2)

    expect(page.items.map((row) => row.line)).toEqual([3, 4])
    expect(page.page).toBe(2)
    expect(page.pageCount).toBe(3)
    expect(page.total).toBe(6)
    expect(page.start).toBe(3)
    expect(page.end).toBe(4)
  })

  it('clamps out-of-range pages', () => {
    expect(paginateRows(rows, 99, 2).page).toBe(3)
    expect(paginateRows(rows, -4, 2).page).toBe(1)
  })

  it('handles an empty result set', () => {
    const page = paginateRows([], 1, 25)

    expect(page.items).toEqual([])
    expect(page.pageCount).toBe(1)
    expect(page.start).toBe(0)
    expect(page.end).toBe(0)
  })
})

describe('rejectsCsv', () => {
  it('exports only skipped and conflicting rows with a BOM and CRLF', () => {
    const csv = rejectsCsv(rows)
    const lines = csv.replace(/^\uFEFF/, '').split('\r\n')

    expect(csv.startsWith('\uFEFF')).toBe(true)
    expect(lines[0]).toBe('line,action,reason,message')
    expect(lines).toHaveLength(5)
    expect(lines[1]).toContain('4,skip,invalid_email')
    expect(lines[2]).toContain('5,conflict,role_conflict_in_file')
    expect(lines[3]).toContain('6,skip,missing_field')
  })

  it('escapes commas, quotes and line breaks', () => {
    const csv = rejectsCsv([
      {
        line: 1,
        action: 'skip',
        reason: 'bad_date',
        message: 'Bad value, with "quotes"\nand a newline.',
      },
    ])

    expect(csv).toContain(
      '1,skip,bad_date,"Bad value, with ""quotes""\nand a newline."',
    )
  })
})

describe('labels and formatting', () => {
  it('returns readable action and reason labels', () => {
    expect(actionLabel('create')).toBe('Create')
    expect(actionLabel('custom')).toBe('custom')
    expect(reasonLabel('stale_source')).toBe('Stale source')
    expect(reasonLabel('custom_reason')).toBe('custom_reason')
  })

  it('formats byte sizes', () => {
    expect(formatBytes(0)).toBe('0 B')
    expect(formatBytes(1024)).toBe('1.0 KB')
    expect(formatBytes(5 * 1024 * 1024)).toBe('5.0 MB')
  })
})
