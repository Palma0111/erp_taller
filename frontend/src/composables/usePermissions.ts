import type { Permission } from '@/types/auth'
import { useAuth } from './useAuth'

/**
 * Qué puede hacer el usuario de la sesión. Solo consulta la lista de permisos
 * que manda la API: la interfaz no repite la matriz de roles. Sin sesión, no
 * puede nada. Ocultar un botón no protege nada: la API vuelve a revisar.
 */
export function usePermissions() {
  const { user } = useAuth()

  function can(permission: Permission): boolean {
    return user.value?.permissions.includes(permission) ?? false
  }

  return { can }
}
