import type { Role } from './auth'

/** Usuario en la gestión de usuarios (ManagedUserResource). */
export interface ManagedUser {
  id: number
  name: string
  email: string
  role: Role
  role_label: string
  is_active: boolean
  /** Única cuenta root: se ve, pero la API no deja modificarla. */
  is_root: boolean
  created_at: string
  updated_at: string
}

/** Rol que se puede asignar, con lo que hace (GET /users/roles). */
export interface RoleOption {
  value: Role
  label: string
  description: string
}

/** Reemplazo de un usuario (PUT). Desactivar es enviar is_active: false. */
export interface UserUpdatePayload {
  name: string
  email: string
  role: Role
  is_active: boolean
}

/** Alta de un usuario: nace activo y con contraseña. */
export interface UserCreatePayload {
  name: string
  email: string
  role: Role
  password: string
  password_confirmation: string
}

/** Contraseña nueva para otro usuario. */
export interface UserPasswordPayload {
  password: string
  password_confirmation: string
}

/** Filtros del listado. */
export interface UserFilters {
  page?: number
  search?: string
  includeInactive?: boolean
}

/** Lo que emite el formulario de usuario; al crear, también la contraseña. */
export interface UserFormValues {
  name: string
  email: string
  role: Role
  password?: string
  password_confirmation?: string
}
