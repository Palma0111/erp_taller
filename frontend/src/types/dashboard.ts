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
    /** Del día 1 a hoy, en días del taller. */
    this_month: {
      from: string
      to: string
      /** Sin los anulados, igual que los galones. */
      dispatches: number
      /** Con 3 decimales, como texto: "1500.500". */
      gallons: string
      out_of_range_vehicles: number
    }
    fleet_sync: {
      /** stale: la última tiene más de 3 horas; never: ninguna ha terminado. */
      status: 'ok' | 'failed' | 'stale' | 'never'
      last_run_at: string | null
    }
  } | null
  timezone: string
}
