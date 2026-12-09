/**
 * Conversión entre el valor de un <input type="datetime-local"> (hora local,
 * sin zona: "2026-12-12T17:00") y las fechas ISO de la API (UTC).
 */

function pad(value: number): string {
  return String(value).padStart(2, '0')
}

function toInputValue(date: Date): string {
  return (
    `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}` +
    `T${pad(date.getHours())}:${pad(date.getMinutes())}`
  )
}

/** Fecha ISO de la API → valor del input, en la hora local. Vacío si falta. */
export function toDateTimeInput(iso: string | null | undefined): string {
  if (!iso) return ''
  const date = new Date(iso)
  return Number.isNaN(date.getTime()) ? '' : toInputValue(date)
}

/**
 * Valor del input → ISO en UTC, para que la API guarde el mismo instante sin
 * importar su zona horaria. null si está vacío o no es una fecha.
 */
export function fromDateTimeInput(value: string): string | null {
  if (value === '') return null
  const date = new Date(value)
  return Number.isNaN(date.getTime()) ? null : date.toISOString()
}

/** Hoy a las 00:00 en la hora local, como valor del input (para su `min`). */
export function startOfTodayInput(): string {
  const today = new Date()
  today.setHours(0, 0, 0, 0)
  return toInputValue(today)
}
