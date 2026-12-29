/**
 * Combustible: flota, conductores, sincronización y despachos. Los galones
 * llegan como texto con 3 decimales ("21.100") y el dinero con 4 ("3.8000").
 */

export type FuelType = 'diesel' | 'regular' | 'special'

export const FUEL_TYPE_LABELS: Record<FuelType, string> = {
  diesel: 'Diésel',
  regular: 'Regular',
  special: 'Especial',
}

/**
 * Lectura de un despacho que conviene revisar: el medidor no da los galones,
 * no sigue al despacho anterior del tanque, o el vehículo recorrió demasiados
 * km desde su carga anterior (o desde el dato del proveedor, en la primera). Un anulado no tiene.
 */
export type FuelReadingIssue = 'meter_mismatch' | 'meter_gap' | 'long_distance'

export const READING_ISSUE_LABELS: Record<FuelReadingIssue, string> = {
  meter_mismatch: 'El medidor no da los galones',
  meter_gap: 'El medidor no sigue al despacho anterior',
  long_distance: 'Demasiados km desde el último registro',
}

/** Conductor del proveedor de la flota (DriverResource). */
export interface Driver {
  id: number
  external_id: string
  name: string
  license_number: string | null
  /** Inactivo: el proveedor lo dio de baja o dejó de enviarlo. */
  is_active: boolean
  synced_at: string | null
  created_at: string
  updated_at: string
}

/** Vehículo de la flota (FleetVehicleResource). */
export interface FleetVehicle {
  id: number
  external_id: string
  plate: string
  brand: string | null
  model: string | null
  year: number | null
  fuel_type: FuelType
  fuel_type_label: string
  odometer: number | null
  driver_external_id: string | null
  driver: { id: number; external_id: string; name: string; is_active: boolean } | null
  /** Capacidad del tanque que trae el proveedor. */
  provider_tank_capacity: string | null
  /** Capacidad propia del ERP, para cuando el proveedor no la trae. */
  local_tank_capacity: string | null
  /** La que vale: la del proveedor y, si no la trae, la propia. */
  tank_capacity: string | null
  tank_capacity_source: 'provider' | 'local' | null
  expected_km_per_gallon: string | null
  is_active: boolean
  synced_at: string | null
  created_at: string
  updated_at: string
}

/** Datos propios del ERP de un vehículo de la flota (PATCH). null los vacía. */
export interface FleetVehiclePayload {
  local_tank_capacity: string | null
  expected_km_per_gallon: string | null
}

export interface FleetSyncCounts {
  created: number
  updated: number
  reactivated: number
  deactivated: number
  skipped: number
}

export interface FleetSyncSkipped {
  type: 'vehicle' | 'driver'
  external_id: string | null
  problems: string[]
}

export type FleetSyncStatus = 'running' | 'succeeded' | 'failed'

/** Una sincronización de la bitácora (FleetSyncRunResource). */
export interface FleetSyncRun {
  id: number
  trigger: 'command' | 'manual'
  trigger_label: string
  triggered_by: { id: number; name: string } | null
  status: FleetSyncStatus
  status_label: string
  started_at: string
  finished_at: string | null
  /** Vacío si falló o sigue en curso. */
  summary: { vehicles: FleetSyncCounts; drivers: FleetSyncCounts } | null
  skipped: FleetSyncSkipped[]
  error: string | null
}

/** Tanque propio de la empresa (FuelTankResource). */
export interface FuelTank {
  id: number
  name: string
  fuel_type: FuelType
  fuel_type_label: string
  capacity: string
  min_stock: string
  stock: string
  /** Lo que todavía cabe. */
  free_capacity: string
  /** La existencia está en el mínimo o por debajo. */
  low_stock: boolean
  /** Costo promedio por galón. null, como todo el dinero: el rol no ve costos. */
  average_cost: string | null
  /** Lo que vale la existencia al costo promedio. */
  stock_value: string | null
  /** Ya tiene movimientos: su combustible no se puede cambiar. */
  fuel_type_locked: boolean
  is_active: boolean
  created_at: string
  updated_at: string
}

/** Datos editables de un tanque (POST y PUT, que reemplaza). */
export interface FuelTankPayload {
  name: string
  fuel_type: FuelType
  capacity: string
  min_stock: string
  is_active: boolean
}

export interface FuelEntryPayload {
  gallons: string
  unit_cost: string
  supplier: string | null
  invoice_number: string | null
}

export interface FuelAdjustmentPayload {
  measured_stock: string
  reason: string
}

