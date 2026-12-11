import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { ApiError } from '@/services/apiError'
import { addWorkOrderItem } from '@/services/workOrders'
import WorkOrderItems from '../WorkOrderItems.vue'
import { workOrder, workOrderItem } from './fixtures'
import { signInAs } from '@/composables/__tests__/session'

vi.mock('@/services/workOrders', () => ({
  addWorkOrderItem: vi.fn(),
  updateWorkOrderItem: vi.fn(),
  removeWorkOrderItem: vi.fn(),
}))

vi.mock('@/services/products', () => ({
  listProducts: vi.fn(),
}))

const addMock = vi.mocked(addWorkOrderItem)

// jsdom no implementa <dialog>.showModal().
const AppModalStub = defineComponent({
  props: { open: Boolean, title: String },
  setup(props, { slots }) {
    return () =>
      props.open
        ? h('div', { class: 'modal-stub', 'data-title': props.title }, [slots.default?.(), slots.footer?.()])
        : null
  },
})

const CATALOG_PART = workOrderItem(3, {
  type: 'part',
  type_label: 'Repuesto',
  description: 'Pastillas de freno',
  quantity: '2.00',
  unit_price: '35.50',
  subtotal: '71.00',
  product: { id: 4, code: 'PF-1001', unit: 'juego' },
})

async function setup() {
  const stub = { render: () => null }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: stub },
      { path: '/inventario/:id', name: 'product-detail', component: stub },
    ],
  })
  await router.push('/')
  await router.isReady()

  return mount(WorkOrderItems, {
    props: { order: workOrder(12, { items: [CATALOG_PART], total: '71.00' }) },
    global: { plugins: [router], stubs: { AppModal: AppModalStub } },
  })
}

// Las acciones solo se muestran con sesión y permiso: se entra como administrador.
beforeEach(() => signInAs('admin'))

describe('WorkOrderItems: repuestos del inventario', () => {
  it('una línea del inventario enlaza a su producto', async () => {
    const wrapper = await setup()

    const link = wrapper.get('a.item-product')
    expect(link.text()).toBe('PF-1001')
    expect(link.attributes('href')).toBe('/inventario/4')
  })

  it('una existencia insuficiente se queda en el formulario y no recarga la orden', async () => {
    const message = 'No alcanza la existencia de PF-1001: hay 5 y se necesitan 6.'
    addMock.mockRejectedValue(
      new ApiError(409, 'INSUFFICIENT_STOCK', message, [{ field: 'quantity', message }]),
    )
    const wrapper = await setup()

    await wrapper.findAll('button').find((button) => button.text() === 'Agregar línea')!.trigger('click')
    const modal = wrapper.get('[data-title="Agregar línea"]')
    await modal.get('form').trigger('submit')
    await flushPromises()

    expect(modal.text()).toContain(message)
    expect(wrapper.emitted('stale')).toBeUndefined()
    expect(wrapper.find('[data-title="Agregar línea"]').exists()).toBe(true)
  })
})
