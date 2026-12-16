import { describe, expect, it } from 'vitest'
import {
  formatDate,
  formatDateTime,
  formatFuelMoney,
  formatGallons,
  formatMileage,
  formatMoney,
  formatQuantity,
  formatTimeAgo,
  orDash,
} from '../format'

/** Intl usa espacios especiales (sin salto) antes de "p. m."; se comparan como espacios comunes. */
function plainSpaces(text: string): string {
  return text.replace(/\s/g, ' ')
}

describe('formatMoney', () => {
  it.each([
    ['0.00', '$0.00'],
    ['24.99', '$24.99'],
    ['1234.50', '$1,234.50'],
    ['1000000.00', '$1,000,000.00'],
    ['5', '$5.00'],
    ['7.5', '$7.50'],
    ['007.10', '$7.10'],
    ['-3.20', '-$3.20'],
  ])('%s → %s', (amount, expected) => {
    expect(formatMoney(amount)).toBe(expected)
  })

  it('no pierde exactitud con el máximo que cabe en la base', () => {
    // Como número de JavaScript, 999999999899000000 no es exacto: se redondea a un múltiplo de 128.
    expect(formatMoney('999999999899000000.00')).toBe('$999,999,999,899,000,000.00')
  })

  it('deja tal cual un texto que no es un monto', () => {
    expect(formatMoney('abc')).toBe('abc')
  })
})

describe('formatGallons', () => {
  it.each([
    ['1900.000', '1,900.000'],
    ['21.1', '21.100'],
    ['0', '0.000'],
    ['-19.750', '-19.750'],
    ['abc', 'abc'],
  ])('%s → %s', (gallons, expected) => {
    expect(formatGallons(gallons)).toBe(expected)
  })
})

describe('formatFuelMoney', () => {
  it.each([
    ['3.8', '$3.8000'],
    ['3.8125', '$3.8125'],
    ['7220.0000', '$7,220.0000'],
    ['-75.0500', '-$75.0500'],
    ['abc', 'abc'],
  ])('%s → %s', (amount, expected) => {
    expect(formatFuelMoney(amount)).toBe(expected)
  })
})

describe('formatQuantity', () => {
  it.each([
    ['3.00', '3'],
    ['1.50', '1.5'],
    ['0.25', '0.25'],
    ['1200.00', '1,200'],
    ['abc', 'abc'],
  ])('%s → %s', (quantity, expected) => {
    expect(formatQuantity(quantity)).toBe(expected)
  })
})

describe('fechas en la hora local (las pruebas corren en UTC-6)', () => {
  it('formatDate convierte de UTC a la fecha local', () => {
    // Las 03:00 UTC del 10 de diciembre son las 21:00 del 9 en El Salvador.
    expect(formatDate('2026-12-10T03:00:00+00:00')).toBe('09/12/2026')
  })

  it('formatDateTime incluye la hora local', () => {
    expect(plainSpaces(formatDateTime('2026-12-09T23:00:00+00:00'))).toBe('09/12/2026, 5:00 p. m.')
  })

  it.each([null, undefined, ''])('una fecha vacía (%s) se muestra como guion', (value) => {
    expect(formatDate(value)).toBe('—')
    expect(formatDateTime(value)).toBe('—')
  })
})

describe('formatos existentes', () => {
  it('formatMileage agrupa los miles', () => {
    expect(formatMileage(269829)).toBe('269,829 km')
  })

  it('orDash pone un guion si falta el valor', () => {
    expect(orDash(null)).toBe('—')
    expect(orDash(0)).toBe('0')
  })
})

describe('formatTimeAgo', () => {
  const now = new Date('2026-12-15T15:00:00Z').getTime()

  it.each([
    ['2026-12-15T14:59:30Z', 'hace un momento'],
    ['2026-12-15T14:55:00Z', 'hace 5 minutos'],
    ['2026-12-15T13:00:00Z', 'hace 2 horas'],
    ['2026-12-14T14:00:00Z', 'ayer'],
    ['2026-12-12T15:00:00Z', 'hace 3 días'],
  ])('%s → %s', (iso, expected) => {
    expect(formatTimeAgo(iso, now)).toBe(expected)
  })

  it('una fecha futura cuenta como recién', () => {
    expect(formatTimeAgo('2026-12-15T15:01:00Z', now)).toBe('hace un momento')
  })

  it('sin fecha, guion largo', () => {
    expect(formatTimeAgo(null, now)).toBe('—')
  })
})
