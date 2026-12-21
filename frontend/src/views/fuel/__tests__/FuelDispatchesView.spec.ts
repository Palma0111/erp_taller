import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { fleetVehicle, fuelDispatch, fuelTank } from '@/components/fuel/__tests__/fixtures'
import { page } from '@/components/inventory/__tests__/fixtures'
import { signInAs } from '@/composables/__tests__/session'
import { ApiError } from '@/services/apiError'
import {
  getFuelDispatch,
  listDrivers,
  listFleetVehicles,
  listFuelDispatches,
  listFuelTanks,
  voidFuelDispatch,
} from '@/services/fuel'
import type { Role } from '@/types/auth'
import FuelDispatchDetailView from '../FuelDispatchDetailView.vue'
import FuelDispatchesView from '../FuelDispatchesView.vue'

vi.mock('@/services/fuel', () => ({
  listFuelDispatches: vi.fn(),
  listFuelTanks: vi.fn(),
  listFleetVehicles: vi.fn(),
  listDrivers: vi.fn(),
  getFuelDispatch: vi.fn(),
  voidFuelDispatch: vi.fn(),
}))

const listMock = vi.mocked(listFuelDispatches)
const getMock = vi.mocked(getFuelDispatch)
const voidMock = vi.mocked(voidFuelDispatch)

const NO_FILTERS = {
  page: 1,
  from: null,
  to: null,
  fleetVehicleId: null,
  driverId: null,
  tankId: null,
  voided: null,
  unusualReadings: false,
}

// jsdom no implementa <dialog>.showModal().
const AppModalStub = defineComponent({
  props: { open: Boolean, title: String },
  setup(props, { slots }) {
    return () => (props.open ? h('div', { class: 'modal-stub' }, [slots.default?.(), slots.footer?.()]) : null)
  },
})

async function testRouter(url: string) {
  const stub = { render: () => null }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/combustible/despachos', name: 'fuel-dispatches', component: stub },
      { path: '/combustible/despachos/:id', name: 'fuel-dispatch-detail', component: stub },
      { path: '/flota/:id', name: 'fleet-vehicle-detail', component: stub },
      { path: '/combustible/tanques/:id', name: 'fuel-tank-detail', component: stub },
    ],
  })
  await router.push(url)
  return router
}

beforeEach(() => {
  vi.resetAllMocks()
  listMock.mockResolvedValue(page([]))
  vi.mocked(listFuelTanks).mockResolvedValue(page([fuelTank(4, { name: 'Tanque viejo', is_active: false })]))
  vi.mocked(listFleetVehicles).mockResolvedValue(page([]))
  vi.mocked(listDrivers).mockResolvedValue(page([]))
})

describe('FuelDispatchesView', () => {
  async function setup(query = '') {
    const router = await testRouter(`/combustible/despachos${query}`)
    const wrapper = mount(FuelDispatchesView, { global: { plugins: [router] } })
    await flushPromises()
    return { router, wrapper }
  }

  it('lista los despachos con 3 y 4 decimales, y marca los anulados', async () => {
    listMock.mockResolvedValue(page([fuelDispatch(2), fuelDispatch(1, { is_voided: true, km_per_gallon: null })]))

    const rows = (await setup()).wrapper.findAll('tbody tr')

    expect(rows[0]!.get('a').attributes('href')).toBe('/combustible/despachos/2')
    for (const text of ['C123456', 'Carlos Alberto Rivas', 'Tanque diésel', '15.500', '$58.9000', '16.13']) {
      expect(rows[0]!.text()).toContain(text)
    }
    expect(rows[0]!.text()).not.toContain('Anulado')
    expect(rows[1]!.classes()).toContain('dispatch-voided')
    expect(rows[1]!.text()).toContain('Anulado')
  })

  it('lee todos los filtros de la URL y muestra los nombres de lo filtrado', async () => {
    listMock.mockResolvedValue(page([fuelDispatch(2)]))

    const { wrapper } = await setup(
      '?desde=2026-12-01&hasta=2026-12-15&vehiculo=1&conductor=8&tanque=4&anulados=0&pagina=2',
    )

    expect(listMock).toHaveBeenCalledExactlyOnceWith({
      page: 2,
      from: '2026-12-01',
      to: '2026-12-15',
      fleetVehicleId: 1,
      driverId: 8,
      tankId: 4,
      voided: false,
      unusualReadings: false,
    })
    expect(wrapper.get<HTMLInputElement>('#dispatch-vehicle').element.value).toBe('C123456')
    expect(wrapper.get<HTMLInputElement>('#dispatch-driver').element.value).toBe('Conductor n.º 8')
    expect(wrapper.get<HTMLSelectElement>('#dispatch-tank').element.value).toBe('4')
  })

  it('filtra los que tienen lecturas para revisar y dice por qué', async () => {
    listMock.mockResolvedValue(page([fuelDispatch(1, { reading_issues: ['meter_mismatch'] }), fuelDispatch(2)]))
    const { router, wrapper } = await setup('?revisar=1')

    expect(listMock).toHaveBeenCalledWith({ ...NO_FILTERS, unusualReadings: true })
    expect(wrapper.get<HTMLSelectElement>('#dispatch-readings').element.value).toBe('1')
    const issues = wrapper.findAll('[data-testid="reading-issues"]')
    expect(issues).toHaveLength(1)
    expect(issues[0]!.text()).toBe('Revisar: El medidor no da los galones')

    await wrapper.get('#dispatch-readings').setValue('')
    await flushPromises()
    expect(router.currentRoute.value.query).toEqual({})
  })

  it('ignora filtros que no son válidos', async () => {
    await setup('?desde=ayer&vehiculo=abc&anulados=x&pagina=-1')

    expect(listMock).toHaveBeenCalledWith(NO_FILTERS)
  })

  it('cambiar un filtro lo guarda en la URL y vuelve a la primera página', async () => {
    const { router, wrapper } = await setup('?pagina=3')

    await wrapper.get('#dispatch-from').setValue('2026-12-10')
    await wrapper.get('#dispatch-from').trigger('change')
    await flushPromises()
    await wrapper.get('#dispatch-voided').setValue('1')
    await flushPromises()

    expect(router.currentRoute.value.query).toEqual({ desde: '2026-12-10', anulados: '1' })
    expect(listMock).toHaveBeenLastCalledWith({ ...NO_FILTERS, from: '2026-12-10', voided: true })
    expect(wrapper.text()).toContain('Ningún despacho coincide con los filtros.')
  })

  it.each([
    ['?anulados=0', 'Ningún despacho coincide con los filtros.'],
    ['?revisar=1', 'Ningún despacho coincide con los filtros.'],
    ['', 'Todavía no hay despachos.'],
  ])('sin despachos, con "%s" dice: %s', async (query, message) => {
    const { wrapper } = await setup(query)

    expect(wrapper.text()).toContain(message)
  })

  it('filtra por un vehículo buscado, también inactivo, y borrarlo quita el filtro', async () => {
    vi.mocked(listFleetVehicles).mockResolvedValue(page([fleetVehicle(6, { plate: 'P999001', is_active: false })]))
    const { router, wrapper } = await setup()
    const input = wrapper.get<HTMLInputElement>('#dispatch-vehicle')

    await input.setValue('p999')
    await input.trigger('blur')
    await flushPromises()
    expect(listFleetVehicles).toHaveBeenCalledWith({ search: 'p999', includeInactive: true })
    expect(router.currentRoute.value.query).toEqual({ vehiculo: '6' })
    expect(input.element.value).toBe('P999001')

    await input.setValue('')
    await flushPromises()
    expect(router.currentRoute.value.query).toEqual({})
  })

  it('explica un rango de fechas al revés', async () => {
    const message = 'La fecha hasta no puede ser anterior a la fecha desde.'
    listMock.mockRejectedValue(
      new ApiError(422, 'VALIDATION_ERROR', 'Los datos enviados no son válidos.', [{ field: 'to', message }]),
    )

    expect((await setup('?desde=2026-12-10&hasta=2026-12-01')).wrapper.text()).toContain(message)
  })
})

