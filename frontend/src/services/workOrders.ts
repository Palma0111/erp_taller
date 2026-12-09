import { http } from './http'
import type { Paginated, Resource } from '@/types/api'
import type { WorkOrder, WorkOrderPayload, WorkOrderStatus, WorkOrderSummary } from '@/types/workOrder'

export interface WorkOrderFilters {
  status?: WorkOrderStatus
  vehicleId?: number
  page?: number
}

/** De la más reciente a la más antigua. */
export async function listWorkOrders(filters: WorkOrderFilters = {}): Promise<Paginated<WorkOrderSummary>> {
  const { data } = await http.get<Paginated<WorkOrderSummary>>('/work-orders', {
    params: { status: filters.status, vehicle_id: filters.vehicleId, page: filters.page ?? 1 },
  })
  return data
}

/** Abre una orden recibida. Si el vehículo ya tiene una abierta, la API responde 409. */
export async function createWorkOrder(payload: WorkOrderPayload): Promise<WorkOrder> {
  const { data } = await http.post<Resource<WorkOrder>>('/work-orders', payload)
  return data.data
}
