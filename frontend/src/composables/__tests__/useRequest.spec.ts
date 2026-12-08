import { describe, expect, it, vi } from 'vitest'
import { ApiError } from '@/services/apiError'
import { useRequest } from '../useRequest'
import { deferred } from './deferred'

describe('useRequest', () => {
  it('guarda los datos y apaga la carga al terminar', async () => {
    const request = vi.fn(async (id: number) => `cliente ${id}`)
    const { data, loading, error, run } = useRequest(request)

    const pending = run(7)
    expect(loading.value).toBe(true)

    await expect(pending).resolves.toBe('cliente 7')
    expect(request).toHaveBeenCalledWith(7)
    expect(data.value).toBe('cliente 7')
    expect(loading.value).toBe(false)
    expect(error.value).toBeNull()
  })

  it('guarda el error como ApiError y conserva los datos anteriores', async () => {
    const failure = new ApiError(404, 'CLIENT_NOT_FOUND', 'Cliente no encontrado.')
    const request = vi
      .fn<(id: number) => Promise<string>>()
      .mockResolvedValueOnce('cliente 1')
      .mockRejectedValueOnce(failure)
    const { data, loading, error, run } = useRequest(request)

    await run(1)
    await expect(run(2)).resolves.toBeNull()

    expect(error.value).toBe(failure)
    expect(data.value).toBe('cliente 1')
    expect(loading.value).toBe(false)
  })

  it('descarta una respuesta vieja que llega después de una nueva', async () => {
    const first = deferred<string>()
    const second = deferred<string>()
    const request = vi
      .fn<(page: number) => Promise<string>>()
      .mockReturnValueOnce(first.promise)
      .mockReturnValueOnce(second.promise)
    const { data, loading, run } = useRequest(request)

    const oldRun = run(1)
    const newRun = run(2)

    second.resolve('página 2')
    await expect(newRun).resolves.toBe('página 2')

    first.resolve('página 1')
    await expect(oldRun).resolves.toBeNull()

    expect(data.value).toBe('página 2')
    expect(loading.value).toBe(false)
  })

  it('mantiene la carga mientras la petición más nueva sigue pendiente', async () => {
    const first = deferred<string>()
    const second = deferred<string>()
    const request = vi
      .fn<(page: number) => Promise<string>>()
      .mockReturnValueOnce(first.promise)
      .mockReturnValueOnce(second.promise)
    const { loading, run } = useRequest(request)

    const oldRun = run(1)
    const newRun = run(2)

    first.resolve('página 1')
    await oldRun
    expect(loading.value).toBe(true)

    second.resolve('página 2')
    await newRun
    expect(loading.value).toBe(false)
  })

  it('ignora el error de una petición vieja', async () => {
    const first = deferred<string>()
    const request = vi
      .fn<(page: number) => Promise<string>>()
      .mockReturnValueOnce(first.promise)
      .mockResolvedValueOnce('página 2')
    const { data, error, run } = useRequest(request)

    const oldRun = run(1)
    await run(2)

    first.reject(new ApiError(500, 'INTERNAL_ERROR', 'Error interno del servidor.'))
    await expect(oldRun).resolves.toBeNull()

    expect(error.value).toBeNull()
    expect(data.value).toBe('página 2')
  })
})
