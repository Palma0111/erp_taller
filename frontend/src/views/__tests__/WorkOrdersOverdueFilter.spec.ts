import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { paginated, workOrderSummary } from '@/components/workOrders/__tests__/fixtures'
import { listWorkOrders } from '@/services/workOrders'
import WorkOrdersView from '../WorkOrdersView.vue'

vi.mock('@/services/workOrders', () => ({
  listWorkOrders: vi.fn(),
}))

const listWorkOrdersMock = vi.mocked(listWorkOrders)

// El filtro «Solo atrasadas»: la tarjeta del Panel lleva aquí con ?atrasadas=1.
async function setup(url: string) {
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

describe('WorkOrdersView · filtro de atrasadas', () => {
  beforeEach(() => {
    listWorkOrdersMock.mockReset()
    listWorkOrdersMock.mockResolvedValue(paginated([workOrderSummary(1)]))
  })

  it('lee ?atrasadas=1 de la URL y pide solo las atrasadas', async () => {
    const { wrapper } = await setup('/ordenes?atrasadas=1&estado=terminada')

    expect(listWorkOrdersMock).toHaveBeenLastCalledWith({ status: 'completed', page: 1, overdue: true })
    expect((wrapper.get('#filter-overdue').element as HTMLInputElement).checked).toBe(true)
  })

  it('marcarlo lo guarda en la URL y vuelve a la primera página', async () => {
    const { router, wrapper } = await setup('/ordenes?pagina=3')

    await wrapper.get('#filter-overdue').setValue(true)
    await flushPromises()

    expect(router.currentRoute.value.query).toEqual({ atrasadas: '1' })
    expect(listWorkOrdersMock).toHaveBeenLastCalledWith({ status: undefined, page: 1, overdue: true })
  })

  it('desmarcarlo quita el filtro', async () => {
    const { router, wrapper } = await setup('/ordenes?atrasadas=1')

    await wrapper.get('#filter-overdue').setValue(false)
    await flushPromises()

    expect(router.currentRoute.value.query).toEqual({})
    expect(listWorkOrdersMock).toHaveBeenLastCalledWith({ status: undefined, page: 1 })
  })

  it('sin órdenes atrasadas lo dice, y explica cuándo se atrasa una', async () => {
    listWorkOrdersMock.mockResolvedValue(paginated([]))
    const { wrapper } = await setup('/ordenes?atrasadas=1')

    expect(wrapper.text()).toContain('No hay órdenes atrasadas.')
    expect(wrapper.text()).toContain('pasa su fecha prometida sin entregarse')
  })

  it('con estado, el mensaje lo nombra', async () => {
    listWorkOrdersMock.mockResolvedValue(paginated([]))
    const { wrapper } = await setup('/ordenes?atrasadas=1&estado=recibida')

    expect(wrapper.text()).toContain('No hay órdenes atrasadas en estado «Recibida».')
  })
})
