/**
 * Producto del catálogo (ProductResource). Montos y cantidades llegan como
 * texto con 2 decimales ("24.99") y así se muestran, igual que en las órdenes.
 */
export interface Product {
  id: number
  /** Guardado en mayúsculas; conserva espacios y guiones internos. */
  code: string
  name: string
  description: string | null
  /** pieza, litro, juego… */
  unit: string
  /** Costo de la última entrada. */
  cost: string
  price: string
  min_stock: string
  /** Solo cambia con entradas, ajustes y líneas de órdenes. */
  stock: string
  /** La existencia está en su mínimo o por debajo; lo decide la API. */
  low_stock: boolean
  is_active: boolean
  created_at: string
  updated_at: string
}

/**
 * Datos editables de un producto. La existencia y el costo no van: cambian
 * con entradas y ajustes. Precio y mínimo van como texto, tal como se
 * escribieron: la API valida los decimales.
 */
export interface ProductPayload {
  code: string
  name: string
  description: string | null
  unit: string
  price: string
  min_stock: string
  is_active: boolean
}

export interface StockEntryPayload {
  quantity: string
  unit_cost: string
  note: string | null
}

export interface StockAdjustmentPayload {
  counted_stock: string
  reason: string
}

export type StockMovementType = 'entry' | 'adjustment' | 'work_order_out' | 'work_order_return'

/** Movimiento del historial. La cantidad lleva signo: negativa si salió. */
export interface StockMovement {
  id: number
  type: StockMovementType
  type_label: string
  quantity: string
  stock_after: string
  unit_cost: string | null
  reason: string | null
  /** La orden de donde salió o a donde volvió la pieza. */
  work_order: { id: number; folio: string } | null
  creator: { id: number; name: string }
  created_at: string
}
