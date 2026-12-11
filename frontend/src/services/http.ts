import axios, { type InternalAxiosRequestConfig } from 'axios'
import { toApiError } from './apiError'

const baseURL = import.meta.env.VITE_API_BASE_URL

if (!baseURL) {
  throw new Error('Falta la variable VITE_API_BASE_URL. Copia .env.example a .env.')
}

/** Sanctum entrega la cookie CSRF fuera de /api, en la raíz del backend. */
const csrfCookieURL = new URL('/sanctum/csrf-cookie', baseURL).toString()

/** Peticiones cuyo 401 es una respuesta esperada y no una sesión vencida. */
const EXPECTED_401_URLS = ['/auth/login', '/auth/me']

/**
 * Cliente HTTP único para hablar con la API del backend.
 * Todos los servicios de la aplicación deben usar esta instancia.
 *
 * La sesión viaja en una cookie de Sanctum: withCredentials la envía a la
 * API (otro puerto, mismo host) y withXSRFToken copia la cookie XSRF-TOKEN
 * en la cabecera X-XSRF-TOKEN, que Laravel exige en cada POST, PUT y DELETE.
 */
export const http = axios.create({
  baseURL,
  timeout: 30_000,
  withCredentials: true,
  withXSRFToken: true,
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
})

/** Pide a Sanctum la cookie CSRF; se llama antes del login. */
export async function refreshCsrfCookie(): Promise<void> {
  await http.get(csrfCookieURL)
}

let unauthenticatedHandler: (() => void) | null = null

/**
 * Registra qué hacer cuando la sesión vence a mitad del uso (un 401).
 * http no conoce el router ni el estado de la sesión; quien sí, se registra aquí.
 */
export function onUnauthenticated(handler: (() => void) | null): void {
  unauthenticatedHandler = handler
}

let forbiddenHandler: (() => void) | null = null

/**
 * Registra qué hacer cuando la API niega una acción (un 403). El error sigue
 * llegando a quien hizo la petición, que muestra su mensaje.
 */
export function onForbidden(handler: (() => void) | null): void {
  forbiddenHandler = handler
}

type RetriableConfig = InternalAxiosRequestConfig & { csrfRetried?: boolean }

// Toda petición fallida se rechaza con un ApiError con mensaje en español.
http.interceptors.response.use(
  (response) => response,
  async (error: unknown) => {
    if (axios.isAxiosError(error) && error.config) {
      const config: RetriableConfig = error.config
      const status = error.response?.status

      // 419: el token CSRF venció. Se renueva y se repite la petición una sola vez.
      if (status === 419 && !config.csrfRetried) {
        config.csrfRetried = true
        try {
          await refreshCsrfCookie()
          return await http.request(config)
        } catch (retryError) {
          return Promise.reject(toApiError(retryError))
        }
      }

      if (status === 401 && !EXPECTED_401_URLS.includes(config.url ?? '')) {
        unauthenticatedHandler?.()
      }

      if (status === 403) {
        forbiddenHandler?.()
      }
    }

    return Promise.reject(toApiError(error))
  },
)
