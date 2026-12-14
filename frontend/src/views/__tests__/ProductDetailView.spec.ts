import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { movement, page, product } from '@/components/inventory/__tests__/fixtures'
import { useToast } from '@/composables/useToast'
import { ApiError } from '@/services/apiError'
import {
  adjustStock,
  getProduct,
  listStockMovements,
  registerStockEntry,
  updateProduct,
} from '@/services/products'
import ProductDetailView from '../ProductDetailView.vue'
import { signInAs } from '@/composables/__tests__/session'

vi.mock('@/services/products', () => ({
  getProduct: vi.fn(),
  updateProduct: vi.fn(),
  registerStockEntry: vi.fn(),
  adjustStock: vi.fn(),
  listStockMovements: vi.fn(),
}))

const getMock = vi.mocked(getProduct)
const updateMock = vi.mocked(updateProduct)
const entryMock = vi.mocked(registerStockEntry)
const adjustMock = vi.mocked(adjustStock)
const movementsMock = vi.mocked(listStockMovements)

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

async function mountDetail(id = 3) {
  const stub = { render: () => null }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/inventario', name: 'products', component: stub },
      { path: '/inventario/:id', name: 'product-detail', component: ProductDetailView },
      { path: '/ordenes/:id', name: 'work-order-detail', component: stub },
    ],
  })
  await router.push(`/inventario/${id}`)
  await router.isReady()

  const wrapper = mount(ProductDetailView, {
    props: { id },
    global: { plugins: [router], stubs: { AppModal: AppModalStub } },
  })
  await flushPromises()
  return wrapper
}

type Wrapper = Awaited<ReturnType<typeof mountDetail>>

function buttonByText(wrapper: Wrapper, text: string) {
  const button = wrapper.findAll('button').find((candidate) => candidate.text() === text)
  if (!button) throw new Error(`No hay un botón "${text}"`)
  return button
}

function toastMessages(): string[] {
  return useToast().toasts.value.map((toast) => toast.message)
}

// Las acciones solo se muestran con sesión y permiso: se entra como administrador.
beforeEach(() => signInAs('admin'))

describe('ProductDetailView', () => {
  beforeEach(() => {
    getMock.mockReset()
    updateMock.mockReset()
    entryMock.mockReset()
    adjustMock.mockReset()
    movementsMock.mockReset()
    getMock.mockResolvedValue(product(3))
    movementsMock.mockResolvedValue(page([movement(1)]))
  })

  it('muestra existencia, mínimo, precio, costo e historial', async () => {
    const wrapper = await mountDetail(3)

    expect(getMock).toHaveBeenCalledWith(3)
    expect(movementsMock).toHaveBeenCalledWith(3, 1)
    expect(wrapper.get('h1').text()).toContain('Pastillas de freno delanteras')
    expect(wrapper.get('[data-testid="product-stock"]').text()).toBe('5')
    expect(wrapper.text()).toContain('Mínimo: 2')
    expect(wrapper.text()).toContain('$35.50')
    expect(wrapper.text()).toContain('$20.00')
    expect(wrapper.findAll('tbody tr')).toHaveLength(1)
  })

  it('una entrada muestra la existencia nueva y recarga el historial', async () => {
    entryMock.mockResolvedValue(product(3, { stock: '17.50', cost: '8.25' }))
    const wrapper = await mountDetail(3)
    movementsMock.mockClear()

    await buttonByText(wrapper, 'Registrar entrada').trigger('click')
    const [quantity, unitCost] = wrapper.findAll('.modal-stub input')
    await quantity!.setValue('12.5')
    await unitCost!.setValue('8.25')
    await wrapper.get('.modal-stub form').trigger('submit')
    await flushPromises()

    expect(entryMock).toHaveBeenCalledWith(3, { quantity: '12.5', unit_cost: '8.25', note: null })
    expect(wrapper.get('[data-testid="product-stock"]').text()).toBe('17.5')
    expect(movementsMock).toHaveBeenCalledWith(3, 1)
    expect(wrapper.find('.modal-stub').exists()).toBe(false)
    expect(toastMessages()).toContain('Entrada registrada.')
  })

  it('un ajuste sin diferencia avisa que no se registró nada', async () => {
    adjustMock.mockResolvedValue(product(3))
    const wrapper = await mountDetail(3)

    await buttonByText(wrapper, 'Ajustar por conteo').trigger('click')
    const [counted, reason] = wrapper.findAll('.modal-stub input')
    await counted!.setValue('5')
    await reason!.setValue('Conteo')
    await wrapper.get('.modal-stub form').trigger('submit')
    await flushPromises()

    expect(adjustMock).toHaveBeenCalledWith(3, { counted_stock: '5', reason: 'Conteo' })
    expect(toastMessages()).toContain('La existencia coincidía: no se registró ningún ajuste.')
  })

  it('un error de la API se queda en la ventana, junto a su campo', async () => {
    adjustMock.mockRejectedValue(
      new ApiError(422, 'VALIDATION_ERROR', 'Los datos enviados no son válidos.', [
        { field: 'reason', message: 'El campo motivo es obligatorio.' },
      ]),
    )
    const wrapper = await mountDetail(3)

    await buttonByText(wrapper, 'Ajustar por conteo').trigger('click')
    await wrapper.findAll('.modal-stub input')[0]!.setValue('4')
    await wrapper.get('.modal-stub form').trigger('submit')
    await flushPromises()

    expect(wrapper.find('.modal-stub').exists()).toBe(true)
    expect(wrapper.text()).toContain('El campo motivo es obligatorio.')
    expect(wrapper.get('[data-testid="product-stock"]').text()).toBe('5')
  })

  it('desactivar pide confirmación y envía el producto completo', async () => {
    updateMock.mockResolvedValue(product(3, { is_active: false }))
    const wrapper = await mountDetail(3)

    await buttonByText(wrapper, 'Desactivar').trigger('click')
    expect(updateMock).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('Ya no se podrá agregar a órdenes nuevas.')

    await wrapper.findAll('.modal-stub button').find((button) => button.text() === 'Desactivar')!.trigger('click')
    await flushPromises()

    expect(updateMock).toHaveBeenCalledWith(3, {
      code: 'PF-1001',
      name: 'Pastillas de freno delanteras',
      description: null,
      unit: 'juego',
      price: '35.50',
      min_stock: '2.00',
      is_active: false,
    })
    expect(wrapper.get('h1').text()).toContain('Desactivado')
    expect(wrapper.text()).toContain('Este producto está desactivado')
    expect(toastMessages()).toContain('Producto desactivado.')
  })

  it('reactivar no pide confirmación', async () => {
    getMock.mockResolvedValue(product(3, { is_active: false }))
    updateMock.mockResolvedValue(product(3))
    const wrapper = await mountDetail(3)

    await buttonByText(wrapper, 'Reactivar').trigger('click')
    await flushPromises()

    expect(updateMock).toHaveBeenCalledWith(3, expect.objectContaining({ is_active: true }))
    expect(toastMessages()).toContain('Producto reactivado.')
  })

  it('un producto inexistente muestra el error sin botón de reintentar', async () => {
    getMock.mockRejectedValue(new ApiError(404, 'PRODUCT_NOT_FOUND', 'Producto no encontrado.', []))

    const wrapper = await mountDetail(999)

    expect(wrapper.text()).toContain('Producto no encontrado.')
    expect(wrapper.findAll('button').some((button) => button.text() === 'Reintentar')).toBe(false)
  })
})
