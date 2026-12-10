import type { Ref } from 'vue'
import type { NavigationGuardWithThis, RouteLocationRaw, Router } from 'vue-router'
import type { User } from '@/types/auth'

/** Ruta a la que se entra cuando no hay otra pedida, o la pedida no es válida. */
export const HOME_PATH = '/'

/**
 * Solo se vuelve a rutas internas. Un ?redirect=https://otro-sitio o
 * ?redirect=//otro-sitio no puede sacar a nadie de la aplicación.
 */
export function safeRedirect(value: unknown): string {
  if (typeof value !== 'string') return HOME_PATH
  if (!value.startsWith('/') || value.startsWith('//') || value.startsWith('/\\')) return HOME_PATH
  if (value === '/login' || value.startsWith('/login?')) return HOME_PATH
  return value
}

/** Lo que la guardia necesita de la sesión; useAuth() lo cumple. */
export interface SessionState {
  user: Readonly<Ref<User | null>>
  loadSession: () => Promise<void>
}

/** Destino del login: guarda la ruta pedida para volver a ella después. */
export function loginLocation(redirect: string): RouteLocationRaw {
  return { name: 'login', query: { redirect } }
}

/**
 * Sin sesión, ninguna vista del ERP se muestra: se va al login. Con sesión,
 * el login no tiene sentido: se va a la ruta pedida o al inicio.
 */
export function createAuthGuard(session: SessionState): NavigationGuardWithThis<undefined> {
  return async (to) => {
    await session.loadSession()
    const signedIn = session.user.value !== null

    if (to.meta.public) {
      return signedIn && to.name === 'login' ? safeRedirect(to.query.redirect) : true
    }

    return signedIn ? true : loginLocation(to.fullPath)
  }
}

/**
 * La sesión venció a mitad del uso: se marca y se lleva al login, que vuelve
 * después a la vista donde estaba la persona.
 */
export function handleSessionExpired(router: Router, expireSession: () => void): void {
  expireSession()
  const current = router.currentRoute.value
  if (current.meta.public) return
  void router.replace(loginLocation(current.fullPath))
}
