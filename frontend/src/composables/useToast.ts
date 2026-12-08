import { readonly, ref } from 'vue'

export interface Toast {
  id: number
  message: string
  variant: 'success' | 'danger'
}

const DURATION_MS = 4000

// Estado compartido por toda la aplicación: AppToaster lo pinta.
const toasts = ref<Toast[]>([])
let nextId = 1

function dismiss(id: number): void {
  toasts.value = toasts.value.filter((toast) => toast.id !== id)
}

function show(message: string, variant: Toast['variant']): void {
  const id = nextId++
  toasts.value = [...toasts.value, { id, message, variant }]
  window.setTimeout(() => dismiss(id), DURATION_MS)
}

/** Avisos breves que confirman una acción sin interrumpir. */
export function useToast() {
  return {
    toasts: readonly(toasts),
    success: (message: string) => show(message, 'success'),
    error: (message: string) => show(message, 'danger'),
    dismiss,
  }
}
