import { describe, expect, it } from 'vitest'

import { formatMinor, minorToInput, percent, toMinor } from './money'

describe('money (P2-05, DB-3)', () => {
  it('reads typed amounts into minor units by the exponent, never through floats', () => {
    expect(toMinor('1500', 2)).toBe(150000)
    expect(toMinor('1500.5', 2)).toBe(150050)
    expect(toMinor('1,500.50', 2)).toBe(150050)
    expect(toMinor('1.500,50', 2)).toBe(150050)
    expect(toMinor('0.07', 2)).toBe(7)
    expect(toMinor('19.99', 2)).toBe(1999)
    expect(toMinor('150.000', 0)).toBe(150000)
    expect(toMinor('1 500 000', 0)).toBe(1500000)
    expect(toMinor('', 2)).toBe(0)
    expect(toMinor('-5', 2)).toBeNull()
    expect(toMinor('abc', 2)).toBeNull()
    expect(toMinor('1e3', 2)).toBeNull()
  })

  it('formats minor units in the currency and back for an input', () => {
    expect(formatMinor(150050, 'EUR', 2, 'en')).toBe('€1,500.50')
    expect(formatMinor(150000, 'CLP', 0, 'en').replace(/\u00a0/g, ' ')).toBe('CLP 150,000')
    expect(minorToInput(150050, 2)).toBe('1500.50')
    expect(minorToInput(7, 2)).toBe('0.07')
    expect(minorToInput(150000, 0)).toBe('150000')
  })

  it('spent against budget', () => {
    expect(percent(50, 100)).toBe(50)
    expect(percent(150, 100)).toBe(150)
    expect(percent(0, 0)).toBe(0)
    expect(percent(5, 0)).toBe(100)
  })
})
