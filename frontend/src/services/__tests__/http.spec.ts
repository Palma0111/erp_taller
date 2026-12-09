import type { AxiosAdapter, AxiosResponse, InternalAxiosRequestConfig } from 'axios'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { ApiError } from '../apiError'

type HttpModule = typeof import('../http')
type ApiErrorModule = typeof import('../apiError')

const API = 'http://localhost:8000/api'

/** Respuesta falsa: el adaptador decide el estado según la URL pedida. */
function respond(config: InternalAxiosRequestConfig, status: number, data: unknown = {}) {
  const response = { status, statusText: '', data, headers: {}, config } as AxiosResponse
  if (status >= 400) {
    const error = Object.assign(new Error(`HTTP ${status}`), {
      isAxiosError: true,
      config,
      response,
      code: 'ERR_BAD_REQUEST',
    })
    return Promise.reject(error)
  }
  return Promise.resolve(response)
}

function errorBody(code: string, message: string) {
  return { error: { code, message, details: [] } }
}

describe('http', () => {
  let http: HttpModule
  // resetModules carga módulos nuevos: ApiError debe venir de la misma carga.
  let apiError: ApiErrorModule
  let adapter: ReturnType<typeof vi.fn<AxiosAdapter>>

  beforeEach(async () => {
    vi.resetModules()
    vi.stubEnv('VITE_API_BASE_URL', API)
    http = await import('../http')
    apiError = await import('../apiError')
    adapter = vi.fn<AxiosAdapter>()
    http.http.defaults.adapter = adapter
  })

  afterEach(() => {
    http.onUnauthenticated(null)
    vi.unstubAllEnvs()
  })

  it('envía la cookie de sesión y la cabecera XSRF', () => {
    expect(http.http.defaults.withCredentials).toBe(true)
    expect(http.http.defaults.withXSRFToken).toBe(true)
  })

  it('pide la cookie CSRF en la raíz del backend, fuera de /api', async () => {
    adapter.mockImplementation((config) => respond(config, 204))

    await http.refreshCsrfCookie()

    expect(adapter.mock.calls[0]![0].url).toBe('http://localhost:8000/sanctum/csrf-cookie')
  })

  it('con un 419 renueva la cookie CSRF y repite la petición una vez', async () => {
    let attempts = 0
    adapter.mockImplementation((config) => {
      if (config.url?.endsWith('/sanctum/csrf-cookie')) return respond(config, 204)
      attempts++
      return attempts === 1
        ? respond(config, 419, errorBody('CSRF_TOKEN_MISMATCH', 'Tu sesión expiró.'))
        : respond(config, 201, { data: { id: 1 } })
    })

    const response = await http.http.post('/clients', { name: 'Ana' })

    expect(response.status).toBe(201)
    expect(adapter.mock.calls.map(([config]) => config.url)).toEqual([
      '/clients',
      'http://localhost:8000/sanctum/csrf-cookie',
      '/clients',
    ])
  })

  it('no repite más de una vez si el 419 persiste', async () => {
    adapter.mockImplementation((config) =>
      config.url?.endsWith('/sanctum/csrf-cookie')
        ? respond(config, 204)
        : respond(config, 419, errorBody('CSRF_TOKEN_MISMATCH', 'Tu sesión expiró.')),
    )

    const failure = await http.http.post('/clients').catch((error: unknown) => error)

    expect(failure).toBeInstanceOf(apiError.ApiError)
    expect((failure as ApiError).code).toBe('CSRF_TOKEN_MISMATCH')
    expect(adapter).toHaveBeenCalledTimes(3)
  })

  it('avisa cuando una petición recibe 401 a mitad del uso', async () => {
    const handler = vi.fn()
    http.onUnauthenticated(handler)
    adapter.mockImplementation((config) =>
      respond(config, 401, errorBody('UNAUTHENTICATED', 'No autenticado.')),
    )

    const failure = await http.http.get('/clients').catch((error: unknown) => error)

    expect(handler).toHaveBeenCalledOnce()
    expect((failure as ApiError).code).toBe('UNAUTHENTICATED')
  })

  it.each(['/auth/login', '/auth/me'])('no avisa del 401 esperado de %s', async (url) => {
    const handler = vi.fn()
    http.onUnauthenticated(handler)
    adapter.mockImplementation((config) =>
      respond(config, 401, errorBody('UNAUTHENTICATED', 'No autenticado.')),
    )

    await http.http.get(url).catch(() => undefined)

    expect(handler).not.toHaveBeenCalled()
  })
})
