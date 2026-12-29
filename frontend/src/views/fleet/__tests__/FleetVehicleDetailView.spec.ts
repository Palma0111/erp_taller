import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { fleetVehicle, fuelDispatch } from '@/components/fuel/__tests__/fixtures'
import { page } from '@/components/inventory/__tests__/fixtures'
import { workOrder, workOrderSummary } from '@/components/workOrders/__tests__/fixtures'
import { signInAs } from '@/composables/__tests__/session'
import { ApiError } from '@/services/apiError'
import { getFleetVehicle, listFuelDispatches, updateFleetVehicle } from '@/services/fuel'
import { createWorkOrder, getFleetVehicleWorkshop, listWorkOrders } from '@/services/workOrders'
import type { Role } from '@/types/auth'
import type { FleetVehicleWorkshop } from '@/types/workOrder'
import FleetVehicleDetailView from '../FleetVehicleDetailView.vue'

vi.mock('@/services/fuel', () => ({
  getFleetVehicle: vi.fn(),
  updateFleetVehicle: vi.fn(),
  listFuelDispatches: vi.fn(),
}))
vi.mock('@/services/workOrders', () => ({
  getFleetVehicleWorkshop: vi.fn(),
  listWorkOrders: vi.fn(),
  createWorkOrder: vi.fn(),
}))

const getMock = vi.mocked(getFleetVehicle)
const updateMock = vi.mocked(updateFleetVehicle)
const dispatchesMock = vi.mocked(listFuelDispatches)
const workshopMock = vi.mocked(getFleetVehicleWorkshop)
const ordersMock = vi.mocked(listWorkOrders)
const createOrderMock = vi.mocked(createWorkOrder)

function workshop(overrides: Partial<FleetVehicleWorkshop> = {}): FleetVehicleWorkshop {
  return { is_active: true, last_mileage: 184_250, open_work_order: null, ...overrides }
}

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
      { path: '/flota', name: 'fleet', component: stub },
      { path: '/flota/:id', name: 'fleet-vehicle-detail', component: stub },
      { path: '/ordenes/:id', name: 'work-order-detail', component: stub },
    ],
  })
  await router.push('/flota/1')
  const wrapper = mount(FleetVehicleDetailView, {
    props: { id: 1 },
    global: { plugins: [router], stubs: { AppModal: AppModalStub } },
  })
  await flushPromises()
  return wrapper
}

type Wrapper = Awaited<ReturnType<typeof mountAs>>

function editButton(wrapper: Wrapper) {
  return wrapper.findAll('button').find((button) => button.text() === 'Editar')
}

function openOrderButton(wrapper: Wrapper) {
  return wrapper.findAll('button').find((button) => button.text() === 'Abrir orden')
}

