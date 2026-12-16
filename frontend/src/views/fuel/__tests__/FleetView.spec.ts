import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { FLEET_SYNC_VERSION } from '@/components/fuel/fleetSync'
import { driver, fleetVehicle } from '@/components/fuel/__tests__/fixtures'
import { page } from '@/components/inventory/__tests__/fixtures'
import { signInAs } from '@/composables/__tests__/session'
import { listFleetVehicles } from '@/services/fuel'
import FleetView from '../FleetView.vue'

vi.mock('@/services/fuel', () => ({ listFleetVehicles: vi.fn() }))

const listMock = vi.mocked(listFleetVehicles)

async function setup(url = '/combustible/flota') {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/combustible/flota', name: 'fuel-fleet', component: FleetView },
      { path: '/combustible/flota/:id', name: 'fuel-fleet-detail', component: { render: () => null } },
    ],
  })
  await router.push(url)
  await router.isReady()
  const syncVersion = ref(0)
  const wrapper = mount(FleetView, { global: { plugins: [router], provide: { [FLEET_SYNC_VERSION]: syncVersion } } })
  await flushPromises()
  return { router, wrapper, syncVersion }
}

beforeEach(() => signInAs('fuel_dispatcher'))

describe('FleetView', () => {
  beforeEach(() => {
    listMock.mockReset()
    listMock.mockResolvedValue(page([]))
  })

  afterEach(() => vi.useRealTimers())

  it('lista placa, vehículo, combustible, conductor y tanque', async () => {
    const inactiveDriver = { ...driver(10), external_id: 'CD-0010', name: 'Óscar Pineda', is_active: false }
    listMock.mockResolvedValue(
      page([
        fleetVehicle(1),
        fleetVehicle(2, {
          plate: 'P999001',
          is_active: false,
          driver: { id: 10, external_id: inactiveDriver.external_id, name: inactiveDriver.name, is_active: false },
          tank_capacity: null,
        }),
      ]),
    )

    const { wrapper } = await setup()
    const rows = wrapper.findAll('tbody tr')

    expect(rows[0]!.text()).toContain('C123456')
    expect(rows[0]!.text()).toContain('Isuzu NPR 2019')
    expect(rows[0]!.text()).toContain('Diésel')
    expect(rows[0]!.text()).toContain('Carlos Alberto Rivas')
    expect(rows[0]!.text()).toContain('26.400 gal')
    expect(rows[0]!.get('a').attributes('href')).toBe('/combustible/flota/1')
    expect(rows[1]!.classes()).toContain('fleet-inactive')
    expect(rows[1]!.findAll('.fleet-badge')).toHaveLength(2)
    expect(rows[1]!.text()).toContain('—')
  })

  it('lee página, búsqueda y filtros de la URL', async () => {
    await setup('/combustible/flota?buscar=p512&combustible=regular&inactivos=1&pagina=2')

    expect(listMock).toHaveBeenCalledWith({ page: 2, search: 'p512', fuelType: 'regular', includeInactive: true })
  })

  it('un combustible desconocido en la URL se ignora', async () => {
    await setup('/combustible/flota?combustible=glp')

    expect(listMock).toHaveBeenCalledWith({ page: 1, search: '', fuelType: null, includeInactive: false })
  })

  it('un filtro va a la URL y vuelve a la primera página', async () => {
    const { router, wrapper } = await setup('/combustible/flota?pagina=3')

    await wrapper.get('#fleet-fuel-filter').setValue('special')
    await flushPromises()
    expect(router.currentRoute.value.query).toEqual({ combustible: 'special' })

    await wrapper.get('#fleet-filter-inactive').setValue(true)
    await flushPromises()
    expect(router.currentRoute.value.query).toEqual({ combustible: 'special', inactivos: '1' })
  })

  it('busca cuando se deja de escribir', async () => {
    vi.useFakeTimers()
    const { router, wrapper } = await setup()

    await wrapper.get('#fleet-search-input').setValue('c 204')
    vi.advanceTimersByTime(300)
    await flushPromises()

    expect(router.currentRoute.value.query).toEqual({ buscar: 'c 204' })
  })

  it('explica por qué un vehículo inactivo no recibe despachos', async () => {
    listMock.mockResolvedValue(page([fleetVehicle(1, { is_active: false })]))

    const { wrapper } = await setup('/combustible/flota?inactivos=1')

    expect(wrapper.text()).toContain('no reciben despachos')
  })

  it('distingue una flota vacía de una búsqueda sin resultados', async () => {
    const empty = await setup()
    expect(empty.wrapper.text()).toContain('Aún no hay vehículos activos en la flota.')

    const filtered = await setup('/combustible/flota?buscar=zzz')
    expect(filtered.wrapper.text()).toContain('Ningún vehículo coincide con la búsqueda o los filtros.')
  })

  it('se recarga después de sincronizar', async () => {
    const { syncVersion } = await setup()
    expect(listMock).toHaveBeenCalledTimes(1)

    syncVersion.value++
    await flushPromises()

    expect(listMock).toHaveBeenCalledTimes(2)
  })
})
