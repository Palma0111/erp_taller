const DECIMAL_PATTERN = /^(-?)(\d+)(?:\.(\d{1,2}))?$/

/**
 * Texto con hasta 2 decimales a centavos enteros: "12.5" → 1250n. null si
 * no es un número así. Se usa BigInt para restar sin errores de flotante.
 */
export function toCents(value: string): bigint | null {
  const match = DECIMAL_PATTERN.exec(value.trim())
  if (!match) return null

  const [, sign = '', integer = '0', decimals = ''] = match
  const cents = BigInt(integer) * 100n + BigInt(decimals.padEnd(2, '0') || '0')
  return sign === '-' ? -cents : cents
}

/** Centavos a texto con 2 decimales: -300n → "-3.00". */
export function fromCents(cents: bigint): string {
  const sign = cents < 0n ? '-' : ''
  const absolute = cents < 0n ? -cents : cents
  const integer = absolute / 100n
  const decimals = (absolute % 100n).toString().padStart(2, '0')
  return `${sign}${integer}.${decimals}`
}

/** a − b con 2 decimales, o null si alguno no es un número válido. */
export function subtractDecimals(a: string, b: string): string | null {
  const left = toCents(a)
  const right = toCents(b)
  return left === null || right === null ? null : fromCents(left - right)
}
