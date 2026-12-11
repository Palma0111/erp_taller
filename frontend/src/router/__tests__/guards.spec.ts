import { describe, expect, it, vi } from 'vitest'
import { shallowRef, type ShallowRef } from 'vue'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'
import type { User } from '@/types/auth'
import { createAuthGuard, handleSessionExpired, safeRedirect, type SessionState } from '../guards'

// role, role_label y permissions completan el usuario que devuelve me (Issue #55).
const ana: User = {
  id: 1,
  name: 'Ana Gómez',
  email: 'ana@taller.test',
  role: 'admin',
  role_label: 'Administrador',
  permissions: [],
}
const Empty = { render: () => null }

// La prueba cambia el usuario a mano; la app lo hace con useAuth.
type TestSession = SessionState & { user: ShallowRef<User | null> }

function session(user: User | null): TestSession {
  return { user: shallowRef(user), loadSession: vi.fn(async () => undefined) }
}

async function setup(state: SessionState, start = '/'): Promise<Router> {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', redirect: '/clientes' },
      { path: '/clientes', name: 'clients', component: Empty },
      { path: '/clientes/:id', name: 'client-detail', component: Empty },
      { path: '/login', name: 'login', component: Empty, meta: { public: true } },
    ],
  })
  router.beforeEach(createAuthGuard(state))
  await router.push(start)
  await router.isReady()
  return router
}

describe('safeRedirect', () => {
  it.each([
    ['/clientes/3?pagina=2', '/clientes/3?pagina=2'],
    ['/vehiculos/7', '/vehiculos/7'],
  ])('acepta la ruta interna %s', (value, expected) => {
    expect(safeRedirect(value)).toBe(expected)
  })

  it.each([
    ['https://otro-sitio.example', 'una URL externa'],
    ['//otro-sitio.example', 'una URL sin protocolo'],
    ['/\\otro-sitio.example', 'una barra invertida'],
    ['/login', 'el propio login'],
    ['/login?redirect=/clientes', 'el login con destino'],
    ['clientes', 'una ruta relativa'],
    [undefined, 'un valor vacío'],
    [['/clientes', '/x'], 'una lista'],
  ])('descarta %s (%s) y va al inicio', (value: unknown, _description: string) => {
    expect(safeRedirect(value)).toBe('/')
  })
})

describe('createAuthGuard', () => {
  it('sin sesión lleva al login y recuerda la ruta pedida', async () => {
    const router = await setup(session(null), '/clientes/3?pagina=2')

    expect(router.currentRoute.value.name).toBe('login')
    expect(router.currentRoute.value.query.redirect).toBe('/clientes/3?pagina=2')
  })

  it('sin sesión, desde la raíz, va al login y después a Clientes', async () => {
    // La raíz redirige a /clientes antes de que actúe la guardia.
    const router = await setup(session(null), '/')

    expect(router.currentRoute.value.fullPath).toBe('/login?redirect=/clientes')
  })

  it('espera a saber si hay sesión antes de decidir', async () => {
    const state = session(ana)
    await setup(state, '/clientes')

    expect(state.loadSession).toHaveBeenCalled()
  })

  it('con sesión deja pasar a las vistas del ERP', async () => {
    const router = await setup(session(ana), '/clientes/3')

    expect(router.currentRoute.value.name).toBe('client-detail')
  })

  it('con sesión, el login lleva a la ruta pedida', async () => {
    const router = await setup(session(ana), '/login?redirect=/clientes/3')

    expect(router.currentRoute.value.fullPath).toBe('/clientes/3')
  })

  it('con sesión, el login con un destino externo lleva al inicio', async () => {
    const router = await setup(session(ana), '/login?redirect=https://otro-sitio.example')

    expect(router.currentRoute.value.fullPath).toBe('/clientes')
  })

  it('al cerrar sesión, "atrás" no vuelve a mostrar las vistas del ERP', async () => {
    const state = session(ana)
    const router = await setup(state, '/clientes/3')

    state.user.value = null
    await router.replace('/login')
    await router.push('/clientes/3')

    expect(router.currentRoute.value.name).toBe('login')
  })
})

describe('handleSessionExpired', () => {
  it('marca la sesión vencida y lleva al login con la vista actual', async () => {
    const state = session(ana)
    const router = await setup(state, '/clientes/3')
    const expireSession = vi.fn(() => {
      state.user.value = null
    })

    handleSessionExpired(router, expireSession)
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('login'))

    expect(expireSession).toHaveBeenCalledOnce()
    expect(router.currentRoute.value.query.redirect).toBe('/clientes/3')
  })

  it('en el login solo marca la sesión vencida', async () => {
    const router = await setup(session(null), '/login')
    const expireSession = vi.fn()

    handleSessionExpired(router, expireSession)

    expect(expireSession).toHaveBeenCalledOnce()
    expect(router.currentRoute.value.fullPath).toBe('/login')
  })
})
