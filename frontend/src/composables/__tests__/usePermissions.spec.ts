import { beforeEach, describe, expect, it, vi } from 'vitest'
import { userWithRole } from './session'

vi.mock('@/services/auth', () => ({
  getCsrfCookie: vi.fn(),
  login: vi.fn(),
  logout: vi.fn(),
  getCurrentUser: vi.fn(),
  changePassword: vi.fn(),
}))

// La sesión vive a nivel de módulo: cada prueba carga módulos nuevos.
async function load() {
  vi.resetModules()
  const service = vi.mocked(await import('@/services/auth'))
  const { useAuth } = await import('../useAuth')
  const { usePermissions } = await import('../usePermissions')
  return { service, auth: useAuth(), permissions: usePermissions() }
}

describe('usePermissions', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('sin sesión no permite nada', async () => {
    const { permissions } = await load()

    expect(permissions.can('work_orders.manage')).toBe(false)
  })

  it('consulta los permisos que manda la API, no el nombre del rol', async () => {
    const { service, auth, permissions } = await load()
    service.login.mockResolvedValue(userWithRole('reception', { permissions: ['stock.manage'] }))

    await auth.login({ email: 'ana@taller.test', password: 'clave-segura-1' })

    expect(permissions.can('stock.manage')).toBe(true)
    expect(permissions.can('work_orders.manage')).toBe(false)
  })

  it('se actualiza al recargar la sesión', async () => {
    const { service, auth, permissions } = await load()
    service.login.mockResolvedValue(userWithRole('reception'))
    await auth.login({ email: 'ana@taller.test', password: 'clave-segura-1' })
    service.getCurrentUser.mockResolvedValue(userWithRole('mechanic'))

    await auth.refreshSession()

    expect(permissions.can('work_orders.manage')).toBe(false)
    expect(auth.user.value?.role).toBe('mechanic')
  })
})

describe('useAuth: refreshSession', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('sin sesión no llama a la API', async () => {
    const { service, auth } = await load()

    await auth.refreshSession()

    expect(service.getCurrentUser).not.toHaveBeenCalled()
  })

  it('si falla, deja la sesión como estaba', async () => {
    const { service, auth } = await load()
    service.login.mockResolvedValue(userWithRole('reception'))
    await auth.login({ email: 'ana@taller.test', password: 'clave-segura-1' })
    service.getCurrentUser.mockRejectedValue(new Error('sin red'))

    await auth.refreshSession()

    expect(auth.user.value?.role).toBe('reception')
  })
})
