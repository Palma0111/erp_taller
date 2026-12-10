import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { paginated, workOrderSummary } from '@/components/workOrders/__tests__/fixtures'
import { ApiError } from '@/services/apiError'
import { listWorkOrders } from '@/services/workOrders'
import WorkOrdersView from '../WorkOrdersView.vue'

vi.mock('@/services/workOrders', () => ({
  listWorkOrders: vi.fn(),
}))

const listWorkOrdersMock = vi.mocked(listWorkOrders)

async function setup(url = '/ordenes') {
  const stub = { render: () => null }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/ordenes', name: 'work-orders', component: WorkOrdersView },
      { path: '/vehiculos/:id', name: 'vehicle-record', component: stub },
      { path: '/clientes/:id', name: 'client-detail', component: stub },
      { path: '/ordenes/:id', name: 'work-order-detail', component: stub },
    ],
  })
  await router.push(url)
  await router.isReady()

  const wrapper = mount(WorkOrdersView, { global: { plugins: [router] } })
  await flushPromises()
  return { router, wrapper }
}

describe('WorkOrdersView', () => {
  beforeEach(() => {
    listWorkOrdersMock.mockReset()
    listWorkOrdersMock.mockResolvedValue(paginated([workOrderSummary(1)]))
  })

  it('muestra folio, placa, cliente, estado, fecha local y total', async () => {
    listWorkOrdersMock.mockResolvedValue(
      paginated([
        workOrderSummary(123, {
          status: 'in_progress',
          total: '1234.50',
          // 03:00 UTC del 10 es el 9 en El Salvador (las pruebas corren en UTC-6).
          created_at: '2026-12-10T03:00:00+00:00',
        }),
      ]),
    )

    const { wrapper } = await setup()
    const [folioCell, ...cells] = wrapper.findAll('tbody td')

    // En móvil la placa va bajo el folio; desde 576 px, en su propia columna.
    expect(folioCell!.get('.text-data').text()).toBe('OT-000123')
    expect(folioCell!.get('.text-data').attributes('href')).toBe('/ordenes/123')
    expect(folioCell!.get('a.plate').text()).toBe('P123456')
    expect(cells.map((cell) => cell.text())).toEqual([
      'P123456',
      'Lucía Pereira',
      'En proceso',
      '09/12/2026',
      '$1,234.50',
    ])
    const plateLinks = wrapper.findAll('tbody a.plate').map((link) => link.attributes('href'))
    expect(plateLinks).toEqual(['/vehiculos/7', '/vehiculos/7'])
  })

  it('carga el estado y la página que vienen en la URL', async () => {
    const { wrapper } = await setup('/ordenes?estado=terminada&pagina=2')

    expect(listWorkOrdersMock).toHaveBeenLastCalledWith({ status: 'completed', page: 2 })
    expect((wrapper.get('#work-order-status-filter').element as HTMLSelectElement).value).toBe('terminada')
  })

  it('ignora un estado desconocido en la URL', async () => {
    const { wrapper } = await setup('/ordenes?estado=pausada')

    expect(listWorkOrdersMock).toHaveBeenLastCalledWith({ status: undefined, page: 1 })
    expect((wrapper.get('#work-order-status-filter').element as HTMLSelectElement).value).toBe('')
  })

  it('al cambiar el filtro lo pone en la URL y vuelve a la primera página', async () => {
    const { router, wrapper } = await setup('/ordenes?pagina=3')

    await wrapper.get('#work-order-status-filter').setValue('en_proceso')
    await flushPromises()

    expect(router.currentRoute.value.query).toEqual({ estado: 'en_proceso' })
    expect(listWorkOrdersMock).toHaveBeenLastCalledWith({ status: 'in_progress', page: 1 })
  })

  it('«Todos» quita el filtro de la URL', async () => {
    const { router, wrapper } = await setup('/ordenes?estado=cancelada')

    await wrapper.get('#work-order-status-filter').setValue('')
    await flushPromises()

    expect(router.currentRoute.value.query.estado).toBeUndefined()
    expect(listWorkOrdersMock).toHaveBeenLastCalledWith({ status: undefined, page: 1 })
  })

  it('distingue «sin órdenes en ese estado» de «sin órdenes»', async () => {
    listWorkOrdersMock.mockResolvedValue(paginated([]))

    const filtered = await setup('/ordenes?estado=entregada')
    expect(filtered.wrapper.text()).toContain('No hay órdenes en estado «Entregada».')

    const empty = await setup('/ordenes')
    expect(empty.wrapper.text()).toContain('Se abren desde el expediente del vehículo')
  })

  it('muestra el error y permite reintentar', async () => {
    listWorkOrdersMock.mockRejectedValueOnce(new ApiError(null, 'NETWORK_ERROR', 'No se pudo conectar.'))

    const { wrapper } = await setup()
    expect(wrapper.text()).toContain('No se pudo conectar.')

    await wrapper.get('.app-alert button').trigger('click')
    await flushPromises()

    expect(listWorkOrdersMock).toHaveBeenCalledTimes(2)
    expect(wrapper.find('tbody').exists()).toBe(true)
  })

  it('la paginación cambia la página en la URL', async () => {
    listWorkOrdersMock.mockResolvedValue(
      paginated([workOrderSummary(1)], { last_page: 2, total: 16, per_page: 15, to: 15 }),
    )
    const { router, wrapper } = await setup('/ordenes?estado=recibida')

    await wrapper.get('button[aria-label="Página siguiente"]').trigger('click')
    await flushPromises()

    expect(router.currentRoute.value.query).toEqual({ estado: 'recibida', pagina: '2' })
    expect(listWorkOrdersMock).toHaveBeenLastCalledWith({ status: 'received', page: 2 })
  })
})
