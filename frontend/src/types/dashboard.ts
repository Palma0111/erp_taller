import type { FuelReadingIssue, FuelTank, FuelType } from '@/types/fuel'

/**
 * Indicadores del Panel, como los devuelve GET /dashboard. Una sección es null
 * si el rol no puede ver su módulo.
 */
export interface Dashboard {
  work_orders: {
    received: number
    in_progress: number
    completed: number
    /** Con fecha prometida vencida y sin entregar ni cancelar. */
    overdue: number
  } | null
  delivered_this_month: {
    /** Mes en curso en la hora del taller: "2026-12". */
    month: string
    count: number
    /** Monto con 2 decimales, como texto: "1234.50". null: el rol no lo ve. */
    total: string | null
  } | null
  /** Productos activos en su mínimo o por debajo. */
  low_stock_products: number | null
  fuel: {
    /** Tanques activos en su mínimo o por debajo; un mínimo de 0 no avisa. */
    low_stock_tanks: number
    /** Los activos, por nombre. Galones con 3 decimales, como texto. */
    tanks: (Pick<FuelTank, 'id' | 'name' | 'capacity' | 'stock' | 'min_stock' | 'low_stock'> & {
      fuel_type: FuelType
    })[]
    /** Hoy en la hora del taller, sin los anulados. */
    today: {
      date: string
      dispatches: number
      gallons: string
      /** Los que registró el usuario. null: el rol no despacha. */
      mine: { dispatches: number; gallons: string } | null
    }
    /** Del día 1 a hoy, en días del taller. */
    this_month: {
      from: string
      to: string
      /** Sin los anulados, igual que los galones. */
      dispatches: number
      /** Con 3 decimales, como texto: "1500.500". */
      gallons: string
      out_of_range_vehicles: number
      /** Despachos vigentes con lecturas para revisar. */
      unusual_readings: number
    }
    /** Los últimos, del más reciente al más antiguo, anulados incluidos. */
    recent_dispatches: {
      id: number
      dispatched_at: string
      tank: { id: number; name: string }
      fleet_vehicle: { id: number; plate: string }
      driver: { id: number; name: string }
      gallons: string
      is_voided: boolean
      reading_issues: FuelReadingIssue[]
    }[]
    fleet_sync: {
      /** stale: la última tiene más de 3 horas; never: ninguna ha terminado. */
      status: 'ok' | 'failed' | 'stale' | 'never'
      last_run_at: string | null
    }
  } | null
  timezone: string
}
