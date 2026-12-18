const LOCALE = 'es-SV'

const numberFormat = new Intl.NumberFormat(LOCALE)

const dateFormat = new Intl.DateTimeFormat(LOCALE, {
  day: '2-digit',
  month: '2-digit',
  year: 'numeric',
})

const dateTimeFormat = new Intl.DateTimeFormat(LOCALE, {
  day: '2-digit',
  month: '2-digit',
  year: 'numeric',
  hour: 'numeric',
  minute: '2-digit',
})

/** Valor opcional para mostrar: guion largo si falta. */
export function orDash(value: string | number | null | undefined): string {
  return value === null || value === undefined || value === '' ? '—' : String(value)
}

/** Kilometraje con separador de miles: 269,829 km. */
export function formatMileage(kilometers: number): string {
  return `${numberFormat.format(kilometers)} km`
}

const AMOUNT_PATTERN = /^(-?)(\d+)(?:\.(\d+))?$/

/** Parte entera sin ceros a la izquierda y con comas de miles: "0012345" → "12,345". */
function groupThousands(integer: string): string {
  return integer.replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+(?!\d))/g, ',')
}

/**
 * Texto de la API con una cantidad fija de decimales: completa con ceros y no
 * redondea, porque la API ya manda la precisión que guarda.
 */
function fixedDecimals(value: string, scale: number, symbol = ''): string {
  const match = AMOUNT_PATTERN.exec(value.trim())
  if (!match) return value

  const [, sign = '', integer = '0', decimals = ''] = match
  return `${sign}${symbol}${groupThousands(integer)}.${decimals.padEnd(scale, '0').slice(0, scale)}`
}

/**
 * Monto en dólares a partir del texto que envía la API: "1234.5" → "$1,234.50".
 *
 * Trabaja sobre el texto, sin convertirlo a número: un flotante no
 * representa con exactitud todos los montos que caben en la base.
 */
export function formatMoney(amount: string): string {
  return fixedDecimals(amount, 2, '$')
}

/**
 * Dinero del combustible, con 4 decimales: "3.8" → "$3.8000". Solo para las
 * pantallas de combustible; el resto del ERP usa formatMoney.
 */
export function formatFuelMoney(amount: string): string {
  return fixedDecimals(amount, 4, '$')
}

/** Galones, siempre con 3 decimales: "1900.5" → "1,900.500". */
export function formatGallons(gallons: string): string {
  return fixedDecimals(gallons, 3)
}

/** Galones con signo explícito: "+500.000", "−19.750". */
export function formatSignedGallons(gallons: string): string {
  return gallons.startsWith('-') ? `−${formatGallons(gallons.slice(1))}` : `+${formatGallons(gallons)}`
}

/**
 * Cantidad de una línea sin ceros sobrantes: "3.00" → "3", "1.50" → "1.5".
 * Como formatMoney, trabaja sobre el texto de la API.
 */
export function formatQuantity(quantity: string): string {
  const match = AMOUNT_PATTERN.exec(quantity.trim())
  if (!match) return quantity

  const [, sign = '', integer = '0', decimals = ''] = match
  const grouped = groupThousands(integer)
  const trimmed = decimals.replace(/0+$/, '')

  return `${sign}${grouped}${trimmed ? `.${trimmed}` : ''}`
}

/** Fecha en la hora local: 09/12/2026. Guion largo si falta. */
export function formatDate(iso: string | null | undefined): string {
  return iso ? dateFormat.format(new Date(iso)) : '—'
}

/** Fecha y hora en la hora local: 09/12/2026, 5:00 p. m. Guion largo si falta. */
export function formatDateTime(iso: string | null | undefined): string {
  return iso ? dateTimeFormat.format(new Date(iso)) : '—'
}

const relativeTimeFormat = new Intl.RelativeTimeFormat(LOCALE, { numeric: 'auto' })

const RELATIVE_STEPS: { unit: Intl.RelativeTimeFormatUnit; seconds: number }[] = [
  { unit: 'day', seconds: 86_400 },
  { unit: 'hour', seconds: 3_600 },
  { unit: 'minute', seconds: 60 },
]

/**
 * Hace cuánto pasó algo: "hace 5 minutos", "hace 2 horas", "ayer". Menos de
 * un minuto es "hace un momento". Guion largo si falta.
 */
export function formatTimeAgo(iso: string | null | undefined, now: number = Date.now()): string {
  if (!iso) return '—'
  const elapsed = Math.max(0, Math.round((now - new Date(iso).getTime()) / 1000))

  for (const step of RELATIVE_STEPS) {
    if (elapsed >= step.seconds) {
      return relativeTimeFormat.format(-Math.floor(elapsed / step.seconds), step.unit)
    }
  }

  return 'hace un momento'
}
