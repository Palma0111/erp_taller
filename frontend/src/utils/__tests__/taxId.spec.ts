import { describe, expect, it } from 'vitest'
import { formatNit, formatNrc } from '../taxId'

describe('formatNit', () => {
  it.each([
    ['06141234561023', '0614-123456-102-3'],
    ['012345678', '01234567-8'],
    ['123', '123'],
    [null, null],
    ['', null],
  ])('%s → %s', (value, expected) => {
    expect(formatNit(value)).toBe(expected)
  })
})

describe('formatNrc', () => {
  it.each([
    ['1234567', '123456-7'],
    ['12', '1-2'],
    ['12345678', '1234567-8'],
    ['1', '1'],
    [null, null],
  ])('%s → %s', (value, expected) => {
    expect(formatNrc(value)).toBe(expected)
  })
})
