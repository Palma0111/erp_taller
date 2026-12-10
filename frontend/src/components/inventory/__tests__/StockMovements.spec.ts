import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { listStockMovements } from '@/services/products'
import StockMovements from '../StockMovements.vue'
import { movement, page } from './fixtures'

vi.mock('@/services/products', () => ({
  listStockMovements: vi.fn(),
}))

const listMock = vi.mocked(listStockMovements)

async function setup(productId = 3) {
  const stub = { render: () => null }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: stub },
      { path: '/ordenes/:id', name: 'work-order-detail', component: stub },
    ],
  })
  await router.push('/')
  await router.isReady()

  const wrapper = mount(StockMovements, { props: { productId }, global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

describe('StockMovements', () => {
  beforeEach(() => listMock.mockReset())

  it('muestra cada movimiento con su signo, lo que quedó y su orden', async () => {
    listMock.mockResolvedValue(
      page([
        movement(2, {
          type: 'work_order_out',
          type_label: 'Salida a orden',
          quantity: '-2.00',
          stock_after: '3.00',
          unit_cost: null,
          reason: null,
          work_order: { id: 12, folio: 'OT-000012' },
        }),
        movement(1),
      ]),
    )

    const wrapper = await setup(3)
    const rows = wrapper.findAll('tbody tr')

    expect(listMock).toHaveBeenCalledWith(3, 1)
    expect(rows[0]!.text()).toContain('Salida a orden')
    expect(rows[0]!.text()).toContain('−2')
    expect(rows[0]!.find('.movement-out').exists()).toBe(true)
    expect(rows[0]!.get('a').attributes('href')).toBe('/ordenes/12')
    expect(rows[1]!.text()).toContain('+5')
    expect(rows[1]!.text()).toContain('Factura 1234')
    expect(rows[1]!.text()).toContain('$20.00 c/u')
    expect(rows[1]!.text()).toContain('Ana Admin')
  })

  it('sin movimientos explica que la existencia empieza con una entrada', async () => {
    listMock.mockResolvedValue(page([]))

    const wrapper = await setup()

    expect(wrapper.text()).toContain('Todavía no hay movimientos.')
    expect(wrapper.find('.app-pagination').exists()).toBe(false)
  })

  it('reload() vuelve a pedir la primera página', async () => {
    listMock.mockResolvedValue(page([movement(1)], { current_page: 2, last_page: 2, total: 16 }))
    const wrapper = await setup(3)
    listMock.mockClear()

    ;(wrapper.vm as unknown as { reload: () => void }).reload()
    await flushPromises()

    expect(listMock).toHaveBeenCalledWith(3, 1)
  })
})
