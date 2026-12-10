import { describe, expect, it } from 'vitest'
import { fromDateTimeInput, startOfTodayInput, toDateTimeInput } from '../dateTimeInput'

// Las pruebas corren en America/El_Salvador (UTC-6).
describe('dateTimeInput', () => {
  it('convierte la fecha de la API a la hora local del input', () => {
    expect(toDateTimeInput('2026-12-12T23:00:00+00:00')).toBe('2026-12-12T17:00')
  })

  it('cambia de día si en la hora local todavía es el anterior', () => {
    expect(toDateTimeInput('2026-12-10T03:30:00+00:00')).toBe('2026-12-09T21:30')
  })

  it.each([null, undefined, '', 'no es fecha'])('una fecha vacía o inválida (%s) deja el input vacío', (value) => {
    expect(toDateTimeInput(value)).toBe('')
  })

  it('convierte el input a ISO en UTC', () => {
    expect(fromDateTimeInput('2026-12-12T17:00')).toBe('2026-12-12T23:00:00.000Z')
  })

  it('un input vacío o inválido se envía como null', () => {
    expect(fromDateTimeInput('')).toBeNull()
    expect(fromDateTimeInput('2026-13-45T99:00')).toBeNull()
  })

  it('ida y vuelta conserva el instante', () => {
    const iso = '2026-12-12T23:00:00.000Z'
    expect(fromDateTimeInput(toDateTimeInput(iso))).toBe(iso)
  })

  it('el inicio de hoy tiene el formato del input', () => {
    expect(startOfTodayInput()).toMatch(/^\d{4}-\d{2}-\d{2}T00:00$/)
  })
})
