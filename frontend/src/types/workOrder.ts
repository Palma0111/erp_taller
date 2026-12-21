/** Valores de estado que guarda y devuelve la API. */
export type WorkOrderStatus = 'received' | 'in_progress' | 'completed' | 'delivered' | 'cancelled'

export type WorkOrderItemType = 'labor' | 'part'

/**
 * Orden en un listado (WorkOrderSummaryResource): sin líneas, con total.
 *
 * Los montos llegan como texto con 2 decimales ("24.99") y así se muestran:
 * convertirlos a número los volvería flotantes y podrían perder exactitud.
 * Las fechas son ISO 8601 en UTC; se muestran en la hora local.
 */
export interface WorkOrderSummary {
  id: number
  /** OT-000123, armado por la API a partir del id. */
  folio: string
  status: WorkOrderStatus
  status_label: string
  fleet_vehicle_id: number
  /** Conductor al abrir la orden; no cambia si la API le asigna otro al vehículo. */
  driver_id: number | null
  /** Vehículo de la flota; marca y modelo pueden faltar si la API no los trae. */
  vehicle: {
    id: number
    plate: string
    brand: string | null
    model: string | null
  }
  /** null si el vehículo no tenía conductor al abrir la orden. */
  driver: {
    id: number
    name: string
    license_number: string | null
  } | null
  mileage_in: number
  reported_issue: string
  total: string
  promised_at: string | null
  started_at: string | null
  completed_at: string | null
  delivered_at: string | null
  cancelled_at: string | null
  created_at: string
  updated_at: string
}

/** Producto del catálogo de una línea de repuesto. */
export interface WorkOrderItemProduct {
  id: number
  code: string
  unit: string
}

/** Línea de una orden: un repuesto, o mano de obra en órdenes anteriores. */
export interface WorkOrderItem {
  id: number
  type: WorkOrderItemType
  type_label: string
  description: string
  quantity: string
  unit_price: string
  /** Cantidad × precio, redondeado por la API a 2 decimales. */
  subtotal: string
  /** Producto del inventario del que sale el repuesto; null si se escribió a mano. */
  product: WorkOrderItemProduct | null
  created_at: string
  updated_at: string
}

/**
 * Detalle de una orden (WorkOrderResource). Lo que se puede hacer con ella
 * lo decide la API según el estado; la interfaz solo lo muestra.
 */
export interface WorkOrder extends WorkOrderSummary {
  diagnosis: string | null
  notes: string | null
  creator: {
    id: number
    name: string
  }
  items: WorkOrderItem[]
  /** Estados a los que puede pasar; vacío si está entregada o cancelada. */
  allowed_transitions: WorkOrderStatus[]
  /** Si se pueden editar falla, diagnóstico, notas y fecha prometida. */
  editable: boolean
  /** Si se pueden agregar, editar o quitar líneas. */
  items_editable: boolean
}

/**
 * Datos para abrir una orden. El conductor sale del vehículo y el creador de
 * la sesión. El kilometraje admite null para que la API responda con su
 * validación; la fecha prometida va en ISO con zona horaria.
 */
export interface WorkOrderPayload {
  fleet_vehicle_id: number
  mileage_in: number | null
  reported_issue: string
  promised_at: string | null
}

/** Datos editables de una orden. El PUT los reemplaza todos: lo vacío va como null. */
export interface WorkOrderUpdatePayload {
  reported_issue: string
  diagnosis: string | null
  notes: string | null
  promised_at: string | null
}

/**
 * Línea completa para crearla o reemplazarla. Cantidad y precio van como
 * texto, tal como se escribieron: la API valida los decimales.
 *
 * product_id solo va en las líneas del catálogo: la API descuenta su
 * existencia. Una línea escrita a mano no lo lleva.
 */
export interface WorkOrderItemPayload {
  type: WorkOrderItemType
  product_id?: number
  description: string
  quantity: string
  unit_price: string
}

/**
 * Lo que la ficha de un vehículo de la flota necesita para abrirle una
 * orden (GET /fleet/vehicles/{id}/workshop).
 */
export interface FleetVehicleWorkshop {
  is_active: boolean
  /** El kilometraje más alto conocido: el de la API o el de una orden; null si no hay. */
  last_mileage: number | null
  /** La orden recibida o en proceso; null si no tiene. */
  open_work_order: { id: number; folio: string; status: WorkOrderStatus } | null
}
