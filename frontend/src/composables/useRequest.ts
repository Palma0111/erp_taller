import { ref, shallowRef, type Ref, type ShallowRef } from 'vue'
import { ApiError, toApiError } from '@/services/apiError'

export interface Request<T, A extends unknown[]> {
  data: ShallowRef<T | null>
  loading: Ref<boolean>
  error: ShallowRef<ApiError | null>
  /** Ejecuta la petición; devuelve null si falló o si otra más nueva la reemplazó. */
  run: (...args: A) => Promise<T | null>
}

/**
 * Estado de una petición de lectura (datos, carga y error).
 * Si se lanza otra antes de que termine la anterior, la respuesta vieja
 * se descarta: así un cambio rápido de página no pisa datos más nuevos.
 */
export function useRequest<T, A extends unknown[]>(
  request: (...args: A) => Promise<T>,
): Request<T, A> {
  const data = shallowRef<T | null>(null)
  const loading = ref(false)
  const error = shallowRef<ApiError | null>(null)
  let latest = 0

  async function run(...args: A): Promise<T | null> {
    const current = ++latest
    loading.value = true
    error.value = null

    try {
      const result = await request(...args)
      if (current !== latest) return null
      data.value = result
      return result
    } catch (caught) {
      if (current !== latest) return null
      error.value = toApiError(caught)
      return null
    } finally {
      if (current === latest) loading.value = false
    }
  }

  return { data, loading, error, run }
}
