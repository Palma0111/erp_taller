/**
 * Formato de los números fiscales de El Salvador para mostrarlos. La API los
 * guarda solo con dígitos, como los pide Hacienda en los DTE.
 */

/** NIT de 14 dígitos: 0614-123456-102-3. Un DUI homologado (9): 01234567-8. */
export function formatNit(value: string | null | undefined): string | null {
  if (!value) return null
  if (/^\d{14}$/.test(value)) {
    return `${value.slice(0, 4)}-${value.slice(4, 10)}-${value.slice(10, 13)}-${value.slice(13)}`
  }
  if (/^\d{9}$/.test(value)) return `${value.slice(0, 8)}-${value.slice(8)}`
  return value
}

/** NRC: el último dígito es el verificador, 123456-7. */
export function formatNrc(value: string | null | undefined): string | null {
  if (!value) return null
  return /^\d{2,8}$/.test(value) ? `${value.slice(0, -1)}-${value.slice(-1)}` : value
}
