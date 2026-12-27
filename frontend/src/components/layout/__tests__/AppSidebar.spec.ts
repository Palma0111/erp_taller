import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { signInAs } from '@/composables/__tests__/session'
import type { Role } from '@/types/auth'
import AppSidebar from '../AppSidebar.vue'

async function mountAs(role: Role) {
  await signInAs(role)
  const stub = { render: () => null }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'dashboard', component: stub },
      { path: '/flota', name: 'fleet', component: stub },
      { path: '/ordenes', name: 'work-orders', component: stub },
      { path: '/inventario', name: 'products', component: stub },
      { path: '/combustible/tanques', name: 'fuel-tanks', component: stub },
      { path: '/configuracion/taller', name: 'settings-workshop', component: stub },
      { path: '/mi-cuenta', name: 'account', component: stub, meta: { module: 'account' } },
      { path: '/login', name: 'login', component: stub },
    ],
  })
  await router.push('/mi-cuenta')
  await router.isReady()
  const wrapper = mount(AppSidebar, { props: { open: false }, global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

function moduleLabels(wrapper: Awaited<ReturnType<typeof mountAs>>): string[] {
  return wrapper.findAll('.sidebar-nav .sidebar-label').map((label) => label.text())
}

describe('AppSidebar', () => {
  it('muestra el nombre y el rol de la sesión', async () => {
    const wrapper = await mountAs('inventory_manager')

    expect(wrapper.get('.sidebar-user').text()).toContain('Ana Gómez')
    expect(wrapper.get('.sidebar-user').text()).toContain('Encargado de inventario')
  })

  it('enlaza a Mi cuenta y la marca activa en su ruta', async () => {
    const wrapper = await mountAs('mechanic')

    const link = wrapper.findAll('a.sidebar-link').find((a) => a.text() === 'Mi cuenta')!
    expect(link.attributes('href')).toBe('/mi-cuenta')
    expect(link.classes()).toContain('is-active')
  })

  it('el administrador ve Configuración', async () => {
    expect(moduleLabels(await mountAs('admin'))).toContain('Configuración')
  })

  it.each<[Role, string[]]>([
    ['admin', ['Panel', 'Flota', 'Órdenes', 'Inventario', 'Combustible', 'Configuración']],
    ['reception', ['Panel', 'Flota', 'Órdenes', 'Inventario']],
    ['mechanic', ['Panel', 'Flota', 'Órdenes']],
    ['inventory_manager', ['Panel', 'Flota', 'Inventario', 'Combustible']],
    ['fuel_dispatcher', ['Panel', 'Flota', 'Combustible']],
  ])('%s ve solo sus módulos', async (role, modules) => {
    expect(moduleLabels(await mountAs(role))).toEqual(modules)
  })

  it.each<Role>(['admin', 'reception', 'mechanic', 'inventory_manager', 'fuel_dispatcher'])(
    '%s ve Flota en lugar de Clientes, con enlace a los vehículos',
    async (role) => {
      const wrapper = await mountAs(role)

      expect(moduleLabels(wrapper)).not.toContain('Clientes')
      const item = wrapper.findAll('.sidebar-nav li').find((li) => li.text().includes('Flota'))!
      expect(item.get('a').attributes('href')).toBe('/flota')
    },
  )

  it.each<Role>(['admin', 'inventory_manager', 'fuel_dispatcher'])(
    '%s ve Combustible disponible, con enlace a los tanques',
    async (role) => {
      const wrapper = await mountAs(role)

      const item = wrapper.findAll('.sidebar-nav li').find((li) => li.text().includes('Combustible'))!
      expect(item.get('a').attributes('href')).toBe('/combustible/tanques')
      expect(item.find('.is-upcoming').exists()).toBe(false)
      expect(item.text()).not.toContain('Próximamente')
    },
  )

  it('muestra el rol del despachador al pie', async () => {
    const wrapper = await mountAs('fuel_dispatcher')

    expect(wrapper.get('.sidebar-user').text()).toContain('Despachador de combustible')
  })
})
