import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import FleetSectionView from '../FleetSectionView.vue'

const stub = { render: () => null }

async function mountAt(url: string) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/flota', name: 'fleet', component: stub },
      { path: '/flota/conductores', name: 'fleet-drivers', component: stub },
      { path: '/flota/sincronizaciones', name: 'fleet-sync-runs', component: stub },
    ],
  })
  await router.push(url)
  const wrapper = mount(FleetSectionView, {
    global: { plugins: [router], stubs: { FleetSyncStatus: { template: '<div class="sync-stub" />' } } },
  })
  await flushPromises()
  return wrapper
}

describe('FleetSectionView', () => {
  it.each(['/flota', '/flota/conductores', '/flota/sincronizaciones'])(
    '%s muestra las pestañas y la barra de sincronización',
    async (url) => {
      const wrapper = await mountAt(url)

      expect(wrapper.get('h1').text()).toBe('Flota')
      expect(wrapper.findAll('nav a').map((tab) => tab.text())).toEqual([
        'Vehículos',
        'Conductores',
        'Sincronizaciones',
      ])
      expect(wrapper.find('.sync-stub').exists()).toBe(true)
    },
  )

  it('marca la pestaña de la ruta actual', async () => {
    const wrapper = await mountAt('/flota/conductores')

    const active = wrapper.get('nav a.is-active')
    expect(active.text()).toBe('Conductores')
    expect(active.attributes('aria-current')).toBe('page')
  })
})
