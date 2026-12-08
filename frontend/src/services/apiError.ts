import axios from 'axios'
import type { ApiErrorBody, ApiErrorDetail } from '@/types/api'

/**
 * Error de la API ya normalizado: todo fallo de una petición llega a las
 * vistas con esta forma y con un mensaje en español listo para mostrar.
 */
export class ApiError extends Error {
  constructor(
    /** Código HTTP; null si no hubo respuesta del servidor. */
    readonly status: number | null,
    /** Código de la API (VALIDATION_ERROR, CLIENT_NOT_FOUND...) o uno local. */
    readonly code: string,
    message: string,
    readonly details: ApiErrorDetail[] = [],
  ) {
    super(message)
    this.name = 'ApiError'
  }

  get isValidation(): boolean {
    return this.code === 'VALIDATION_ERROR'
  }

  get isNotFound(): boolean {
    return this.status === 404
  }

  /** Primer mensaje de cada campo, para mostrarlo junto al input. */
  fieldErrors(): Record<string, string> {
    const errors: Record<string, string> = {}
    for (const { field, message } of this.details) {
      errors[field] ??= message
    }
    return errors
  }
}

const NETWORK_ERROR_MESSAGE =
  'No se pudo conectar con el servidor. Revisa tu conexión e inténtalo de nuevo.'
const TIMEOUT_MESSAGE = 'El servidor tardó demasiado en responder. Inténtalo de nuevo.'
const UNEXPECTED_MESSAGE = 'Ocurrió un error inesperado. Inténtalo de nuevo.'

function isApiErrorBody(body: unknown): body is ApiErrorBody {
  if (typeof body !== 'object' || body === null || !('error' in body)) return false
  const error = (body as { error: unknown }).error
  return (
    typeof error === 'object' &&
    error !== null &&
    typeof (error as { code?: unknown }).code === 'string' &&
    typeof (error as { message?: unknown }).message === 'string'
  )
}

/** Convierte cualquier fallo de una petición en un ApiError. */
export function toApiError(error: unknown): ApiError {
  if (error instanceof ApiError) return error

  if (!axios.isAxiosError(error)) {
    return new ApiError(null, 'UNEXPECTED_ERROR', UNEXPECTED_MESSAGE)
  }

  const { response } = error
  if (!response) {
    if (error.code === 'ECONNABORTED' || error.code === 'ETIMEDOUT') {
      return new ApiError(null, 'TIMEOUT', TIMEOUT_MESSAGE)
    }
    return new ApiError(null, 'NETWORK_ERROR', NETWORK_ERROR_MESSAGE)
  }

  if (isApiErrorBody(response.data)) {
    const { code, message, details } = response.data.error
    return new ApiError(response.status, code, message, Array.isArray(details) ? details : [])
  }

  return new ApiError(
    response.status,
    'HTTP_ERROR',
    `El servidor respondió con un error inesperado (código ${response.status}).`,
  )
}
