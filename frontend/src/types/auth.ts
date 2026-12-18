/** Roles del taller; la API decide qué permite cada uno. */
export type Role = 'admin' | 'reception' | 'mechanic' | 'inventory_manager' | 'fuel_dispatcher'

/** Permisos que puede traer la sesión. La matriz por rol vive en la API. */
export type Permission =
  | 'clients.view'
  | 'vehicles.view'
  | 'work_orders.view'
  | 'products.view'
  | 'fuel.view'
  | 'clients.manage'
  | 'vehicles.manage'
  | 'work_orders.manage'
  | 'work_orders.diagnose'
  | 'work_orders.progress'
  | 'work_orders.close'
  | 'work_orders.items'
  | 'products.manage'
  | 'stock.manage'
  | 'settings.manage'
  | 'users.manage'
  | 'fuel.dispatch'
  | 'fuel.stock'
  | 'fuel.manage'
  | 'fuel.costs'

/** Simulación de roles; la API solo la manda a la cuenta root. */
export interface RoleSimulation {
  active: boolean
  /** Cómo se llama la cuenta sin simular («Root»), aunque se esté simulando otro. */
  own_role_label: string
  roles: readonly { value: Role; label: string }[]
}

/**
 * Usuario de la sesión, tal como lo devuelve GET /api/auth/me. Mientras simula
 * un rol, role, role_label y permissions son los del rol simulado.
 */
export interface User {
  id: number
  name: string
  email: string
  role: Role
  /** Nombre del rol para mostrar, en español. */
  role_label: string
  permissions: readonly Permission[]
  simulation?: RoleSimulation
}

export interface LoginPayload {
  email: string
  password: string
}

/** Cambio de la propia contraseña (PUT /api/auth/password). */
export interface ChangePasswordPayload {
  current_password: string
  password: string
  password_confirmation: string
}
