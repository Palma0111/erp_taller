const DECIMAL_PATTERN = /^(-?)(\d+)(?:\.(\d+))?$/

/** Decimales con que se guardan los galones. */
const GALLON_SCALE = 3

/**
 * Texto a unidades enteras de la última posición decimal: "12.5" con 2
 * decimales → 1250n. null si no es un número o trae más decimales. Se usa
 * BigInt para restar sin errores de flotante.
 */
function toUnits(value: string, scale: number): bigint | null {
  const match = DECIMAL_PATTERN.exec(value.trim())
  if (!match) return null

  const [, sign = '', integer = '0', decimals = ''] = match
  if (decimals.length > scale) return null
  const units = BigInt(integer + decimals.padEnd(scale, '0'))
  return sign === '-' ? -units : units
}

/** Unidades a texto con sus decimales: -300n con 2 → "-3.00". */
function fromUnits(units: bigint, scale: number): string {
  const sign = units < 0n ? '-' : ''
  const digits = (units < 0n ? -units : units).toString().padStart(scale + 1, '0')
  return `${sign}${digits.slice(0, -scale)}.${digits.slice(-scale)}`
}

function subtract(a: string, b: string, scale: number): string | null {
  const left = toUnits(a, scale)
  const right = toUnits(b, scale)
  return left === null || right === null ? null : fromUnits(left - right, scale)
}

/** Texto con hasta 2 decimales a centavos enteros: "12.5" → 1250n. */
export function toCents(value: string): bigint | null {
  return toUnits(value, 2)
}

/** Centavos a texto con 2 decimales: -300n → "-3.00". */
export function fromCents(cents: bigint): string {
  return fromUnits(cents, 2)
}

/** a − b con 2 decimales, o null si alguno no es un número válido. */
export function subtractDecimals(a: string, b: string): string | null {
  return subtract(a, b, 2)
}

/** a − b en galones, con 3 decimales, o null si alguno no es válido. */
export function subtractGallons(a: string, b: string): string | null {
  return subtract(a, b, GALLON_SCALE)
}
