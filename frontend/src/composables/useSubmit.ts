import { ref, shallowRef } from 'vue'
import { ApiError, toApiError } from '@/services/apiError'

/**
 * Estado de una acción que modifica datos (guardar, eliminar).
 * Evita envíos dobles y deja el error de la API listo para mostrarlo.
 */
export function useSubmit() {
  const busy = ref(false)
  const error = shallowRef<ApiError | null>(null)

  /** Ejecuta la acción; devuelve true si terminó sin error. */
  async function submit(action: () => Promise<void>): Promise<boolean> {
    if (busy.value) return false
    busy.value = true
    error.value = null

    try {
      await action()
      return true
    } catch (caught) {
      error.value = toApiError(caught)
      return false
    } finally {
      busy.value = false
    }
  }

  function reset(): void {
    error.value = null
  }

  return { busy, error, submit, reset }
}
