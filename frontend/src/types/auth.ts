/** Usuario de la sesión, tal como lo devuelve GET /api/auth/me. */
export interface User {
  id: number
  name: string
  email: string
}

export interface LoginPayload {
  email: string
  password: string
}
