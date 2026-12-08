import { http } from './http'
import type { Paginated, Resource } from '@/types/api'
import type { Vehicle, VehiclePayload } from '@/types/vehicle'

export async function listVehicles(
  filters: { clientId?: number; page?: number } = {},
): Promise<Paginated<Vehicle>> {
  const { data } = await http.get<Paginated<Vehicle>>('/vehicles', {
    params: { client_id: filters.clientId, page: filters.page ?? 1 },
  })
  return data
}

export async function getVehicle(id: number): Promise<Vehicle> {
  const { data } = await http.get<Resource<Vehicle>>(`/vehicles/${id}`)
  return data.data
}

/** La API normaliza la placa: acepta minúsculas, espacios y guiones. */
export async function findVehicleByPlate(plate: string): Promise<Vehicle> {
  const { data } = await http.get<Resource<Vehicle>>('/vehicles/search', { params: { plate } })
  return data.data
}

export async function createVehicle(payload: VehiclePayload): Promise<Vehicle> {
  const { data } = await http.post<Resource<Vehicle>>('/vehicles', payload)
  return data.data
}

export async function updateVehicle(id: number, payload: VehiclePayload): Promise<Vehicle> {
  const { data } = await http.put<Resource<Vehicle>>(`/vehicles/${id}`, payload)
  return data.data
}

export async function deleteVehicle(id: number): Promise<void> {
  await http.delete(`/vehicles/${id}`)
}
