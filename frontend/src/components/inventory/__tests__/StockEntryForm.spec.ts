import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { ApiError } from '@/services/apiError'
import StockEntryForm from '../StockEntryForm.vue'
import { product } from './fixtures'

function setup(props: Record<string, unknown> = {}) {
  return mount(StockEntryForm, { props: { formId: 'entry-form', product: product(1), ...props } })
}

function fields(wrapper: ReturnType<typeof setup>) {
  const [quantity, unitCost, note] = wrapper.findAll('input')
  return { quantity: quantity!, unitCost: unitCost!, note: note! }
}

describe('StockEntryForm', () => {
  it('el costo empieza con el de la última entrada y la unidad está en la etiqueta', () => {
    const wrapper = setup()

    expect((fields(wrapper).unitCost.element as HTMLInputElement).value).toBe('20.00')
    expect(wrapper.text()).toContain('Cantidad (juego)')
  })

  it('emite cantidad y costo como texto, y la nota vacía como null', async () => {
    const wrapper = setup()
    const { quantity, unitCost } = fields(wrapper)

    await quantity.setValue(' 12.5 ')
    await unitCost.setValue('8.25')
    await wrapper.get('form').trigger('submit')

    expect(wrapper.emitted('submit')).toEqual([[{ quantity: '12.5', unit_cost: '8.25', note: null }]])
  })

  it('muestra los errores de la API en su campo', () => {
    const error = new ApiError(422, 'VALIDATION_ERROR', 'Los datos enviados no son válidos.', [
      { field: 'quantity', message: 'La cantidad puede tener como máximo 2 decimales.' },
    ])
    const wrapper = setup({ error })

    expect(fields(wrapper).quantity.classes()).toContain('is-invalid')
    expect(wrapper.text()).toContain('La cantidad puede tener como máximo 2 decimales.')
  })
})
