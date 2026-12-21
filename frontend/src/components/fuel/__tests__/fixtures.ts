import type { Driver, FleetSyncRun, FleetVehicle, FuelDispatch, FuelMovement, FuelTank } from '@/types/fuel'

export function fleetVehicle(id: number, overrides: Partial<FleetVehicle> = {}): FleetVehicle {
  return {
    id,
    external_id: `FL-000${id}`,
    plate: 'C123456',
    brand: 'Isuzu',
    model: 'NPR',
    year: 2019,
    fuel_type: 'diesel',
    fuel_type_label: 'Diésel',
    odometer: 184250,
    driver_external_id: 'CD-0001',
    driver: { id: 1, external_id: 'CD-0001', name: 'Carlos Alberto Rivas', is_active: true },
    provider_tank_capacity: '26.400',
    local_tank_capacity: null,
    tank_capacity: '26.400',
    tank_capacity_source: 'provider',
    expected_km_per_gallon: null,
    is_active: true,
    synced_at: '2026-12-15T15:00:00+00:00',
    created_at: '2026-12-15T15:00:00+00:00',
    updated_at: '2026-12-15T15:00:00+00:00',
    ...overrides,
  }
}

export function driver(id: number, overrides: Partial<Driver> = {}): Driver {
  return {
    id,
    external_id: `CD-000${id}`,
    name: 'María Elena Hernández',
    license_number: 'LIC-0210-220791',
    is_active: true,
    synced_at: '2026-12-15T15:00:00+00:00',
    created_at: '2026-12-15T15:00:00+00:00',
    updated_at: '2026-12-15T15:00:00+00:00',
    ...overrides,
  }
}

const NO_CHANGES = { created: 0, updated: 0, reactivated: 0, deactivated: 0, skipped: 0 }

export function syncRun(id: number, overrides: Partial<FleetSyncRun> = {}): FleetSyncRun {
  return {
    id,
    trigger: 'command',
    trigger_label: 'Automática',
    triggered_by: null,
    status: 'succeeded',
    status_label: 'Correcta',
    started_at: '2026-12-15T15:00:00+00:00',
    finished_at: '2026-12-15T15:00:02+00:00',
    summary: { vehicles: { ...NO_CHANGES }, drivers: { ...NO_CHANGES } },
    skipped: [],
    error: null,
    ...overrides,
  }
}

export function fuelDispatch(id: number, overrides: Partial<FuelDispatch> = {}): FuelDispatch {
  return {
    id,
    tank: { id: 1, name: 'Tanque diésel', fuel_type: 'diesel' },
    fleet_vehicle: { id: 1, plate: 'C123456', brand: 'Isuzu', model: 'NPR' },
    driver: { id: 1, name: 'Carlos Alberto Rivas' },
    gallons: '15.500',
    odometer: 184500,
    distance: 250,
    km_per_gallon: '16.13',
    meter_start: null,
    meter_end: null,
    reading_issues: [],
    unit_cost: '3.8000',
    total: '58.9000',
    source: 'manual',
    source_label: 'Manual',
    external_ref: null,
    dispatched_by: { id: 1, name: 'Ana Gómez' },
    dispatched_at: '2026-12-15T16:00:00+00:00',
    is_voided: false,
    voidable: true,
    voided_at: null,
    voided_by: null,
    void_reason: null,
    created_at: '2026-12-15T16:00:00+00:00',
    ...overrides,
  }
}

export function fuelTank(id: number, overrides: Partial<FuelTank> = {}): FuelTank {
  return {
    id,
    name: 'Tanque diésel',
    fuel_type: 'diesel',
    fuel_type_label: 'Diésel',
    capacity: '2500.000',
    min_stock: '300.000',
    stock: '1500.000',
    free_capacity: '1000.000',
    low_stock: false,
    average_cost: '3.8000',
    stock_value: '5700.0000',
    fuel_type_locked: true,
    is_active: true,
    created_at: '2026-12-15T15:00:00+00:00',
    updated_at: '2026-12-15T15:00:00+00:00',
    ...overrides,
  }
}

export function fuelMovement(id: number, overrides: Partial<FuelMovement> = {}): FuelMovement {
  return {
    id,
    type: 'entry',
    type_label: 'Entrada',
    quantity: '1500.000',
    unit_cost: '3.8000',
    total: '5700.0000',
    stock_after: '1500.000',
    average_cost_after: '3.8000',
    supplier: 'Distribuidora del Sur',
    invoice_number: 'F-001',
    reason: null,
    creator: { id: 1, name: 'Ana Gómez' },
    created_at: '2026-12-15T16:00:00+00:00',
    ...overrides,
  }
}
