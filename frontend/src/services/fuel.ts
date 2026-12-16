import { http } from './http'
import type { Paginated, Resource } from '@/types/api'
import type {
  Driver,
  FleetSyncRun,
  FleetVehicle,
  FleetVehiclePayload,
  FuelAdjustmentPayload,
  FuelDispatch,
  FuelEntryPayload,
  FuelMovement,
  FuelMovementType,
  FuelTank,
  FuelTankPayload,
  FuelType,
} from '@/types/fuel'

export interface FleetVehicleFilters {
  page?: number
  /** Busca por placa (escrita como sea), marca, modelo o identificador externo. */
  search?: string
  fuelType?: FuelType | null
  /** Incluye los inactivos; por defecto la API solo lista activos. */
  includeInactive?: boolean
}

/** Flota ordenada por placa, con su conductor. */
export async function listFleetVehicles(filters: FleetVehicleFilters = {}): Promise<Paginated<FleetVehicle>> {
  const { data } = await http.get<Paginated<FleetVehicle>>('/fleet/vehicles', {
    params: {
      page: filters.page ?? 1,
      search: filters.search || undefined,
      fuel_type: filters.fuelType || undefined,
      include_inactive: filters.includeInactive ? 1 : undefined,
    },
  })
  return data
}

/** Con conductor y expediente del taller. */
export async function getFleetVehicle(id: number): Promise<FleetVehicle> {
  const { data } = await http.get<Resource<FleetVehicle>>(`/fleet/vehicles/${id}`)
  return data.data
}

/** Cambia solo los datos propios del ERP; los del proveedor no se tocan. */
export async function updateFleetVehicle(id: number, payload: FleetVehiclePayload): Promise<FleetVehicle> {
  const { data } = await http.patch<Resource<FleetVehicle>>(`/fleet/vehicles/${id}`, payload)
  return data.data
}

export interface DriverFilters {
  page?: number
  /** Busca por nombre, licencia o identificador externo. */
  search?: string
  includeInactive?: boolean
}

export async function listDrivers(filters: DriverFilters = {}): Promise<Paginated<Driver>> {
  const { data } = await http.get<Paginated<Driver>>('/fleet/drivers', {
    params: {
      page: filters.page ?? 1,
      search: filters.search || undefined,
      include_inactive: filters.includeInactive ? 1 : undefined,
    },
  })
  return data
}

/**
 * Sincroniza en el momento. Responde con la sincronización también si el
 * proveedor falló (status failed); un 409 dice que ya hay otra en curso.
 */
export async function syncFleet(): Promise<FleetSyncRun> {
  const { data } = await http.post<Resource<FleetSyncRun>>('/fleet/sync')
  return data.data
}

/** Bitácora, de la más reciente a la más antigua. */
export async function listFleetSyncRuns(page = 1, perPage?: number): Promise<Paginated<FleetSyncRun>> {
  const { data } = await http.get<Paginated<FleetSyncRun>>('/fleet/sync-runs', {
    params: { page, per_page: perPage },
  })
  return data
}

export interface FuelTankFilters {
  page?: number
  fuelType?: FuelType | null
  /** Incluye los desactivados; por defecto la API solo lista activos. */
  includeInactive?: boolean
}

/** Tanques por nombre, con su existencia y costo promedio. */
export async function listFuelTanks(filters: FuelTankFilters = {}): Promise<Paginated<FuelTank>> {
  const { data } = await http.get<Paginated<FuelTank>>('/fuel/tanks', {
    params: {
      page: filters.page ?? 1,
      fuel_type: filters.fuelType || undefined,
      include_inactive: filters.includeInactive ? 1 : undefined,
    },
  })
  return data
}

export async function getFuelTank(id: number): Promise<FuelTank> {
  const { data } = await http.get<Resource<FuelTank>>(`/fuel/tanks/${id}`)
  return data.data
}

/** Crea un tanque vacío. */
export async function createFuelTank(payload: FuelTankPayload): Promise<FuelTank> {
  const { data } = await http.post<Resource<FuelTank>>('/fuel/tanks', payload)
  return data.data
}

/** Reemplaza los datos del tanque; la existencia y el costo no cambian. */
export async function updateFuelTank(id: number, payload: FuelTankPayload): Promise<FuelTank> {
  const { data } = await http.put<Resource<FuelTank>>(`/fuel/tanks/${id}`, payload)
  return data.data
}

/** Devuelve el tanque con la existencia y el costo promedio nuevos. */
export async function registerFuelEntry(id: number, payload: FuelEntryPayload): Promise<FuelTank> {
  const { data } = await http.post<Resource<FuelTank>>(`/fuel/tanks/${id}/entries`, payload)
  return data.data
}

/** Devuelve el tanque; si la medición coincidía, sin cambios. */
export async function adjustFuelStock(id: number, payload: FuelAdjustmentPayload): Promise<FuelTank> {
  const { data } = await http.post<Resource<FuelTank>>(`/fuel/tanks/${id}/adjustments`, payload)
  return data.data
}

export interface FuelMovementFilters {
  page?: number
  type?: FuelMovementType | null
}

/** Historial de un tanque, del más reciente al más antiguo. */
export async function listFuelMovements(
  tankId: number,
  filters: FuelMovementFilters = {},
): Promise<Paginated<FuelMovement>> {
  const { data } = await http.get<Paginated<FuelMovement>>(`/fuel/tanks/${tankId}/movements`, {
    params: { page: filters.page ?? 1, type: filters.type || undefined },
  })
  return data
}

export interface FuelDispatchFilters {
  page?: number
  perPage?: number
  fleetVehicleId?: number
}

/** Despachos, del más reciente al más antiguo. */
export async function listFuelDispatches(filters: FuelDispatchFilters = {}): Promise<Paginated<FuelDispatch>> {
  const { data } = await http.get<Paginated<FuelDispatch>>('/fuel/dispatches', {
    params: {
      page: filters.page ?? 1,
      per_page: filters.perPage,
      fleet_vehicle_id: filters.fleetVehicleId,
    },
  })
  return data
}
