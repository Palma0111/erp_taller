import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { fleetVehicle, fuelDispatch } from '@/components/fuel/__tests__/fixtures'
import { page } from '@/components/inventory/__tests__/fixtures'
import { signInAs } from '@/composables/__tests__/session'
import { ApiError } from '@/services/apiError'
import { getFleetVehicle, listFuelDispatches, updateFleetVehicle } from '@/services/fuel'
import type { Role } from '@/types/auth'
import FleetVehicleDetailView from '../FleetVehicleDetailView.vue'

vi.mock('@/services/fuel', () => ({
  getFleetVehicle: vi.fn(),
  updateFleetVehicle: vi.fn(),
  listFuelDispatches: vi.fn(),
}))

const getMock = vi.mocked(getFleetVehicle)
const updateMock = vi.mocked(updateFleetVehicle)
const dispatchesMock = vi.mocked(listFuelDispatches)

// jsdom no implementa <dialog>.showModal().
const AppModalStub = defineComponent({
  props: { open: Boolean, title: String },
  setup(props, { slots }) {
    return () => (props.open ? h('div', { class: 'modal-stub' }, [slots.default?.(), slots.footer?.()]) : null)
  },
})

async function mountAs(role: Role = 'admin') {
  await signInAs(role)
  const stub = { render: () => null }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/combustible/flota', name: 'fuel-fleet', component: stub },
      { path: '/combustible/flota/:id', name: 'fuel-fleet-detail', component: stub },
      { path: '/vehiculos/:id', name: 'vehicle-record', component: stub },
    ],
  })
  await router.push('/combustible/flota/1')
  const wrapper = mount(FleetVehicleDetailView, {
    props: { id: 1 },
    global: { plugins: [router], stubs: { AppModal: AppModalStub } },
  })
  await flushPromises()
  return wrapper
}

function editButton(wrapper: Awaited<ReturnType<typeof mountAs>>) {
  return wrapper.findAll('button').find((button) => button.text() === 'Editar')
}

describe('FleetVehicleDetailView', () => {
  beforeEach(() => {
    getMock.mockReset()
    updateMock.mockReset()
    dispatchesMock.mockReset()
    getMock.mockResolvedValue(fleetVehicle(1, { workshop_vehicle: null }))
    dispatchesMock.mockResolvedValue(page([]))
  })

  it('muestra los datos del proveedor y la capacidad que se usa', async () => {
    const wrapper = await mountAs()

    expect(wrapper.get('h1').text()).toBe('C123456')
    expect(wrapper.text()).toContain('Isuzu NPR 2019')
    expect(wrapper.text()).toContain('FL-0001')
    expect(wrapper.text()).toContain('184,250 km')
    expect(wrapper.text()).toContain('Carlos Alberto Rivas')
    expect(wrapper.get('[data-testid="effective-capacity"]').text()).toBe('26.400 gal, del proveedor')
  })

  it('sin capacidad avisa que no se revisa si el despacho cabe', async () => {
    getMock.mockResolvedValue(
      fleetVehicle(1, { provider_tank_capacity: null, tank_capacity: null, tank_capacity_source: null, workshop_vehicle: null }),
    )

    const wrapper = await mountAs()

    expect(wrapper.get('[data-testid="effective-capacity"]').text()).toBe(
      'Ninguna: no se revisa si el despacho cabe en el tanque.',
    )
  })

  it('enlaza al expediente del taller si existe', async () => {
    getMock.mockResolvedValue(fleetVehicle(1, { workshop_vehicle: { id: 7, plate: 'C123456' } }))

    const wrapper = await mountAs()

    const link = wrapper.findAll('a').find((a) => a.text().includes('Ver el expediente'))!
    expect(link.attributes('href')).toBe('/vehiculos/7')
  })

  it('un vehículo inactivo explica por qué no recibe despachos', async () => {
    getMock.mockResolvedValue(fleetVehicle(1, { is_active: false, workshop_vehicle: null }))

    const wrapper = await mountAs()

    expect(wrapper.text()).toContain('Este vehículo está inactivo')
    expect(wrapper.text()).toContain('no recibe despachos')
  })

  it('muestra sus últimos despachos, con los anulados tachados', async () => {
    dispatchesMock.mockResolvedValue(page([fuelDispatch(2), fuelDispatch(1, { is_voided: true, km_per_gallon: null })]))

    const wrapper = await mountAs()

    expect(dispatchesMock).toHaveBeenCalledWith({ fleetVehicleId: 1, perPage: 5 })
    const rows = wrapper.findAll('tbody tr')
    expect(rows[0]!.text()).toContain('15.500')
    expect(rows[0]!.text()).toContain('184,500 km')
    expect(rows[0]!.text()).toContain('16.13')
    expect(rows[1]!.classes()).toContain('dispatch-voided')
    expect(rows[1]!.text()).toContain('Anulado')
  })

  it.each<[Role, boolean]>([
    ['admin', true],
    ['reception', false],
    ['mechanic', false],
    ['inventory_manager', false],
    ['fuel_dispatcher', false],
  ])('%s puede editar los datos del ERP: %s', async (role, visible) => {
    const wrapper = await mountAs(role)

    expect(editButton(wrapper) !== undefined).toBe(visible)
  })

  it('guarda los datos del ERP y muestra la respuesta', async () => {
    updateMock.mockResolvedValue(
      fleetVehicle(1, { local_tank_capacity: '30.000', expected_km_per_gallon: '28.50', workshop_vehicle: null }),
    )
    const wrapper = await mountAs()

    await editButton(wrapper)!.trigger('click')
    const inputs = wrapper.findAll('.modal-stub input')
    await inputs[0]!.setValue('30')
    await inputs[1]!.setValue('28.5')
    await wrapper.get('.modal-stub form').trigger('submit')
    await flushPromises()

    expect(updateMock).toHaveBeenCalledWith(1, { local_tank_capacity: '30', expected_km_per_gallon: '28.5' })
    expect(wrapper.find('.modal-stub').exists()).toBe(false)
    expect(wrapper.text()).toContain('28.5 km/gal')
    expect(wrapper.text()).toContain('30.000 gal')
  })

  it('muestra un vehículo inexistente sin botón de reintentar', async () => {
    getMock.mockRejectedValue(new ApiError(404, 'FLEET_VEHICLE_NOT_FOUND', 'Vehículo de la flota no encontrado.'))

    const wrapper = await mountAs()

    expect(wrapper.text()).toContain('Vehículo de la flota no encontrado.')
    expect(wrapper.findAll('button').some((button) => button.text() === 'Reintentar')).toBe(false)
  })
})
