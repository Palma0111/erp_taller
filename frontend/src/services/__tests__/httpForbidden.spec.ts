import type { AxiosAdapter, AxiosResponse, InternalAxiosRequestConfig } from 'axios'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { ApiError } from '../apiError'

type HttpModule = typeof import('../http')

/** Respuesta de error falsa con el cuerpo que manda la API. */
function reject(config: InternalAxiosRequestConfig, status: number, code: string, message: string) {
  const response = {
    status,
    statusText: '',
    data: { error: { code, message, details: [] } },
    headers: {},
    config,
  } as AxiosResponse
  return Promise.reject(
    Object.assign(new Error(`HTTP ${status}`), { isAxiosError: true, config, response }),
  )
}

describe('http: acción negada (403)', () => {
  let http: HttpModule

  beforeEach(async () => {
    vi.resetModules()
    vi.stubEnv('VITE_API_BASE_URL', 'http://localhost:8000/api')
    http = await import('../http')
  })

  afterEach(() => {
    http.onForbidden(null)
    vi.unstubAllEnvs()
  })

  it('avisa y deja el mensaje de la API a quien hizo la petición', async () => {
    const handler = vi.fn()
    http.onForbidden(handler)
    http.http.defaults.adapter = vi.fn<AxiosAdapter>((config) =>
      reject(config, 403, 'FORBIDDEN', 'No tienes permiso para realizar esta acción.'),
    )

    const failure = (await http.http.post('/clients').catch((error: unknown) => error)) as ApiError

    expect(handler).toHaveBeenCalledOnce()
    expect(failure.status).toBe(403)
    expect(failure.message).toBe('No tienes permiso para realizar esta acción.')
  })

  it('no avisa de otros errores', async () => {
    const handler = vi.fn()
    http.onForbidden(handler)
    http.http.defaults.adapter = vi.fn<AxiosAdapter>((config) =>
      reject(config, 409, 'CLIENT_HAS_VEHICLES', 'El cliente tiene vehículos.'),
    )

    await http.http.delete('/clients/3').catch(() => undefined)

    expect(handler).not.toHaveBeenCalled()
  })
})
