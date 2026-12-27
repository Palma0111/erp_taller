import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { paginated, workOrder, workOrderSummary } from '@/components/workOrders/__tests__/fixtures'
import { useToast } from '@/composables/useToast'
import { ApiError } from '@/services/apiError'
import { getVehicle } from '@/services/vehicles'
import { createWorkOrder, listWorkOrders } from '@/services/workOrders'
import type { Vehicle } from '@/types/vehicle'
import VehicleRecordView from '../VehicleRecordView.vue'
import { signInAs } from '@/composables/__tests__/session'

vi.mock('@/services/vehicles', () => ({
  getVehicle: vi.fn(),
  updateVehicle: vi.fn(),
  deleteVehicle: vi.fn(),
}))

vi.mock('@/services/workOrders', () => ({
  listWorkOrders: vi.fn(),
  createWorkOrder: vi.fn(),
}))

const getVehicleMock = vi.mocked(getVehicle)
const listWorkOrdersMock = vi.mocked(listWorkOrders)
const createWorkOrderMock = vi.mocked(createWorkOrder)

// jsdom no implementa <dialog>.showModal(): el modal se reemplaza por uno
// que solo muestra su contenido y su pie mientras está abierto.
const AppModalStub = defineComponent({
  props: { open: Boolean, title: String },
  setup(props, { slots }) {
    return () =>
      props.open ? h('div', { class: 'modal-stub', 'data-title': props.title }, [slots.default?.(), slots.footer?.()]) : null
  },
})

function vehicle(mileage: number): Vehicle {
  return {
    id: 7,
    client_id: 3,
    plate: 'P123456',
    brand: 'Toyota',
    model: 'Corolla',
    color: 'Gris',
    year: 2018,
    mileage,
    vin: null,
    client: { id: 3, name: 'Lucía Pereira', phone: '+50370000000' },
    created_at: '2026-12-01T15:00:00+00:00',
    updated_at: '2026-12-01T15:00:00+00:00',
  }
}

async function setup() {
  const stub = { render: () => null }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/vehiculos/:id', name: 'vehicle-record', component: VehicleRecordView },
      { path: '/clientes', name: 'clients', component: stub },
      { path: '/clientes/:id', name: 'client-detail', component: stub },
      { path: '/ordenes/:id', name: 'work-order-detail', component: stub },
    ],
  })
  await router.push('/vehiculos/7')
  await router.isReady()

  const wrapper = mount(VehicleRecordView, {
    props: { id: 7 },
    global: { plugins: [router], stubs: { AppModal: AppModalStub, ConfirmDialog: true } },
  })
  await flushPromises()
  return wrapper
}

async function openAndSubmit(wrapper: Awaited<ReturnType<typeof setup>>) {
  const newOrder = wrapper.findAll('button').find((button) => button.text() === 'Nueva orden')!
  await newOrder.trigger('click')

  const modal = wrapper.get('[data-title="Nueva orden de trabajo"]')
  await modal.get('input[inputmode="numeric"]').setValue('80350')
  await modal.get('textarea').setValue('Ruido al frenar.')
  await modal.get('form').trigger('submit')
  await flushPromises()
}

// Las acciones solo se muestran con sesión y permiso: se entra como administrador.
beforeEach(() => signInAs('admin'))

describe('VehicleRecordView: nueva orden', () => {
  beforeEach(() => {
    getVehicleMock.mockReset()
    listWorkOrdersMock.mockReset()
    createWorkOrderMock.mockReset()
    getVehicleMock.mockResolvedValue(vehicle(80_000))
    listWorkOrdersMock.mockResolvedValue(paginated([]))
  })

  it('muestra el historial real del vehículo', async () => {
    listWorkOrdersMock.mockResolvedValue(paginated([workOrderSummary(5)]))

    const wrapper = await setup()

    expect(listWorkOrdersMock).toHaveBeenCalledWith({ vehicleId: 7, page: 1 })
    expect(wrapper.text()).toContain('OT-000005')
  })

  it('abre la orden, avisa con su folio y recarga el historial y el vehículo', async () => {
    createWorkOrderMock.mockResolvedValue(workOrder(123))
    getVehicleMock.mockResolvedValueOnce(vehicle(80_000)).mockResolvedValueOnce(vehicle(80_350))
    const wrapper = await setup()
    listWorkOrdersMock.mockClear()

    await openAndSubmit(wrapper)

    expect(createWorkOrderMock).toHaveBeenCalledWith({
      vehicle_id: 7,
      mileage_in: 80_350,
      reported_issue: 'Ruido al frenar.',
      promised_at: null,
    })
    expect(wrapper.find('[data-title="Nueva orden de trabajo"]').exists()).toBe(false)
    expect(useToast().toasts.value.map((toast) => toast.message)).toContain('Orden OT-000123 abierta.')
    expect(listWorkOrdersMock).toHaveBeenCalledWith({ vehicleId: 7, page: 1 })
    expect(getVehicleMock).toHaveBeenCalledTimes(2)
    expect(wrapper.text()).toContain('80,350 km')
  })

  it('si el vehículo ya tiene una orden abierta, lo explica dentro del modal', async () => {
    const message = 'El vehículo ya tiene una orden abierta: OT-000012. Termínala o cancélala antes de abrir otra.'
    createWorkOrderMock.mockRejectedValue(new ApiError(409, 'VEHICLE_HAS_OPEN_WORK_ORDER', message))
    const wrapper = await setup()

    await openAndSubmit(wrapper)

    const modal = wrapper.get('[data-title="Nueva orden de trabajo"]')
    expect(modal.get('[role="alert"]').text()).toBe(message)
    expect(getVehicleMock).toHaveBeenCalledTimes(1)
  })
})
