/** Respuesta de un recurso individual de la API (`{ data: ... }`). */
export interface Resource<T> {
  data: T
}

/** Metadatos de paginación que envía Laravel en los listados. */
export interface PaginationMeta {
  current_page: number
  last_page: number
  per_page: number
  total: number
  from: number | null
  to: number | null
}

/** Listado paginado de la API (`{ data: [...], meta: {...} }`). */
export interface Paginated<T> {
  data: T[]
  meta: PaginationMeta
}

/** Error de un campo concreto, como lo devuelve la validación de la API. */
export interface ApiErrorDetail {
  field: string
  message: string
}

/** Cuerpo de toda respuesta de error de la API. */
export interface ApiErrorBody {
  error: {
    code: string
    message: string
    details: ApiErrorDetail[]
  }
}
