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

export interface WorkOrderStatusAction {
  /** Texto del botón que lleva la orden a ese estado. */
  label: string
  /** Pide confirmación antes de aplicarlo. */
  confirm: boolean
}

/**
 * Botón de cada estado de destino. Qué botones se muestran lo decide la API
 * (allowed_transitions); aquí solo se nombran. Recibida no es destino de
 * ningún cambio. Cancelar pide confirmación porque no tiene vuelta atrás.
 */
export const WORK_ORDER_STATUS_ACTIONS: Readonly<
  Record<Exclude<WorkOrderStatus, 'received'>, WorkOrderStatusAction>
> = {
  in_progress: { label: 'Iniciar', confirm: false },
  completed: { label: 'Terminar', confirm: false },
  delivered: { label: 'Entregar', confirm: false },
  cancelled: { label: 'Cancelar orden', confirm: true },
}
