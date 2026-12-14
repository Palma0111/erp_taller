import { describe, expect, it, vi } from 'vitest'
import { shallowRef } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { userWithRole } from '@/composables/__tests__/session'
import type { User } from '@/types/auth'
import { createAuthGuard, FORBIDDEN_ROUTE } from '../guards'

const Empty = { render: () => null }

async function visit(user: User | null, path: string) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/clientes', name: 'clients', component: Empty },
      {
        path: '/configuracion',
        name: 'settings',
        component: Empty,
        meta: { permission: 'settings.manage' },
      },
      { path: '/sin-acceso', name: FORBIDDEN_ROUTE, component: Empty },
      { path: '/login', name: 'login', component: Empty, meta: { public: true } },
    ],
  })
  router.beforeEach(
    createAuthGuard({ user: shallowRef(user), loadSession: vi.fn(async () => undefined) }),
  )
  await router.push(path)
  await router.isReady()
  return router.currentRoute.value
}

describe('guardia: permisos por ruta', () => {
  it('con el permiso, entra', async () => {
    expect((await visit(userWithRole('admin'), '/configuracion')).name).toBe('settings')
  })

  it.each(['reception', 'mechanic', 'inventory_manager'] as const)(
    'sin el permiso (%s), muestra «Sin acceso»',
    async (role) => {
      expect((await visit(userWithRole(role), '/configuracion')).name).toBe(FORBIDDEN_ROUTE)
    },
  )

  it('sin sesión, va primero al login', async () => {
    const route = await visit(null, '/configuracion')

    expect(route.name).toBe('login')
    expect(route.query.redirect).toBe('/configuracion')
  })

  it('las rutas sin permiso declarado las ve cualquier rol', async () => {
    expect((await visit(userWithRole('mechanic'), '/clientes')).name).toBe('clients')
  })
})
