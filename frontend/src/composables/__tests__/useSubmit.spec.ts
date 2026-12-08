import { describe, expect, it, vi } from 'vitest'
import { ApiError } from '@/services/apiError'
import { useSubmit } from '../useSubmit'
import { deferred } from './deferred'

describe('useSubmit', () => {
  it('devuelve true y marca el envío en curso mientras dura', async () => {
    const pending = deferred<void>()
    const { busy, error, submit } = useSubmit()

    const result = submit(() => pending.promise)
    expect(busy.value).toBe(true)

    pending.resolve()
    await expect(result).resolves.toBe(true)
    expect(busy.value).toBe(false)
    expect(error.value).toBeNull()
  })

  it('ignora un segundo envío mientras el primero sigue en curso', async () => {
    const pending = deferred<void>()
    const action = vi.fn(() => pending.promise)
    const { submit } = useSubmit()

    const first = submit(action)
    await expect(submit(action)).resolves.toBe(false)

    pending.resolve()
    await first
    expect(action).toHaveBeenCalledTimes(1)
  })

  it('guarda el error de la API y devuelve false', async () => {
    const failure = new ApiError(409, 'CLIENT_HAS_VEHICLES', 'Tiene vehículos registrados.')
    const { busy, error, submit } = useSubmit()

    await expect(submit(() => Promise.reject(failure))).resolves.toBe(false)

    expect(error.value).toBe(failure)
    expect(busy.value).toBe(false)
  })

  it('convierte un fallo inesperado en un ApiError en español', async () => {
    const { error, submit } = useSubmit()

    await submit(() => Promise.reject(new Error('fallo interno')))

    expect(error.value).toBeInstanceOf(ApiError)
    expect(error.value?.code).toBe('UNEXPECTED_ERROR')
  })

  it('limpia el error anterior al volver a enviar y con reset', async () => {
    const failure = new ApiError(422, 'VALIDATION_ERROR', 'Los datos enviados no son válidos.')
    const { error, submit, reset } = useSubmit()

    await submit(() => Promise.reject(failure))
    await submit(() => Promise.resolve())
    expect(error.value).toBeNull()

    await submit(() => Promise.reject(failure))
    reset()
    expect(error.value).toBeNull()
  })
})
