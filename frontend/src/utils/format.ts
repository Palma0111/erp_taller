const numberFormat = new Intl.NumberFormat('es-SV')

/** Valor opcional para mostrar: guion largo si falta. */
export function orDash(value: string | number | null | undefined): string {
  return value === null || value === undefined || value === '' ? '—' : String(value)
}

/** Kilometraje con separador de miles: 269,829 km. */
export function formatMileage(kilometers: number): string {
  return `${numberFormat.format(kilometers)} km`
}