describe('FuelDispatchDetailView', () => {
  async function setup(role: Role = 'admin') {
    await signInAs(role)
    const router = await testRouter('/combustible/despachos/1')
    const wrapper = mount(FuelDispatchDetailView, {
      props: { id: 1 },
      global: { plugins: [router], stubs: { AppModal: AppModalStub } },
    })
    await flushPromises()
    return wrapper
  }

  const voidButton = (wrapper: Awaited<ReturnType<typeof setup>>) =>
    wrapper.findAll('button').find((button) => button.text() === 'Anular despacho')

  beforeEach(() => getMock.mockResolvedValue(fuelDispatch(1)))

  it('muestra los datos del despacho', async () => {
    const wrapper = await setup()

    expect(wrapper.get('[data-testid="total"]').text()).toBe('$58.9000')
    for (const text of ['15.500', '184,500 km', '250 km', '16.13 km/gal', 'Ana Gómez']) {
      expect(wrapper.text()).toContain(text)
    }
  })

  it.each<[Role, boolean]>([
    ['admin', true],
    ['reception', false],
    ['mechanic', false],
    ['inventory_manager', false],
    ['fuel_dispatcher', false],
  ])('%s puede anular: %s', async (role, visible) => {
    expect(voidButton(await setup(role)) !== undefined).toBe(visible)
  })

  it('un despacho de otro día no se puede anular', async () => {
    getMock.mockResolvedValue(fuelDispatch(1, { voidable: false }))

    expect(voidButton(await setup())).toBeUndefined()
  })

  it('anula con un motivo y muestra quién lo anuló', async () => {
    voidMock.mockResolvedValue(
      fuelDispatch(1, {
        is_voided: true,
        voidable: false,
        voided_at: '2026-12-15T17:00:00+00:00',
        voided_by: { id: 1, name: 'Ana Gómez' },
        void_reason: 'Galones mal digitados',
      }),
    )
    const wrapper = await setup()

    await voidButton(wrapper)!.trigger('click')
    expect(voidMock).not.toHaveBeenCalled()
    await wrapper.get('.modal-stub input').setValue(' Galones mal digitados ')
    await wrapper.get('.modal-stub form').trigger('submit')
    await flushPromises()

    expect(voidMock).toHaveBeenCalledWith(1, 'Galones mal digitados')
    expect(wrapper.find('.modal-stub').exists()).toBe(false)
    expect(wrapper.text()).toContain('Motivo: Galones mal digitados')
    expect(voidButton(wrapper)).toBeUndefined()
  })

  it.each([
    [
      new ApiError(422, 'VALIDATION_ERROR', 'Datos no válidos.', [
        { field: 'reason', message: 'El campo motivo es obligatorio.' },
      ]),
      'El campo motivo es obligatorio.',
    ],
    [
      new ApiError(422, 'TANK_OVER_CAPACITY', 'Los galones ya no caben.', [
        { field: 'dispatch', message: 'Los galones ya no caben.' },
      ]),
      'Los galones ya no caben.',
    ],
  ])('si no se puede anular, la ventana sigue abierta con el motivo (%#)', async (error, message) => {
    voidMock.mockRejectedValue(error)
    const wrapper = await setup()

    await voidButton(wrapper)!.trigger('click')
    await wrapper.get('.modal-stub form').trigger('submit')
    await flushPromises()

    expect(wrapper.get('.modal-stub').text()).toContain(message)
  })
})
