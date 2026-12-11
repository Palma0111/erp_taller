import { http } from './http'
import type { Paginated, Resource } from '@/types/api'
import type {
  ManagedUser,
  RoleOption,
  UserCreatePayload,
  UserFilters,
  UserPasswordPayload,
  UserUpdatePayload,
} from '@/types/user'

/** Busca por nombre o correo; sin includeInactive, solo los activos. */
export async function listUsers(filters: UserFilters = {}): Promise<Paginated<ManagedUser>> {
  const { data } = await http.get<Paginated<ManagedUser>>('/users', {
    params: {
      page: filters.page ?? 1,
      search: filters.search || undefined,
      include_inactive: filters.includeInactive ? 1 : undefined,
    },
  })
  return data
}

export async function listRoles(): Promise<RoleOption[]> {
  const { data } = await http.get<Resource<RoleOption[]>>('/users/roles')
  return data.data
}

export async function createUser(payload: UserCreatePayload): Promise<ManagedUser> {
  const { data } = await http.post<Resource<ManagedUser>>('/users', payload)
  return data.data
}

/** Reemplaza nombre, correo, rol y estado. Al desactivar, la API cierra sus sesiones. */
export async function updateUser(id: number, payload: UserUpdatePayload): Promise<ManagedUser> {
  const { data } = await http.put<Resource<ManagedUser>>(`/users/${id}`, payload)
  return data.data
}

/** Asigna una contraseña nueva a otro usuario; la API cierra sus sesiones. */
export async function setUserPassword(id: number, payload: UserPasswordPayload): Promise<void> {
  await http.put(`/users/${id}/password`, payload)
}
