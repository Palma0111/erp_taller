import { AxiosError, AxiosHeaders, type AxiosResponse } from 'axios'
import { describe, expect, it } from 'vitest'
import { ApiError, toApiError } from '../apiError'

const config = { headers: new AxiosHeaders() }

function errorWithResponse(status: number, data: unknown): AxiosError {
  const response = { status, statusText: '', data, headers: {}, config } as AxiosResponse
  return new AxiosError('Request failed', AxiosError.ERR_BAD_RESPONSE, config, {}, response)
}

function errorWithoutResponse(code: string): AxiosError {
  return new AxiosError('Request failed', code, config, {})
}

describe('toApiError', () => {
  it('conserva código, mensaje y detalles del formato de error de la API', () => {
    const error = toApiError(
      errorWithResponse(422, {
        error: {
          code: 'VALIDATION_ERROR',
          message: 'Los datos enviados no son válidos.',
          details: [{ field: 'name', message: 'El campo nombre es obligatorio.' }],
        },
      }),
    )

    expect(error).toBeInstanceOf(ApiError)
    expect(error.status).toBe(422)
    expect(error.code).toBe('VALIDATION_ERROR')
    expect(error.message).toBe('Los datos enviados no son válidos.')
    expect(error.details).toEqual([{ field: 'name', message: 'El campo nombre es obligatorio.' }])
    expect(error.isValidation).toBe(true)
  })

  it('marca los 404 como recurso no encontrado', () => {
    const error = toApiError(
      errorWithResponse(404, {
        error: { code: 'CLIENT_NOT_FOUND', message: 'Cliente no encontrado.', details: [] },
      }),
    )

    expect(error.isNotFound).toBe(true)
    expect(error.isValidation).toBe(false)
  })

  it('usa una lista vacía si los detalles no son una lista', () => {
    const error = toApiError(
      errorWithResponse(409, {
        error: { code: 'CONFLICT', message: 'Conflicto.', details: 'inesperado' },
      }),
    )

    expect(error.details).toEqual([])
  })

  it('da un mensaje en español si el servidor no responde', () => {
    const error = toApiError(errorWithoutResponse(AxiosError.ERR_NETWORK))

    expect(error.status).toBeNull()
    expect(error.code).toBe('NETWORK_ERROR')
    expect(error.message).toBe(
      'No se pudo conectar con el servidor. Revisa tu conexión e inténtalo de nuevo.',
    )
  })

  it.each([AxiosError.ECONNABORTED, AxiosError.ETIMEDOUT])(
    'distingue el tiempo agotado (%s)',
    (code) => {
      const error = toApiError(errorWithoutResponse(code))

      expect(error.status).toBeNull()
      expect(error.code).toBe('TIMEOUT')
      expect(error.message).toBe('El servidor tardó demasiado en responder. Inténtalo de nuevo.')
    },
  )

  it('explica la respuesta que no tiene el formato de la API', () => {
    const error = toApiError(errorWithResponse(502, '<html>Bad Gateway</html>'))

    expect(error.status).toBe(502)
    expect(error.code).toBe('HTTP_ERROR')
    expect(error.message).toBe('El servidor respondió con un error inesperado (código 502).')
  })

  it('convierte un error que no es de Axios en un error inesperado', () => {
    const error = toApiError(new TypeError('x is undefined'))

    expect(error.status).toBeNull()
    expect(error.code).toBe('UNEXPECTED_ERROR')
    expect(error.message).toBe('Ocurrió un error inesperado. Inténtalo de nuevo.')
  })

  it('devuelve el mismo ApiError si ya está normalizado', () => {
    const original = new ApiError(409, 'CLIENT_HAS_VEHICLES', 'Tiene vehículos.')

    expect(toApiError(original)).toBe(original)
  })
})

describe('ApiError.fieldErrors', () => {
  it('devuelve el primer mensaje de cada campo', () => {
    const error = new ApiError(422, 'VALIDATION_ERROR', 'Los datos enviados no son válidos.', [
      { field: 'phone', message: 'El campo teléfono es obligatorio.' },
      { field: 'phone', message: 'El formato del campo teléfono no es válido.' },
      { field: 'name', message: 'El campo nombre es obligatorio.' },
    ])

    expect(error.fieldErrors()).toEqual({
      phone: 'El campo teléfono es obligatorio.',
      name: 'El campo nombre es obligatorio.',
    })
  })

  it('devuelve un objeto vacío si no hay detalles', () => {
    expect(new ApiError(404, 'NOT_FOUND', 'No existe.').fieldErrors()).toEqual({})
  })
})
