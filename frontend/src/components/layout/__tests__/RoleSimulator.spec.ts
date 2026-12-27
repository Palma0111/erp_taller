import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { signInAs, userWithRole } from '@/composables/__tests__/session'
import { useAuth } from '@/composables/useAuth'
import { ApiError } from '@/services/apiError'
import * as authService from '@/services/auth'
import type { Role, User } from '@/types/auth'
import RoleSimulator from '../RoleSimulator.vue'

/** Sesión de la cuenta root, sin simular o simulando otro. */
function rootUser(simulated: Role | null = null): User {
  return userWithRole(simulated ?? 'admin', {
    simulation: {
      active: simulated !== null,
      own_role_label: 'Root',
      roles: [
        { value: 'admin', label: 'Administrador' },
        { value: 'mechanic', label: 'Mecánico' },
      ],
    },
  })
}

async function mountWith(user: User, path = '/') {
  await signInAs('admin')
  vi.mocked(authService.login).mockResolvedValue(user)
  await useAuth().login({ email: user.email, password: 'clave-de-prueba' })

  const stub = { render: () => null }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'dashboard', component: stub },
      { path: '/usuarios', name: 'users', component: stub, meta: { permission: 'users.manage' } },
      { path: '/sin-acceso', name: 'forbidden', component: stub },
    ],
  })
  await router.push(path)
  const wrapper = mount(RoleSimulator, { global: { plugins: [router] } })
  return { wrapper, router }
}

describe('RoleSimulator', () => {
  beforeEach(() => {
    vi.spyOn(authService, 'simulateRole').mockImplementation(async (role) => rootUser(role))
  })
  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('no aparece si la API no manda la simulación', async () => {
    const { wrapper } = await mountWith(userWithRole('admin'))

    expect(wrapper.find('select').exists()).toBe(false)
  })

  it('simula el rol elegido, avisa y pide recargar la vista', async () => {
    const { wrapper } = await mountWith(rootUser())
    expect(wrapper.get('select').element.value).toBe('')

    await wrapper.get('select').setValue('mechanic')
    await flushPromises()

    expect(authService.simulateRole).toHaveBeenCalledWith('mechanic')
    expect(useAuth().user.value?.role).toBe('mechanic')
    expect(wrapper.text()).toContain('Simulando el rol')
    expect(wrapper.get('select').element.value).toBe('mechanic')
    expect(wrapper.emitted('changed')).toHaveLength(1)
  })

  it('«Salir» vuelve al rol propio, y desde Sin acceso lleva al Panel', async () => {
    const { wrapper, router } = await mountWith(rootUser('mechanic'), '/sin-acceso')

    await wrapper.get('button').trigger('click')
    await flushPromises()

    expect(authService.simulateRole).toHaveBeenCalledWith(null)
    expect(wrapper.find('button').exists()).toBe(false)
    expect(router.currentRoute.value.name).toBe('dashboard')
  })

  it('si el rol simulado no puede ver la ruta actual, muestra Sin acceso', async () => {
    const { wrapper, router } = await mountWith(rootUser(), '/usuarios')

    await wrapper.get('select').setValue('mechanic')
    await flushPromises()

    expect(router.currentRoute.value.name).toBe('forbidden')
    expect(wrapper.emitted('changed')).toBeUndefined()
  })

  it('si falla, sigue con el rol que tenía', async () => {
    vi.mocked(authService.simulateRole).mockRejectedValue(
      new ApiError(null, 'NETWORK_ERROR', 'Sin conexión.'),
    )
    const { wrapper } = await mountWith(rootUser())

    await wrapper.get('select').setValue('mechanic')
    await flushPromises()

    expect(wrapper.get('select').element.value).toBe('')
    expect(useAuth().user.value?.simulation?.active).toBe(false)
  })
})
