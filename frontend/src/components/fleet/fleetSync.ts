import type { InjectionKey, Ref } from 'vue'
import type { FleetSyncCounts } from '@/types/fuel'

/**
 * Cuenta las sincronizaciones hechas desde la pantalla. La vista de
 * Combustible la provee y las pestañas la observan para recargar sus listas
 * después de «Sincronizar ahora».
 */
export const FLEET_SYNC_VERSION: InjectionKey<Ref<number>> = Symbol('fleet-sync-version')

function count(value: number, singular: string, plural: string): string {
  return `${value} ${value === 1 ? singular : plural}`
}

/** "2 creados, 1 actualizado, 0 reactivados, 0 desactivados, 1 omitido". */
export function describeCounts(counts: FleetSyncCounts): string {
  return [
    count(counts.created, 'creado', 'creados'),
    count(counts.updated, 'actualizado', 'actualizados'),
    count(counts.reactivated, 'reactivado', 'reactivados'),
    count(counts.deactivated, 'desactivado', 'desactivados'),
    count(counts.skipped, 'omitido', 'omitidos'),
  ].join(', ')
}
