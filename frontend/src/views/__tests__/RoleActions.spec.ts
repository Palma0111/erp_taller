import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, type Component } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { product } from '@/components/inventory/__tests__/fixtures'
import WorkOrderItems from '@/components/workOrders/WorkOrderItems.vue'
import { paginated, workOrder, workOrderItem } from '@/components/workOrders/__tests__/fixtures'
import { signInAs } from '@/composables/__tests__/session'
import { getProduct, listProducts, listStockMovements } from '@/services/products'
import { getWorkOrder, listWorkOrders } from '@/services/workOrders'
import type { Role } from '@/types/auth'
import type { WorkOrder } from '@/types/workOrder'
import ProductDetailView from '../ProductDetailView.vue'
import ProductsView from '../ProductsView.vue'
import WorkOrderDetailView from '../WorkOrderDetailView.vue'

/**
 * Cada rol ve solo los botones que puede usar (Issue #55). La API vuelve a
 * revisar cada acción; aquí se prueba que la interfaz no ofrezca lo que la
 * API rechazaría.
 */

vi.mock('@/services/workOrders', () => ({
  listWorkOrders: vi.fn(),
  createWorkOrder: vi.fn(),
  getWorkOrder: vi.fn(),
  updateWorkOrder: vi.fn(),
  changeWorkOrderStatus: vi.fn(),
  addWorkOrderItem: vi.fn(),
  updateWorkOrderItem: vi.fn(),
  removeWorkOrderItem: vi.fn(),
}))
vi.mock('@/services/products', () => ({
  listProducts: vi.fn(),
  createProduct: vi.fn(),
  getProduct: vi.fn(),
  updateProduct: vi.fn(),
  registerStockEntry: vi.fn(),
  adjustStock: vi.fn(),
  listStockMovements: vi.fn(),
}))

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

const stub = { render: () => null }

async function mountAt(path: string, component: Component, props: Record<string, unknown> = {}) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/flota/:id', name: 'fleet-vehicle-detail', component: stub },
      { path: '/ordenes', name: 'work-orders', component: stub },
      { path: '/ordenes/:id', name: 'work-order-detail', component: stub },
      { path: '/inventario', name: 'products', component: stub },
      { path: '/inventario/:id', name: 'product-detail', component: stub },
    ],
  })
  await router.push(path)
  await router.isReady()
  const wrapper = mount(component, {
    props,
    global: { plugins: [router], stubs: { AppModal: AppModalStub, ConfirmDialog: true } },
  })
  await flushPromises()
  return wrapper
}

type Wrapper = Awaited<ReturnType<typeof mountAt>>

function buttonTexts(wrapper: Wrapper): string[] {
  return wrapper.findAll('button').map((button) => button.text())
}

beforeEach(() => {
  vi.clearAllMocks()
})

describe('Orden de trabajo', () => {
  function order(overrides: Partial<WorkOrder> = {}): WorkOrder {
    return workOrder(12, { items: [workOrderItem(1)], ...overrides })
  }

  it.each<[Role, boolean]>([
    ['admin', true],
    ['reception', true],
    ['mechanic', true],
    ['inventory_manager', false],
  ])('%s: botón Editar → %s', async (role, allowed) => {
    vi.mocked(getWorkOrder).mockResolvedValue(order())
    await signInAs(role)
    const wrapper = await mountAt('/ordenes/12', WorkOrderDetailView, { id: 12 })

    expect(buttonTexts(wrapper).includes('Editar')).toBe(allowed)
  })

  it('el mecánico edita el diagnóstico, pero no la falla ni la fecha prometida', async () => {
    vi.mocked(getWorkOrder).mockResolvedValue(order())
    await signInAs('mechanic')
    const wrapper = await mountAt('/ordenes/12', WorkOrderDetailView, { id: 12 })

    await wrapper.findAll('button').find((button) => button.text() === 'Editar')!.trigger('click')
    const form = wrapper.get('[data-title="Editar orden"]')
    const [reported, diagnosis] = form.findAll('textarea')

    expect(reported!.attributes('readonly')).toBeDefined()
    expect(form.get('input[type="datetime-local"]').attributes('readonly')).toBeDefined()
    expect(diagnosis!.attributes('readonly')).toBeUndefined()
    expect(form.text()).toContain('Tu rol no permite cambiarla.')
  })

  it('recepción edita todos los campos', async () => {
    vi.mocked(getWorkOrder).mockResolvedValue(order())
    await signInAs('reception')
    const wrapper = await mountAt('/ordenes/12', WorkOrderDetailView, { id: 12 })

    await wrapper.findAll('button').find((button) => button.text() === 'Editar')!.trigger('click')
    const form = wrapper.get('[data-title="Editar orden"]')

    expect(form.findAll('[readonly]')).toHaveLength(0)
  })

  it('muestra solo los cambios de estado que la API permite a la persona', async () => {
    vi.mocked(getWorkOrder).mockResolvedValue(order({ allowed_transitions: ['in_progress'] }))
    await signInAs('mechanic')
    const wrapper = await mountAt('/ordenes/12', WorkOrderDetailView, { id: 12 })

    const actions = wrapper.get('.page-actions').findAll('button')
    expect(actions).toHaveLength(1)
    expect(wrapper.text()).not.toContain('Cancelar orden')
  })

  it.each<[Role, boolean]>([
    ['admin', true],
    ['reception', true],
    ['mechanic', false],
    ['inventory_manager', false],
  ])('%s: agregar y cambiar líneas → %s', async (role, allowed) => {
    await signInAs(role)
    const wrapper = mount(WorkOrderItems, {
      props: { order: order() },
      global: { stubs: { AppModal: AppModalStub, ConfirmDialog: true, RouterLink: true } },
    })

    expect(buttonTexts(wrapper).includes('Agregar línea')).toBe(allowed)
    expect(wrapper.find('[aria-label^="Editar"]').exists()).toBe(allowed)
    expect(wrapper.text().includes('Solo lectura')).toBe(!allowed)
  })
})

describe('Inventario', () => {
  it.each<[Role, boolean]>([
    ['admin', true],
    ['reception', false],
    ['mechanic', false],
    ['inventory_manager', true],
  ])('%s: nuevo producto → %s', async (role, allowed) => {
    vi.mocked(listProducts).mockResolvedValue(paginated([product(3)]))
    await signInAs(role)
    const wrapper = await mountAt('/inventario', ProductsView)

    expect(buttonTexts(wrapper).includes('Nuevo producto')).toBe(allowed)
  })

  it.each<[Role, string[]]>([
    ['admin', ['Registrar entrada', 'Ajustar por conteo', 'Editar', 'Desactivar']],
    ['inventory_manager', ['Registrar entrada', 'Ajustar por conteo', 'Editar', 'Desactivar']],
    ['reception', []],
    ['mechanic', []],
  ])('%s: acciones del producto %j', async (role, expected) => {
    vi.mocked(getProduct).mockResolvedValue(product(3))
    vi.mocked(listStockMovements).mockResolvedValue(paginated([]))
    await signInAs(role)
    const wrapper = await mountAt('/inventario/3', ProductDetailView, { id: 3 })

    const actions = ['Registrar entrada', 'Ajustar por conteo', 'Editar', 'Desactivar']
    expect(buttonTexts(wrapper).filter((text) => actions.includes(text))).toEqual(expected)
    // Ver la existencia no pide permiso.
    expect(wrapper.find('[data-testid="product-stock"]').exists()).toBe(true)
  })
})