describe('FleetVehicleDetailView', () => {
  beforeEach(() => {
    getMock.mockReset()
    updateMock.mockReset()
    dispatchesMock.mockReset()
    workshopMock.mockReset()
    ordersMock.mockReset()
    createOrderMock.mockReset()
    getMock.mockResolvedValue(fleetVehicle(1))
    dispatchesMock.mockResolvedValue(page([]))
    workshopMock.mockResolvedValue(workshop())
    ordersMock.mockResolvedValue(page([]))
  })

  it('muestra los datos del proveedor y la capacidad que se usa', async () => {
    const wrapper = await mountAs()

    expect(wrapper.get('h1').text()).toBe('C123456')
    expect(wrapper.text()).toContain('Isuzu NPR 2019')
    expect(wrapper.text()).toContain('FL-0001')
    expect(wrapper.text()).toContain('184,250 km')
    expect(wrapper.text()).toContain('Conductor actual')
    expect(wrapper.text()).toContain('Carlos Alberto Rivas')
    expect(wrapper.get('[data-testid="effective-capacity"]').text()).toBe('26.400 gal, del proveedor')
  })

  it('sin capacidad avisa que no se revisa si el despacho cabe', async () => {
    getMock.mockResolvedValue(
      fleetVehicle(1, { provider_tank_capacity: null, tank_capacity: null, tank_capacity_source: null }),
    )

    const wrapper = await mountAs()

    expect(wrapper.get('[data-testid="effective-capacity"]').text()).toBe(
      'Ninguna: no se revisa si el despacho cabe en el tanque.',
    )
  })

  it('un vehículo inactivo explica por qué no recibe despachos ni órdenes', async () => {
    getMock.mockResolvedValue(fleetVehicle(1, { is_active: false }))
    workshopMock.mockResolvedValue(workshop({ is_active: false }))

    const wrapper = await mountAs()

    expect(wrapper.text()).toContain('Este vehículo está inactivo')
    expect(wrapper.text()).toContain('no recibe despachos ni se le abren órdenes')
    expect(openOrderButton(wrapper)).toBeUndefined()
  })

  // --- Taller ------------------------------------------------------------

  it.each<[Role, boolean]>([
    ['admin', true],
    ['reception', true],
    ['mechanic', false],
    ['inventory_manager', false],
    ['fuel_dispatcher', false],
  ])('%s puede abrirle una orden: %s', async (role, visible) => {
    const wrapper = await mountAs(role)

    expect(openOrderButton(wrapper) !== undefined).toBe(visible)
  })

  it('con una orden abierta enlaza a ella en lugar de ofrecer abrir otra', async () => {
    workshopMock.mockResolvedValue(
      workshop({ open_work_order: { id: 12, folio: 'OT-000012', status: 'in_progress' } }),
    )

    const wrapper = await mountAs('reception')

    expect(openOrderButton(wrapper)).toBeUndefined()
    const link = wrapper.get('[data-testid="open-work-order"]')
    expect(link.text()).toContain('OT-000012')
    expect(link.attributes('href')).toBe('/ordenes/12')
  })

  it('abre una orden desde el último kilometraje conocido y recarga el historial', async () => {
    createOrderMock.mockResolvedValue(workOrder(13))
    const wrapper = await mountAs('reception')
    ordersMock.mockClear()
    workshopMock.mockResolvedValue(workshop({ open_work_order: { id: 13, folio: 'OT-000013', status: 'received' } }))

    await openOrderButton(wrapper)!.trigger('click')
    const mileage = wrapper.get<HTMLInputElement>('.modal-stub input[inputmode="numeric"]')
    expect(mileage.element.value).toBe('184,250')
    expect(wrapper.get('.modal-stub').text()).toContain('Último registrado: 184,250 km')
    await wrapper.get('.modal-stub textarea').setValue('Revisión de frenos.')
    await wrapper.get('.modal-stub form').trigger('submit')
    await flushPromises()

    expect(createOrderMock).toHaveBeenCalledWith({
      fleet_vehicle_id: 1,
      mileage_in: 184_250,
      reported_issue: 'Revisión de frenos.',
      promised_at: null,
    })
    expect(wrapper.find('.modal-stub').exists()).toBe(false)
    expect(ordersMock).toHaveBeenCalledWith({ vehicleId: 1, page: 1 })
    expect(wrapper.get('[data-testid="open-work-order"]').text()).toContain('OT-000013')
  })

  it('muestra el historial de órdenes con su conductor de ese día', async () => {
    ordersMock.mockResolvedValue(page([workOrderSummary(5, { status: 'delivered', status_label: 'Entregada' })]))

    const wrapper = await mountAs('mechanic')

    expect(ordersMock).toHaveBeenCalledWith({ vehicleId: 1, page: 1 })
    expect(wrapper.text()).toContain('Historial de órdenes de trabajo')
    expect(wrapper.text()).toContain('OT-000005')
  })

  it('el mecánico no ve los datos ni los despachos de combustible', async () => {
    const wrapper = await mountAs('mechanic')

    expect(wrapper.text()).not.toContain('Datos del ERP')
    expect(dispatchesMock).not.toHaveBeenCalled()
  })

  it('quien no ve órdenes no pregunta por el taller', async () => {
    const wrapper = await mountAs('fuel_dispatcher')

    expect(workshopMock).not.toHaveBeenCalled()
    expect(ordersMock).not.toHaveBeenCalled()
    expect(wrapper.text()).not.toContain('Historial de órdenes')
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
      fleetVehicle(1, { local_tank_capacity: '30.000', expected_km_per_gallon: '28.50' }),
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
