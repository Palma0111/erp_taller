/** Indicadores del Panel, como los devuelve GET /dashboard. */
export interface Dashboard {
  work_orders: {
    received: number
    in_progress: number
    completed: number
    /** Con fecha prometida vencida y sin entregar ni cancelar. */
    overdue: number
  }
  delivered_this_month: {
    /** Mes en curso en la hora del taller: "2026-12". */
    month: string
    count: number
    /** Monto con 2 decimales, como texto: "1234.50". */
    total: string
  }
  /** Productos activos en su mínimo o por debajo. */
  low_stock_products: number
  timezone: string
}
