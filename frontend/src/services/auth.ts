import type { Resource } from '@/types/api'
import type { ChangePasswordPayload, LoginPayload, Role, User } from '@/types/auth'
import { http, refreshCsrfCookie } from './http'

/** Cookie CSRF de Sanctum; debe pedirse antes de iniciar sesión. */
export async function getCsrfCookie(): Promise<void> {
  await refreshCsrfCookie()
}

export async function login(payload: LoginPayload): Promise<User> {
  const { data } = await http.post<Resource<User>>('/auth/login', payload)
  return data.data
}

export async function logout(): Promise<void> {
  await http.post('/auth/logout')
}

/** Usuario de la sesión actual; sin sesión, la API responde 401. */
export async function getCurrentUser(): Promise<User> {
  const { data } = await http.get<Resource<User>>('/auth/me')
  return data.data
}

/** Simula un rol en esta sesión, o vuelve al propio con null. Solo root. */
export async function simulateRole(role: Role | null): Promise<User> {
  const { data } = role
    ? await http.put<Resource<User>>('/auth/simulated-role', { role })
    : await http.delete<Resource<User>>('/auth/simulated-role')
  return data.data
}

/** Cambia la propia contraseña; la API cierra las demás sesiones. */
export async function changePassword(payload: ChangePasswordPayload): Promise<void> {
  await http.put('/auth/password', payload)
}
