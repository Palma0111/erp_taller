import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { fleetVehicle } from '@/components/fuel/__tests__/fixtures'
import { page } from '@/components/inventory/__tests__/fixtures'
import { listFleetVehicles } from '@/services/fuel'
import PlateSearch from '../PlateSearch.vue'

vi.mock('@/services/fuel', () => ({ listFleetVehicles: vi.fn() }))

const listMock = vi.mocked(listFleetVehicles)

async function setup() {
  const stub = { render: () => null }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'dashboard', component: stub },
      { path: '/flota/:id', name: 'fleet-vehicle-detail', component: stub },
    ],
  })
  await router.push('/')
  const wrapper = mount(PlateSearch, { global: { plugins: [router] } })
  const input = wrapper.get<HTMLInputElement>('#plate-search-input')
  async function type(text: string) {
    await input.setValue(text)
    vi.advanceTimersByTime(300)
    await flushPromises()
  }
  return { router, wrapper, input, type }
}

describe('PlateSearch', () => {
  beforeEach(() => {
    vi.useFakeTimers()
    listMock.mockReset()
  })
  afterEach(() => vi.useRealTimers())

  it('sugiere mientras se escribe, con el conductor activo', async () => {
    const driver = fleetVehicle(1).driver!
    listMock.mockResolvedValue(
      page([
        fleetVehicle(1),
        fleetVehicle(2, { plate: 'P999001', is_active: false, driver: { ...driver, name: 'Óscar Pineda', is_active: false } }),
      ]),
    )
    const { wrapper, type } = await setup()
    await type('carlos')

    expect(listMock).toHaveBeenCalledWith({ search: 'carlos', includeInactive: true })
    const options = wrapper.findAll('[role="option"]')
    expect(options[0]!.text()).toContain('C123456')
    expect(options[0]!.text()).toContain('Carlos Alberto Rivas')
    expect(options[1]!.text()).toContain('Inactivo')
    expect(options[1]!.text()).not.toContain('Óscar Pineda')
  })

  it.each(['clic', 'Enter'])('elegir con %s abre la ficha y vacía el campo', async (how) => {
    listMock.mockResolvedValue(page([fleetVehicle(7)]))
    const { router, wrapper, input, type } = await setup()
    await type('c123')

    if (how === 'clic') await wrapper.get('[role="option"]').trigger('click')
    else await input.trigger('keydown', { key: 'Enter' })
    await flushPromises()

    expect(router.currentRoute.value.path).toBe('/flota/7')
    expect(input.element.value).toBe('')
  })

  it('salir del campo no abre la ficha, aunque haya un solo resultado', async () => {
    listMock.mockResolvedValue(page([fleetVehicle(7)]))
    const { router, input, type } = await setup()
    await type('c123')

    await input.trigger('blur')
    await flushPromises()

    expect(router.currentRoute.value.path).toBe('/')
    expect(input.element.value).toBe('c123')
    expect(input.attributes('aria-expanded')).toBe('false')
  })

  it('sin coincidencias lo dice', async () => {
    listMock.mockResolvedValue(page([]))
    const { wrapper, type } = await setup()
    await type('zzz')

    expect(wrapper.text()).toContain('Sin resultados.')
  })
})
