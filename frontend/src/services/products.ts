import { http } from './http'
import type { Paginated, Resource } from '@/types/api'
import type {
  Product,
  ProductPayload,
  StockAdjustmentPayload,
  StockEntryPayload,
  StockMovement,
} from '@/types/product'

export interface ProductFilters {
  page?: number
  /** Busca por código o nombre. */
  search?: string
  /** Solo los que están en su mínimo o por debajo. */
  lowStock?: boolean
  /** Incluye los desactivados; por defecto la API solo lista activos. */
  includeInactive?: boolean
}

/** Catálogo ordenado por nombre. */
export async function listProducts(filters: ProductFilters = {}): Promise<Paginated<Product>> {
  const { data } = await http.get<Paginated<Product>>('/products', {
    params: {
      page: filters.page ?? 1,
      search: filters.search || undefined,
      low_stock: filters.lowStock ? 1 : undefined,
      include_inactive: filters.includeInactive ? 1 : undefined,
    },
  })
  return data
}

export async function getProduct(id: number): Promise<Product> {
  const { data } = await http.get<Resource<Product>>(`/products/${id}`)
  return data.data
}

/** Se crea sin existencia: la primera llega con una entrada. Un código repetido responde 409. */
export async function createProduct(payload: ProductPayload): Promise<Product> {
  const { data } = await http.post<Resource<Product>>('/products', payload)
  return data.data
}

export async function updateProduct(id: number, payload: ProductPayload): Promise<Product> {
  const { data } = await http.put<Resource<Product>>(`/products/${id}`, payload)
  return data.data
}

// Entradas y ajustes responden con el producto y su existencia nueva.

export async function registerStockEntry(id: number, payload: StockEntryPayload): Promise<Product> {
  const { data } = await http.post<Resource<Product>>(`/products/${id}/entries`, payload)
  return data.data
}

/** Si lo contado coincide con la existencia, la API no registra nada. */
export async function adjustStock(id: number, payload: StockAdjustmentPayload): Promise<Product> {
  const { data } = await http.post<Resource<Product>>(`/products/${id}/adjustments`, payload)
  return data.data
}

/** Del más reciente al más antiguo. */
export async function listStockMovements(id: number, page = 1): Promise<Paginated<StockMovement>> {
  const { data } = await http.get<Paginated<StockMovement>>(`/products/${id}/movements`, {
    params: { page },
  })
  return data
}
