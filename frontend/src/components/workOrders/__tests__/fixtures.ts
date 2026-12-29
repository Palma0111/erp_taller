import type { Paginated } from '@/types/api'
import type { WorkOrder, WorkOrderItem, WorkOrderSummary } from '@/types/workOrder'

/** Orden de listado como la devuelve la API; los campos se pueden reemplazar. */
export function workOrderSummary(id: number, overrides: Partial<WorkOrderSummary> = {}): WorkOrderSummary {
  return {
    id,
    folio: `OT-${String(id).padStart(6, '0')}`,
    status: 'received',
    status_label: 'Recibida',
    fleet_vehicle_id: 7,
    driver_id: 3,
    vehicle: { id: 7, plate: 'P123456', brand: 'Toyota', model: 'Hilux' },
    driver: { id: 3, name: 'Lucía Pereira', license_number: 'LIC-0003' },
    mileage_in: 80_200,
    reported_issue: 'Ruido al frenar.',
    total: '0.00',
    promised_at: null,
    started_at: null,
    completed_at: null,
    delivered_at: null,
    cancelled_at: null,
    created_at: '2026-12-09T15:00:00+00:00',
    updated_at: '2026-12-09T15:00:00+00:00',
    ...overrides,
  }
}

/** Detalle de una orden recibida, sin líneas salvo que se indiquen. */
export function workOrder(id: number, overrides: Partial<WorkOrder> = {}): WorkOrder {
  return {
    ...workOrderSummary(id),
    diagnosis: null,
    notes: null,
    creator: { id: 1, name: 'Recepción' },
    items: [],
    allowed_transitions: ['in_progress', 'cancelled'],
    editable: true,
    items_editable: true,
    ...overrides,
  }
}

/** Línea de una orden; por defecto, mano de obra de 1.50 × 1000.00. */
export function workOrderItem(id: number, overrides: Partial<WorkOrderItem> = {}): WorkOrderItem {
  return {
    id,
    type: 'labor',
    type_label: 'Mano de obra',
    description: 'Cambio de pastillas',
    quantity: '1.50',
    unit_price: '1000.00',
    subtotal: '1500.00',
    product: null,
    created_at: '2026-12-09T15:00:00+00:00',
    updated_at: '2026-12-09T15:00:00+00:00',
    ...overrides,
  }
}

/** Página de resultados con metadatos coherentes. */
export function paginated<T>(data: T[], meta: Partial<Paginated<T>['meta']> = {}): Paginated<T> {
  return {
    data,
    meta: {
      current_page: 1,
      last_page: 1,
      per_page: 15,
      total: data.length,
      from: data.length ? 1 : null,
      to: data.length || null,
      ...meta,
    },
  }
}
