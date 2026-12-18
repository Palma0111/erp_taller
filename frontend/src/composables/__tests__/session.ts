import { vi } from 'vitest'
import { useAuth } from '@/composables/useAuth'
import * as authService from '@/services/auth'
import type { Permission, Role, User } from '@/types/auth'

const ALL_PERMISSIONS: readonly Permission[] = [
  'clients.view',
  'vehicles.view',
  'work_orders.view',
  'products.view',
  'fuel.view',
  'clients.manage',
  'vehicles.manage',
  'work_orders.manage',
  'work_orders.diagnose',
  'work_orders.progress',
  'work_orders.close',
  'work_orders.items',
  'products.manage',
  'stock.manage',
  'settings.manage',
  'users.manage',
  'fuel.dispatch',
  'fuel.stock',
  'fuel.manage',
  'fuel.costs',
]

/**
 * Permisos de cada rol, como los manda la API en GET /auth/me. La matriz real
 * vive en el backend (Role::permissions); esta copia solo arma usuarios de
 * prueba.
 */
const PERMISSIONS: Record<Role, readonly Permission[]> = {
  admin: ALL_PERMISSIONS,
  reception: [
    'clients.view',
    'vehicles.view',
    'work_orders.view',
    'products.view',
    'clients.manage',
    'vehicles.manage',
    'work_orders.manage',
    'work_orders.diagnose',
    'work_orders.progress',
    'work_orders.close',
    'work_orders.items',
  ],
  mechanic: ['vehicles.view', 'work_orders.view', 'work_orders.diagnose', 'work_orders.progress'],
  inventory_manager: ['products.view', 'fuel.view', 'products.manage', 'stock.manage', 'fuel.stock', 'fuel.costs'],
  fuel_dispatcher: ['fuel.view', 'fuel.dispatch', 'fuel.stock'],
}

const LABELS: Record<Role, string> = {
  admin: 'Administrador',
  reception: 'Recepción',
  mechanic: 'Mecánico',
  inventory_manager: 'Encargado de inventario',
  fuel_dispatcher: 'Despachador de combustible',
}

/** Usuario de prueba con el rol dado. */
export function userWithRole(role: Role, overrides: Partial<User> = {}): User {
  return {
    id: 1,
    name: 'Ana Gómez',
    email: 'ana@taller.test',
    role,
    role_label: LABELS[role],
    permissions: PERMISSIONS[role],
    ...overrides,
  }
}

/**
 * Abre la sesión con un usuario del rol dado, sin hablar con la API. Las
 * vistas solo se montan con sesión: sin ella, no muestran sus acciones.
 */
export async function signInAs(role: Role): Promise<User> {
  const user = userWithRole(role)
  vi.spyOn(authService, 'getCsrfCookie').mockResolvedValue()
  vi.spyOn(authService, 'login').mockResolvedValue(user)
  await useAuth().login({ email: user.email, password: 'clave-de-prueba' })
  return user
}
