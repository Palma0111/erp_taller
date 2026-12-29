import type { Ref } from 'vue'
import type { NavigationGuardWithThis, RouteLocationRaw, Router } from 'vue-router'
import type { Permission, User } from '@/types/auth'

// Lo que cada ruta declara en meta. Vive aquí, junto a la guardia que lo lee.
declare module 'vue-router' {
  interface RouteMeta {
    /** Título de la vista; se usa en la pestaña del navegador. */
    title?: string
    /** Módulo de la sidebar que queda marcado como activo. */
    module?: string
    /** Se ve sin sesión, como el login. Por defecto, toda ruta exige sesión. */
    public?: boolean
    /** Permiso que exige la ruta; sin él se muestra «Sin acceso». */
    permission?: Permission
  }
}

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

/** Página que explica que el rol no permite entrar a una ruta. */
export const FORBIDDEN_ROUTE = 'forbidden'

/** Página de una dirección que no existe. */
export const NOT_FOUND_ROUTE = 'not-found'

/**
 * Sin sesión, ninguna vista del ERP se muestra: se va al login. Con sesión,
 * el login no tiene sentido: se va a la ruta pedida o al inicio. Una ruta con
 * meta.permission exige ese permiso; sin él se muestra «Sin acceso».
 */
export function createAuthGuard(session: SessionState): NavigationGuardWithThis<undefined> {
  return async (to) => {
    await session.loadSession()
    const signedIn = session.user.value !== null

    if (to.meta.public) {
      return signedIn && to.name === 'login' ? safeRedirect(to.query.redirect) : true
    }

    if (!signedIn) return loginLocation(to.fullPath)

    const permission = to.meta.permission
    if (permission && !session.user.value?.permissions.includes(permission)) {
      return { name: FORBIDDEN_ROUTE }
    }

    return true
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
