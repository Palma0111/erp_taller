import { readonly, ref, shallowRef } from 'vue'
import { ApiError } from '@/services/apiError'
import * as authService from '@/services/auth'
import type { LoginPayload, Role, User } from '@/types/auth'

// Estado compartido por toda la aplicación: hay una sola sesión.
const user = shallowRef<User | null>(null)
const sessionExpired = ref(false)
let sessionLoad: Promise<void> | null = null

const isUnauthenticated = (error: unknown) => error instanceof ApiError && error.status === 401

/**
 * Pregunta a la API quién es el usuario de la cookie de sesión. Se hace una
 * sola vez al abrir la app; si falla por la red, se reintenta en la siguiente
 * navegación en lugar de dar por cerrada la sesión para siempre.
 */
function loadSession(): Promise<void> {
  sessionLoad ??= authService
    .getCurrentUser()
    .then((current) => {
      user.value = current
    })
    .catch((error: unknown) => {
      user.value = null
      if (!isUnauthenticated(error)) sessionLoad = null
    })
  return sessionLoad
}

async function login(payload: LoginPayload): Promise<void> {
  await authService.getCsrfCookie()
  user.value = await authService.login(payload)
  sessionExpired.value = false
  sessionLoad = Promise.resolve()
}

/**
 * Cierra la sesión en la API. Un 401 significa que ya había vencido, así que
 * también cuenta como cerrada; cualquier otro error se propaga y la sesión
 * local sigue abierta, porque en el servidor también lo está.
 */
async function logout(): Promise<void> {
  try {
    await authService.logout()
  } catch (error) {
    if (!isUnauthenticated(error)) throw error
  }
  user.value = null
  sessionExpired.value = false
}

/**
 * Vuelve a pedir el usuario a la API, sin cerrar la sesión local. Se usa
 * cuando la API niega una acción (403): quizá el administrador cambió el rol,
 * y así los botones muestran lo que ahora se puede hacer. Si falla, se deja
 * todo como estaba; un 401 lo atiende la próxima petición.
 */
async function refreshSession(): Promise<void> {
  if (user.value === null) return
  try {
    user.value = await authService.getCurrentUser()
  } catch {
    // Sin cambios: ver arriba.
  }
}

/** Simula un rol (null: vuelve al propio). Los permisos pasan a ser los suyos. */
async function simulateRole(role: Role | null): Promise<void> {
  user.value = await authService.simulateRole(role)
}

/** La API respondió 401 a mitad del uso: la sesión venció. */
function expireSession(): void {
  user.value = null
  sessionExpired.value = true
  sessionLoad = Promise.resolve()
}

export function useAuth() {
  return {
    user: readonly(user),
    sessionExpired: readonly(sessionExpired),
    loadSession,
    login,
    logout,
    expireSession,
    refreshSession,
    simulateRole,
  }
}
