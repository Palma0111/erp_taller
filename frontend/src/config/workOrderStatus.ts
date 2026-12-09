import type { WorkOrderStatus } from '@/types/workOrder'

export interface WorkOrderStatusInfo {
  value: WorkOrderStatus
  /** Nombre en español, igual al que devuelve la API en status_label. */
  label: string
  /** Valor en la URL del listado (?estado=en_proceso). */
  slug: string
}

/**
 * Estados en el orden del ciclo de una orden. El filtro del listado los
 * necesita antes de pedir datos, por eso viven también aquí.
 */
export const WORK_ORDER_STATUSES: readonly WorkOrderStatusInfo[] = [
  { value: 'received', label: 'Recibida', slug: 'recibida' },
  { value: 'in_progress', label: 'En proceso', slug: 'en_proceso' },
  { value: 'completed', label: 'Terminada', slug: 'terminada' },
  { value: 'delivered', label: 'Entregada', slug: 'entregada' },
  { value: 'cancelled', label: 'Cancelada', slug: 'cancelada' },
]

export function workOrderStatusInfo(status: WorkOrderStatus): WorkOrderStatusInfo {
  // Todos los valores del tipo están en la lista.
  return WORK_ORDER_STATUSES.find((info) => info.value === status)!
}

export function workOrderStatusFromSlug(slug: unknown): WorkOrderStatus | undefined {
  return WORK_ORDER_STATUSES.find((info) => info.slug === slug)?.value
}
