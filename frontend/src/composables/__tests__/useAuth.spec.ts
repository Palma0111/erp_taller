import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { User } from '@/types/auth'

vi.mock('@/services/auth', () => ({
  getCsrfCookie: vi.fn(),
  login: vi.fn(),
  logout: vi.fn(),
  getCurrentUser: vi.fn(),
}))

// role, role_label y permissions completan el usuario que devuelve me (Issue #55).
const ana: User = {
  id: 1,
  name: 'Ana Gómez',
  email: 'ana@taller.test',
  role: 'admin',
  role_label: 'Administrador',
  permissions: [],
}

// useAuth guarda la sesión a nivel de módulo: cada prueba carga módulos
// nuevos para empezar sin sesión. ApiError viene de la misma carga.
async function load() {
  vi.resetModules()
  const service = vi.mocked(await import('@/services/auth'))
  const { ApiError } = await import('@/services/apiError')
  const { useAuth } = await import('../useAuth')
  return {
    service,
    auth: useAuth(),
    unauthenticated: () => new ApiError(401, 'UNAUTHENTICATED', 'No autenticado.'),
    networkError: () => new ApiError(null, 'NETWORK_ERROR', 'Sin conexión.'),
  }
}

describe('useAuth', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('pide la cookie CSRF antes de iniciar sesión y guarda el usuario', async () => {
    const { service, auth } = await load()
    const order: string[] = []
    service.getCsrfCookie.mockImplementation(async () => {
      order.push('csrf')
    })
    service.login.mockImplementation(async () => {
      order.push('login')
      return ana
    })

    await auth.login({ email: 'ana@taller.test', password: 'clave-segura-1' })

    expect(order).toEqual(['csrf', 'login'])
    expect(service.login).toHaveBeenCalledWith({ email: 'ana@taller.test', password: 'clave-segura-1' })
    expect(auth.user.value).toEqual(ana)
  })

  it('no guarda usuario si el login falla', async () => {
    const { service, auth } = await load()
    service.login.mockRejectedValue(new Error('credenciales'))

    await expect(auth.login({ email: 'ana@taller.test', password: 'mala' })).rejects.toThrow()
    expect(auth.user.value).toBeNull()
  })

  it('carga la sesión una sola vez al abrir la app', async () => {
    const { service, auth } = await load()
    service.getCurrentUser.mockResolvedValue(ana)

    await Promise.all([auth.loadSession(), auth.loadSession()])
    await auth.loadSession()

    expect(service.getCurrentUser).toHaveBeenCalledOnce()
    expect(auth.user.value).toEqual(ana)
  })

  it('sin sesión en la API queda sin usuario y no vuelve a preguntar', async () => {
    const { service, auth, unauthenticated } = await load()
    service.getCurrentUser.mockRejectedValue(unauthenticated())

    await auth.loadSession()
    await auth.loadSession()

    expect(auth.user.value).toBeNull()
    expect(service.getCurrentUser).toHaveBeenCalledOnce()
  })

  it('si la red falla, vuelve a preguntar en la siguiente navegación', async () => {
    const { service, auth, networkError } = await load()
    service.getCurrentUser.mockRejectedValueOnce(networkError()).mockResolvedValueOnce(ana)

    await auth.loadSession()
    expect(auth.user.value).toBeNull()

    await auth.loadSession()
    expect(auth.user.value).toEqual(ana)
  })

  it('cerrar sesión limpia el usuario', async () => {
    const { service, auth } = await load()
    service.login.mockResolvedValue(ana)
    await auth.login({ email: 'ana@taller.test', password: 'clave-segura-1' })

    await auth.logout()

    expect(service.logout).toHaveBeenCalledOnce()
    expect(auth.user.value).toBeNull()
  })

  it('un 401 al cerrar sesión cuenta como cerrada: ya había vencido', async () => {
    const { service, auth, unauthenticated } = await load()
    service.login.mockResolvedValue(ana)
    service.logout.mockRejectedValue(unauthenticated())
    await auth.login({ email: 'ana@taller.test', password: 'clave-segura-1' })

    await auth.logout()

    expect(auth.user.value).toBeNull()
  })

  it('otro error al cerrar sesión la deja abierta, como sigue en el servidor', async () => {
    const { service, auth, networkError } = await load()
    service.login.mockResolvedValue(ana)
    service.logout.mockRejectedValue(networkError())
    await auth.login({ email: 'ana@taller.test', password: 'clave-segura-1' })

    await expect(auth.logout()).rejects.toMatchObject({ code: 'NETWORK_ERROR' })
    expect(auth.user.value).toEqual(ana)
  })

  it('marca la sesión vencida y la limpia al volver a entrar', async () => {
    const { service, auth } = await load()
    service.login.mockResolvedValue(ana)
    await auth.login({ email: 'ana@taller.test', password: 'clave-segura-1' })

    auth.expireSession()
    expect(auth.user.value).toBeNull()
    expect(auth.sessionExpired.value).toBe(true)

    await auth.loadSession()
    expect(service.getCurrentUser).not.toHaveBeenCalled()

    await auth.login({ email: 'ana@taller.test', password: 'clave-segura-1' })
    expect(auth.sessionExpired.value).toBe(false)
  })
})
