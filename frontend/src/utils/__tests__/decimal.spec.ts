import { describe, expect, it } from 'vitest'
import { fromCents, fuelTotal, subtractDecimals, subtractGallons, toCents } from '../decimal'

describe('decimal', () => {
  it('convierte texto con hasta 2 decimales a centavos', () => {
    expect(toCents('12.5')).toBe(1250n)
    expect(toCents(' 7 ')).toBe(700n)
    expect(toCents('-0.05')).toBe(-5n)
    expect(toCents('99999999.99')).toBe(9999999999n)
  })

  it('rechaza lo que no es una cantidad con hasta 2 decimales', () => {
    expect(toCents('')).toBeNull()
    expect(toCents('1.005')).toBeNull()
    expect(toCents('1,5')).toBeNull()
    expect(toCents('abc')).toBeNull()
  })

  it('vuelve a texto con 2 decimales', () => {
    expect(fromCents(-300n)).toBe('-3.00')
    expect(fromCents(5n)).toBe('0.05')
    expect(fromCents(0n)).toBe('0.00')
  })

  it('resta sin errores de flotante', () => {
    // 0.3 − 0.1 en flotante da 0.19999999999999998.
    expect(subtractDecimals('0.3', '0.1')).toBe('0.20')
    expect(subtractDecimals('7', '10.00')).toBe('-3.00')
    expect(subtractDecimals('x', '1')).toBeNull()
  })

  it.each([
    ['15.5', '3.8000', '58.9000'],
    // 0.001 × 0.0500 = 0.00005: la mitad sube.
    ['0.001', '0.0500', '0.0001'],
    ['0.001', '0.0499', '0.0000'],
    ['999999.999', '9999.9999', '9999999890.0000'],
  ])('fuelTotal: %s gal a %s → %s', (gallons, cost, total) => {
    expect(fuelTotal(gallons, cost)).toBe(total)
  })

  it.each(['', '0', '-1', '1.0005', 'diez'])('fuelTotal no calcula con "%s" galones', (gallons) => {
    expect(fuelTotal(gallons, '3.8000')).toBeNull()
  })

  it('resta galones con 3 decimales', () => {
    expect(subtractGallons('980.25', '1000.000')).toBe('-19.750')
    expect(subtractGallons('1000.001', '1000')).toBe('0.001')
    expect(subtractGallons('5', '5.000')).toBe('0.000')
    expect(subtractGallons('1.0005', '1')).toBeNull()
  })
})
