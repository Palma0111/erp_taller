import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { page, product } from '@/components/inventory/__tests__/fixtures'
import { createProduct, listProducts } from '@/services/products'
import ProductsView from '../ProductsView.vue'
import { signInAs } from '@/composables/__tests__/session'

vi.mock('@/services/products', () => ({
  listProducts: vi.fn(),
  createProduct: vi.fn(),
}))

const listMock = vi.mocked(listProducts)
const createMock = vi.mocked(createProduct)

// jsdom no implementa <dialog>.showModal().
const AppModalStub = defineComponent({
  props: { open: Boolean, title: String },
  setup(props, { slots }) {
    return () => (props.open ? h('div', { class: 'modal-stub' }, [slots.default?.(), slots.footer?.()]) : null)
  },
})

async function setup(url = '/inventario') {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/inventario', name: 'products', component: ProductsView },
      { path: '/inventario/:id', name: 'product-detail', component: { render: () => null } },
    ],
  })
  await router.push(url)
  await router.isReady()

  const wrapper = mount(ProductsView, {
    global: { plugins: [router], stubs: { AppModal: AppModalStub } },
  })
  await flushPromises()
  return { router, wrapper }
}

// Las acciones solo se muestran con sesión y permiso: se entra como administrador.
beforeEach(() => signInAs('admin'))

describe('ProductsView', () => {
  beforeEach(() => {
    listMock.mockReset()
    createMock.mockReset()
    listMock.mockResolvedValue(page([]))
  })

  afterEach(() => vi.useRealTimers())

  it('lista código, nombre, existencia con su unidad, mínimo y precio', async () => {
    listMock.mockResolvedValue(
      page([product(1, { stock: '1.50', low_stock: true }), product(2, { code: 'AC-5W30', is_active: false })]),
    )

    const { wrapper } = await setup()
    const rows = wrapper.findAll('tbody tr')

    expect(rows[0]!.text()).toContain('PF-1001')
    expect(rows[0]!.text()).toContain('1.5 juego')
    expect(rows[0]!.text()).toContain('$35.50')
    expect(rows[0]!.text()).toContain('Bajo mínimo')
    expect(rows[0]!.get('a').attributes('href')).toBe('/inventario/1')
    expect(rows[1]!.classes()).toContain('product-inactive')
    expect(rows[1]!.text()).toContain('Desactivado')
  })

  it('lee página, búsqueda y filtros de la URL', async () => {
    await setup('/inventario?buscar=filtro&bajo_minimo=1&desactivados=1&pagina=2')

    expect(listMock).toHaveBeenCalledWith({ page: 2, search: 'filtro', lowStock: true, includeInactive: true })
  })

  it('un filtro va a la URL y vuelve a la primera página', async () => {
    const { router, wrapper } = await setup('/inventario?pagina=3')

    await wrapper.get('#filter-low-stock').setValue(true)
    await flushPromises()

    expect(router.currentRoute.value.query).toEqual({ bajo_minimo: '1' })
    expect(listMock).toHaveBeenLastCalledWith({ page: 1, search: '', lowStock: true, includeInactive: false })
  })

  it('busca cuando se deja de escribir', async () => {
    vi.useFakeTimers()
    const { router, wrapper } = await setup()

    await wrapper.get('#product-search-input').setValue('aceite')
    vi.advanceTimersByTime(300)
    await flushPromises()

    expect(router.currentRoute.value.query).toEqual({ buscar: 'aceite' })
  })

  it('distingue un catálogo vacío de una búsqueda sin resultados', async () => {
    const empty = await setup()
    expect(empty.wrapper.text()).toContain('Aún no hay productos activos en el catálogo.')

    const filtered = await setup('/inventario?bajo_minimo=1')
    expect(filtered.wrapper.text()).toContain('Ningún producto coincide con la búsqueda o los filtros.')
  })

  it('al registrar un producto abre su detalle', async () => {
    createMock.mockResolvedValue(product(9))
    const { router, wrapper } = await setup()

    await wrapper.findAll('button').find((button) => button.text() === 'Nuevo producto')!.trigger('click')
    const inputs = wrapper.findAll('.modal-stub input[type="text"]')
    await inputs[0]!.setValue('PF-1001')
    await inputs[1]!.setValue('Pastillas de freno')
    await inputs[2]!.setValue('juego')
    await inputs[3]!.setValue('35.50')
    await wrapper.get('.modal-stub form').trigger('submit')
    await flushPromises()

    expect(createMock).toHaveBeenCalledWith(expect.objectContaining({ code: 'PF-1001', is_active: true }))
    expect(router.currentRoute.value.fullPath).toBe('/inventario/9')
  })
})
