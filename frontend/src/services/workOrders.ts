import { http } from './http'
import type { Paginated, Resource } from '@/types/api'
import type {
  FleetVehicleWorkshop,
  WorkOrder,
  WorkOrderItemPayload,
  WorkOrderPayload,
  WorkOrderStatus,
  WorkOrderSummary,
  WorkOrderUpdatePayload,
} from '@/types/workOrder'

export interface WorkOrderFilters {
  status?: WorkOrderStatus
  /** Vehículo de la flota. */
  vehicleId?: number
  page?: number
  /** Solo las atrasadas: fecha prometida vencida, sin entregar ni cancelar. */
  overdue?: boolean
}

/** De la más reciente a la más antigua. */
export async function listWorkOrders(filters: WorkOrderFilters = {}): Promise<Paginated<WorkOrderSummary>> {
  const { data } = await http.get<Paginated<WorkOrderSummary>>('/work-orders', {
    params: {
      status: filters.status,
      fleet_vehicle_id: filters.vehicleId,
      overdue: filters.overdue ? 1 : undefined,
      page: filters.page ?? 1,
    },
  })
  return data
}

/** Si al vehículo de la flota se le puede abrir una orden, y desde qué kilometraje. */
export async function getFleetVehicleWorkshop(fleetVehicleId: number): Promise<FleetVehicleWorkshop> {
  const { data } = await http.get<Resource<FleetVehicleWorkshop>>(`/fleet/vehicles/${fleetVehicleId}/workshop`)
  return data.data
}

export async function getWorkOrder(id: number): Promise<WorkOrder> {
  const { data } = await http.get<Resource<WorkOrder>>(`/work-orders/${id}`)
  return data.data
}

/** Abre una orden recibida. Si el vehículo ya tiene una abierta, la API responde 409. */
export async function createWorkOrder(payload: WorkOrderPayload): Promise<WorkOrder> {
  const { data } = await http.post<Resource<WorkOrder>>('/work-orders', payload)
  return data.data
}

/** Reemplaza los datos editables. Una orden entregada o cancelada responde 409. */
export async function updateWorkOrder(id: number, payload: WorkOrderUpdatePayload): Promise<WorkOrder> {
  const { data } = await http.put<Resource<WorkOrder>>(`/work-orders/${id}`, payload)
  return data.data
}

/** Un salto de estado no permitido responde 409. */
export async function changeWorkOrderStatus(id: number, status: WorkOrderStatus): Promise<WorkOrder> {
  const { data } = await http.post<Resource<WorkOrder>>(`/work-orders/${id}/status`, { status })
  return data.data
}

// Las líneas devuelven la orden completa, con el total ya recalculado por la API.
// Si la orden ya no admite cambios de líneas, responden 409.

export async function addWorkOrderItem(id: number, payload: WorkOrderItemPayload): Promise<WorkOrder> {
  const { data } = await http.post<Resource<WorkOrder>>(`/work-orders/${id}/items`, payload)
  return data.data
}

export async function updateWorkOrderItem(
  id: number,
  itemId: number,
  payload: WorkOrderItemPayload,
): Promise<WorkOrder> {
  const { data } = await http.put<Resource<WorkOrder>>(`/work-orders/${id}/items/${itemId}`, payload)
  return data.data
}

export async function removeWorkOrderItem(id: number, itemId: number): Promise<WorkOrder> {
  const { data } = await http.delete<Resource<WorkOrder>>(`/work-orders/${id}/items/${itemId}`)
  return data.data
}
