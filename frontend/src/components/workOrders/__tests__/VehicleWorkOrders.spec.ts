import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { listWorkOrders } from '@/services/workOrders'
import VehicleWorkOrders from '../VehicleWorkOrders.vue'
import { paginated, workOrderSummary } from './fixtures'

vi.mock('@/services/workOrders', () => ({
  listWorkOrders: vi.fn(),
}))

const listWorkOrdersMock = vi.mocked(listWorkOrders)

// El folio enlaza al detalle de la orden.
const router = createRouter({
  history: createMemoryHistory(),
  routes: [{ path: '/ordenes/:id', name: 'work-order-detail', component: { render: () => null } }],
})

async function setup(vehicleId = 7) {
  const wrapper = mount(VehicleWorkOrders, { props: { vehicleId }, global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

describe('VehicleWorkOrders', () => {
  beforeEach(() => {
    listWorkOrdersMock.mockReset()
  })

  it('pide solo las órdenes del vehículo y las muestra', async () => {
    listWorkOrdersMock.mockResolvedValue(
      paginated([
        workOrderSummary(2, { status: 'in_progress', total: '24.99' }),
        workOrderSummary(1, { status: 'delivered', total: '150.00', mileage_in: 75_000 }),
      ]),
    )

    const wrapper = await setup(7)

    expect(listWorkOrdersMock).toHaveBeenCalledWith({ vehicleId: 7, page: 1 })
    const rows = wrapper.findAll('tbody tr').map((row) => row.findAll('td').map((cell) => cell.text()))
    expect(rows).toEqual([
      ['OT-000002', 'En proceso', '09/12/2026', '80,200 km', '$24.99'],
      ['OT-000001', 'Entregada', '09/12/2026', '75,000 km', '$150.00'],
    ])
    expect(wrapper.findAll('tbody a').map((link) => link.attributes('href'))).toEqual([
      '/ordenes/2',
      '/ordenes/1',
    ])
  })

  it('avisa cuando el vehículo no tiene órdenes', async () => {
    listWorkOrdersMock.mockResolvedValue(paginated([]))

    const wrapper = await setup()

    expect(wrapper.text()).toContain('Este vehículo aún no tiene órdenes de trabajo.')
    expect(wrapper.find('table').exists()).toBe(false)
  })

  it('pagina sin tocar la URL', async () => {
    listWorkOrdersMock.mockResolvedValue(
      paginated([workOrderSummary(1)], { last_page: 2, total: 16, to: 15 }),
    )
    const wrapper = await setup(7)

    await wrapper.get('button[aria-label="Página siguiente"]').trigger('click')
    await flushPromises()

    expect(listWorkOrdersMock).toHaveBeenLastCalledWith({ vehicleId: 7, page: 2 })
  })

  it('reload() vuelve a la primera página', async () => {
    listWorkOrdersMock.mockResolvedValue(
      paginated([workOrderSummary(1)], { last_page: 2, total: 16, to: 15 }),
    )
    const wrapper = await setup(7)
    await wrapper.get('button[aria-label="Página siguiente"]').trigger('click')
    await flushPromises()

    ;(wrapper.vm as unknown as { reload: () => void }).reload()
    await flushPromises()

    expect(listWorkOrdersMock).toHaveBeenLastCalledWith({ vehicleId: 7, page: 1 })
  })

  it('muestra el error y permite reintentar', async () => {
    listWorkOrdersMock
      .mockRejectedValueOnce(new Error('caída'))
      .mockResolvedValueOnce(paginated([workOrderSummary(1)]))

    const wrapper = await setup()
    expect(wrapper.text()).toContain('Ocurrió un error inesperado.')

    await wrapper.get('.app-alert button').trigger('click')
    await flushPromises()

    expect(wrapper.find('tbody tr').exists()).toBe(true)
  })

  it('al cambiar de vehículo vuelve a cargar desde la página 1', async () => {
    listWorkOrdersMock.mockResolvedValue(paginated([workOrderSummary(1)]))
    const wrapper = await setup(7)

    await wrapper.setProps({ vehicleId: 9 })
    await flushPromises()

    expect(listWorkOrdersMock).toHaveBeenLastCalledWith({ vehicleId: 9, page: 1 })
  })
})
