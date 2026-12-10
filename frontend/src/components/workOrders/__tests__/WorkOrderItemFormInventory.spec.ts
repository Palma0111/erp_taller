import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { page, product } from '@/components/inventory/__tests__/fixtures'
import { ApiError } from '@/services/apiError'
import { listProducts } from '@/services/products'
import WorkOrderItemForm from '../WorkOrderItemForm.vue'
import { workOrderItem } from './fixtures'

vi.mock('@/services/products', () => ({
  listProducts: vi.fn(),
}))

const listMock = vi.mocked(listProducts)

function setup(props: Record<string, unknown> = {}) {
  return mount(WorkOrderItemForm, { props: { formId: 'item-form', ...props } })
}

function textFields(wrapper: ReturnType<typeof setup>) {
  const [description, quantity, unitPrice] = wrapper.findAll('input[type="text"]')
  return { description: description!, quantity: quantity!, unitPrice: unitPrice! }
}

/** Elige «Repuesto», escribe en el buscador y espera los resultados. */
async function searchFor(wrapper: ReturnType<typeof setup>, term: string) {
  await wrapper.get('input[value="part"]').setValue(true)
  await wrapper.get('input[type="search"]').setValue(term)
  vi.advanceTimersByTime(300)
  await flushPromises()
}

describe('WorkOrderItemForm: repuestos del inventario', () => {
  beforeEach(() => {
    vi.useFakeTimers()
    listMock.mockReset()
    listMock.mockResolvedValue(
      page([
        product(4, { code: 'PF-1001', name: 'Pastillas de freno', stock: '5.00', price: '35.50' }),
        product(5, { code: 'PF-1002', name: 'Pastillas traseras', stock: '0.00' }),
      ]),
    )
  })

  afterEach(() => vi.useRealTimers())

  it('el buscador solo aparece en un repuesto nuevo y no consulta la API al abrir', async () => {
    const wrapper = setup()
    expect(wrapper.find('input[type="search"]').exists()).toBe(false)

    await wrapper.get('input[value="part"]').setValue(true)

    expect(wrapper.find('input[type="search"]').exists()).toBe(true)
    expect(listMock).not.toHaveBeenCalled()
  })

  it('busca productos activos cuando se deja de escribir', async () => {
    const wrapper = setup()

    await searchFor(wrapper, ' pastillas ')

    expect(listMock).toHaveBeenCalledTimes(1)
    expect(listMock).toHaveBeenCalledWith({ search: 'pastillas' })
    expect(wrapper.get('[role="status"]').text()).toBe('2 productos')
    const options = wrapper.findAll('[data-testid="product-results"] button')
    expect(options[0]!.text()).toContain('hay 5 juego')
    expect(options[0]!.text()).toContain('$35.50')
  })

  it('un producto sin existencia no se puede elegir', async () => {
    const wrapper = setup()

    await searchFor(wrapper, 'pastillas')
    const options = wrapper.findAll('[data-testid="product-results"] button')

    expect(options[1]!.text()).toContain('Sin existencia')
    expect(options[1]!.attributes('disabled')).toBeDefined()
  })

  it('al elegir un producto llena descripción y precio, y envía product_id', async () => {
    const wrapper = setup()

    await searchFor(wrapper, 'pastillas')
    await wrapper.findAll('[data-testid="product-results"] button')[0]!.trigger('click')

    const { description, quantity, unitPrice } = textFields(wrapper)
    expect((description.element as HTMLInputElement).value).toBe('Pastillas de freno')
    expect((unitPrice.element as HTMLInputElement).value).toBe('35.50')
    expect(wrapper.get('[data-testid="selected-product"]').text()).toContain('PF-1001 · hay 5 juego')
    expect(wrapper.find('input[type="search"]').exists()).toBe(false)

    await quantity.setValue('2')
    await unitPrice.setValue('30.00')
    await wrapper.get('form').trigger('submit')

    expect(wrapper.emitted('submit')).toEqual([
      [{ type: 'part', product_id: 4, description: 'Pastillas de freno', quantity: '2', unit_price: '30.00' }],
    ])
  })

  it('«Quitar» vuelve a un repuesto escrito a mano, sin product_id', async () => {
    const wrapper = setup()

    await searchFor(wrapper, 'pastillas')
    await wrapper.findAll('[data-testid="product-results"] button')[0]!.trigger('click')
    await wrapper.findAll('button').find((button) => button.text() === 'Quitar')!.trigger('click')
    await wrapper.get('form').trigger('submit')

    expect(wrapper.find('input[type="search"]').exists()).toBe(true)
    expect(wrapper.emitted('submit')?.[0]?.[0]).not.toHaveProperty('product_id')
  })

  it('pasar a mano de obra suelta el producto elegido', async () => {
    const wrapper = setup()

    await searchFor(wrapper, 'pastillas')
    await wrapper.findAll('[data-testid="product-results"] button')[0]!.trigger('click')
    await wrapper.get('input[value="labor"]').setValue(true)
    await wrapper.get('form').trigger('submit')

    expect(wrapper.find('[data-testid="selected-product"]').exists()).toBe(false)
    expect(wrapper.emitted('submit')?.[0]?.[0]).not.toHaveProperty('product_id')
  })

  it('avisa cuando ningún producto coincide', async () => {
    listMock.mockResolvedValue(page([]))
    const wrapper = setup()

    await searchFor(wrapper, 'xyz')

    expect(wrapper.get('[role="status"]').text()).toBe('Ningún producto activo coincide con "xyz".')
  })

  it('una línea del inventario conserva su producto y no cambia de tipo', async () => {
    const item = workOrderItem(8, {
      type: 'part',
      type_label: 'Repuesto',
      description: 'Pastillas de freno',
      quantity: '2.00',
      unit_price: '35.50',
      product: { id: 4, code: 'PF-1001', unit: 'juego' },
    })
    const wrapper = setup({ item })

    expect(wrapper.get('fieldset').attributes('disabled')).toBeDefined()
    expect(wrapper.get('[data-testid="selected-product"]').text()).toContain('PF-1001')
    expect(wrapper.findAll('button').some((button) => button.text() === 'Quitar')).toBe(false)
    expect(wrapper.find('input[type="search"]').exists()).toBe(false)

    await textFields(wrapper).quantity.setValue('3')
    await wrapper.get('form').trigger('submit')

    expect(wrapper.emitted('submit')?.[0]?.[0]).toEqual({
      type: 'part',
      product_id: 4,
      description: 'Pastillas de freno',
      quantity: '3',
      unit_price: '35.50',
    })
  })

  it('muestra la existencia insuficiente en la cantidad', () => {
    const message = 'No alcanza la existencia de PF-1001: hay 5 y se necesitan 6.'
    const error = new ApiError(409, 'INSUFFICIENT_STOCK', message, [{ field: 'quantity', message }])
    const wrapper = setup({ error })

    expect(textFields(wrapper).quantity.classes()).toContain('is-invalid')
    expect(wrapper.text()).toContain(message)
  })
})
