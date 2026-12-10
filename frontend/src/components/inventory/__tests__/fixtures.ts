import type { Paginated } from '@/types/api'
import type { Product, StockMovement } from '@/types/product'

export function product(id: number, overrides: Partial<Product> = {}): Product {
  return {
    id,
    code: 'PF-1001',
    name: 'Pastillas de freno delanteras',
    description: null,
    unit: 'juego',
    cost: '20.00',
    price: '35.50',
    min_stock: '2.00',
    stock: '5.00',
    low_stock: false,
    is_active: true,
    created_at: '2026-12-10T15:00:00+00:00',
    updated_at: '2026-12-10T15:00:00+00:00',
    ...overrides,
  }
}

export function movement(id: number, overrides: Partial<StockMovement> = {}): StockMovement {
  return {
    id,
    type: 'entry',
    type_label: 'Entrada',
    quantity: '5.00',
    stock_after: '5.00',
    unit_cost: '20.00',
    reason: 'Factura 1234',
    work_order: null,
    creator: { id: 1, name: 'Ana Admin' },
    created_at: '2026-12-10T15:00:00+00:00',
    ...overrides,
  }
}

export function page<T>(data: T[], overrides: Partial<Paginated<T>['meta']> = {}): Paginated<T> {
  return {
    data,
    meta: {
      current_page: 1,
      last_page: 1,
      per_page: 15,
      total: data.length,
      from: data.length ? 1 : null,
      to: data.length || null,
      ...overrides,
    },
  }
}