export type FuelMovementType = 'entry' | 'adjustment' | 'dispatch' | 'void'

export const FUEL_MOVEMENT_TYPE_LABELS: Record<FuelMovementType, string> = {
  entry: 'Entrada',
  adjustment: 'Ajuste',
  dispatch: 'Despacho',
  void: 'Anulación',
}

/** Movimiento de un tanque (FuelMovementResource). */
export interface FuelMovement {
  id: number
  type: FuelMovementType
  type_label: string
  /** Con signo: negativa si salió combustible. */
  quantity: string
  unit_cost: string | null
  /** Con signo, como la cantidad. */
  total: string | null
  stock_after: string
  average_cost_after: string | null
  supplier: string | null
  invoice_number: string | null
  reason: string | null
  creator: { id: number; name: string }
  created_at: string
}

/**
 * Despacho nuevo (POST). Lo que falta va vacío o en null: la API dice qué
 * campo es obligatorio.
 */
export interface FuelDispatchPayload {
  fleet_vehicle_id: number | null
  driver_id: number | null
  fuel_tank_id: number | null
  gallons: string
  odometer: string
  /** Acepta un kilometraje que sube demasiado (MILEAGE_JUMP). */
  odometer_confirmed?: true
}

/** Aviso que no impide guardar el despacho, como un rendimiento fuera de rango. */
export interface FuelDispatchWarning {
  code: string
  message: string
}

export interface FuelDispatchResult {
  dispatch: FuelDispatch
  warnings: FuelDispatchWarning[]
}

/** Despacho de combustible (FuelDispatchResource). */
export interface FuelDispatch {
  id: number
  tank: { id: number; name: string; fuel_type: FuelType }
  fleet_vehicle: { id: number; plate: string; brand: string | null; model: string | null }
  driver: { id: number; name: string }
  gallons: string
  odometer: number
  /** Km desde el despacho anterior del vehículo; vacío en el primero. */
  distance: number | null
  km_per_gallon: string | null
  meter_start: string | null
  meter_end: string | null
  reading_issues: FuelReadingIssue[]
  unit_cost: string | null
  total: string | null
  source: 'manual' | 'pump'
  source_label: string
  external_ref: string | null
  dispatched_by: { id: number; name: string }
  dispatched_at: string
  is_voided: boolean
  /** Vigente y del día, en la zona horaria del taller. */
  voidable: boolean
  voided_at: string | null
  voided_by: { id: number; name: string } | null
  void_reason: string | null
  created_at: string
}

/** Días del taller (AAAA-MM-DD), incluidos. */
export interface FuelReportPeriod {
  from: string
  to: string
}

export type FuelConsumptionGroup = 'vehicle' | 'driver'

interface FuelConsumptionAmounts {
  dispatches: number
  gallons: string
  total: string | null
}

type FuelReportVehicle = FuelDispatch['fleet_vehicle']

export interface FuelConsumptionRow extends FuelConsumptionAmounts {
  /** Uno de los dos, según la agrupación. */
  vehicle?: FuelReportVehicle
  driver?: { id: number; name: string; license_number: string | null }
}

/** Consumo por vehículo o conductor, sin los despachos anulados. */
export interface FuelConsumptionReport extends FuelReportPeriod {
  group_by: FuelConsumptionGroup
  rows: FuelConsumptionRow[]
  totals: FuelConsumptionAmounts
}

export interface FuelEfficiencyRow {
  vehicle: FuelReportVehicle
  dispatches: number
  /** null si el vehículo no tiene un despacho anterior con qué medir. */
  distance: number | null
  gallons: string | null
  km_per_gallon: string | null
  expected: string | null
  min: string | null
  max: string | null
  status: 'in_range' | 'below' | 'above' | 'unknown'
  status_label: string
}

/** Rendimiento de cada vehículo frente al esperado. */
export interface FuelEfficiencyReport extends FuelReportPeriod {
  /** Porcentaje alrededor del esperado que se considera normal. */
  tolerance: number
  rows: FuelEfficiencyRow[]
}

export interface FuelReconciliationRow {
  tank: { id: number; name: string; fuel_type: FuelType; fuel_type_label: string }
  opening_stock: string
  entries: string
  dispatches: string
  adjustments: string
  closing_stock: string
  /** Distinta de cero, el historial no explica la existencia final. */
  difference: string
}

/** Conciliación de los tanques. */
export interface FuelReconciliationReport extends FuelReportPeriod {
  rows: FuelReconciliationRow[]
}
