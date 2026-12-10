import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { ApiError } from '@/services/apiError'
import ProductForm from '../ProductForm.vue'
import { product } from './fixtures'

function setup(props: Record<string, unknown> = {}) {
  return mount(ProductForm, { props: { formId: 'product-form', ...props } })
}

function fields(wrapper: ReturnType<typeof setup>) {
  const [code, name, unit, price, minStock] = wrapper.findAll('input[type="text"]')
  return {
    code: code!,
    name: name!,
    unit: unit!,
    price: price!,
    minStock: minStock!,
    description: wrapper.get('textarea'),
  }
}

describe('ProductForm', () => {
  it('un producto nuevo empieza activo, con mínimo 0 y sin interruptor de estado', () => {
    const wrapper = setup()

    expect((fields(wrapper).minStock.element as HTMLInputElement).value).toBe('0')
    expect(wrapper.find('input[type="checkbox"]').exists()).toBe(false)
  })

  it('emite los datos limpios, sin existencia ni costo', async () => {
    const wrapper = setup()
    const { code, name, unit, price, minStock, description } = fields(wrapper)

    await code.setValue(' pf-1001 ')
    await name.setValue(' Pastillas de freno ')
    await unit.setValue('juego')
    await price.setValue('35.5')
    await minStock.setValue('2')
    await description.setValue('   ')
    await wrapper.get('form').trigger('submit')

    expect(wrapper.emitted('submit')).toEqual([
      [
        {
          code: 'pf-1001',
          name: 'Pastillas de freno',
          unit: 'juego',
          price: '35.5',
          min_stock: '2',
          description: null,
          is_active: true,
        },
      ],
    ])
  })

  it('al editar empieza con los valores del producto y permite desactivarlo', async () => {
    const wrapper = setup({ product: product(3, { description: 'Cerámicas' }) })
    const { code, price, description } = fields(wrapper)

    expect((code.element as HTMLInputElement).value).toBe('PF-1001')
    expect((price.element as HTMLInputElement).value).toBe('35.50')
    expect((description.element as HTMLTextAreaElement).value).toBe('Cerámicas')

    await wrapper.get('input[type="checkbox"]').setValue(false)
    await wrapper.get('form').trigger('submit')

    expect(wrapper.emitted('submit')?.[0]?.[0]).toMatchObject({ is_active: false, min_stock: '2.00' })
  })

  it('muestra el código repetido en su campo', () => {
    const error = new ApiError(409, 'PRODUCT_CODE_TAKEN', 'Ya existe un producto con el código PF-1001.', [
      { field: 'code', message: 'Ya existe un producto con el código PF-1001.' },
    ])
    const wrapper = setup({ error })

    expect(fields(wrapper).code.classes()).toContain('is-invalid')
    expect(wrapper.text()).toContain('Ya existe un producto con el código PF-1001.')
  })
})
