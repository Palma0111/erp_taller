import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { ApiError } from '@/services/apiError'
import { getDashboard } from '@/services/dashboard'
import type { Dashboard } from '@/types/dashboard'
import DashboardView from '../DashboardView.vue'

vi.mock('@/services/dashboard', () => ({
  getDashboard: vi.fn(),
}))

const getDashboardMock = vi.mocked(getDashboard)

function dashboard(overrides: Partial<Dashboard> = {}): Dashboard {
  return {
    work_orders: { received: 3, in_progress: 2, completed: 1, overdue: 0 },
    delivered_this_month: { month: '2026-12', count: 5, total: '1234.50' },
    low_stock_products: 0,
    timezone: 'America/El_Salvador',
    ...overrides,
  }
}

async function setup() {
  const stub = { render: () => null }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'dashboard', component: DashboardView },
      { path: '/ordenes', name: 'work-orders', component: stub },
      { path: '/inventario', name: 'products', component: stub },
    ],
  })
  await router.push('/')
  await router.isReady()

  const wrapper = mount(DashboardView, { global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

function card(wrapper: Awaited<ReturnType<typeof setup>>, id: string) {
  return wrapper.get(`[data-card="${id}"]`)
}

describe('DashboardView', () => {
  beforeEach(() => {
    getDashboardMock.mockReset()
  })

  it('muestra cada indicador con su número', async () => {
    getDashboardMock.mockResolvedValue(
      dashboard({
        work_orders: { received: 3, in_progress: 2, completed: 1, overdue: 4 },
        low_stock_products: 7,
      }),
    )
    const wrapper = await setup()

    expect(card(wrapper, 'received').get('.dashboard-value').text()).toBe('3')
    expect(card(wrapper, 'in-progress').get('.dashboard-value').text()).toBe('2')
    expect(card(wrapper, 'completed').get('.dashboard-value').text()).toBe('1')
    expect(card(wrapper, 'overdue').get('.dashboard-value').text()).toBe('4')
    expect(card(wrapper, 'low-stock').get('.dashboard-value').text()).toBe('7')
  })

  it('cada tarjeta lleva a su lista filtrada', async () => {
    getDashboardMock.mockResolvedValue(dashboard())
    const wrapper = await setup()

    expect(card(wrapper, 'received').attributes('href')).toBe('/ordenes?estado=recibida')
    expect(card(wrapper, 'in-progress').attributes('href')).toBe('/ordenes?estado=en_proceso')
    expect(card(wrapper, 'completed').attributes('href')).toBe('/ordenes?estado=terminada')
    expect(card(wrapper, 'overdue').attributes('href')).toBe('/ordenes?atrasadas=1')
    expect(card(wrapper, 'low-stock').attributes('href')).toBe('/inventario?bajo_minimo=1')
  })

  it('las entregadas del mes muestran el mes, la cantidad y el total, sin enlace', async () => {
    getDashboardMock.mockResolvedValue(dashboard())
    const wrapper = await setup()

    const delivered = card(wrapper, 'delivered')
    expect(delivered.element.tagName).not.toBe('A')
    expect(delivered.text()).toContain('Entregadas en diciembre de 2026')
    expect(delivered.get('.dashboard-value').text()).toBe('5')
    expect(delivered.text()).toContain('$1,234.50')
  })

  it('resalta las atrasadas y los repuestos bajo el mínimo solo cuando hay', async () => {
    getDashboardMock.mockResolvedValue(dashboard())
    const calm = await setup()

    expect(card(calm, 'overdue').classes()).not.toContain('is-alert')
    expect(card(calm, 'overdue').text()).toContain('Ninguna pasó su fecha prometida.')
    expect(card(calm, 'low-stock').classes()).not.toContain('is-alert')

    getDashboardMock.mockResolvedValue(
      dashboard({ work_orders: { received: 0, in_progress: 0, completed: 0, overdue: 1 }, low_stock_products: 2 }),
    )
    const busy = await setup()

    expect(card(busy, 'overdue').classes()).toContain('is-alert')
    expect(card(busy, 'overdue').text()).toContain('Pasaron su fecha prometida.')
    expect(card(busy, 'low-stock').classes()).toContain('is-alert')
    expect(card(busy, 'received').classes()).not.toContain('is-alert')
  })

  it('si falla, muestra el error y deja reintentar', async () => {
    getDashboardMock.mockRejectedValueOnce(new ApiError(500, 'SERVER_ERROR', 'Error del servidor.'))
    getDashboardMock.mockResolvedValueOnce(dashboard())
    const wrapper = await setup()

    expect(wrapper.text()).toContain('Error del servidor.')
    expect(wrapper.find('[data-card]').exists()).toBe(false)

    await wrapper.get('button').trigger('click')
    await flushPromises()

    expect(getDashboardMock).toHaveBeenCalledTimes(2)
    expect(card(wrapper, 'received').get('.dashboard-value').text()).toBe('3')
  })
})
