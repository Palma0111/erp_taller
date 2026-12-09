import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { ApiError } from '@/services/apiError'
import WorkOrderItemForm from '../WorkOrderItemForm.vue'
import { workOrderItem } from './fixtures'

function setup(props: Record<string, unknown> = {}) {
  return mount(WorkOrderItemForm, { props: { formId: 'item-form', ...props } })
}

function fields(wrapper: ReturnType<typeof setup>) {
  const [description, quantity, unitPrice] = wrapper.findAll('input[type="text"]')
  return { description: description!, quantity: quantity!, unitPrice: unitPrice! }
}

describe('WorkOrderItemForm', () => {
  it('una línea nueva empieza como mano de obra con cantidad 1', () => {
    const wrapper = setup()
    const { quantity, unitPrice } = fields(wrapper)

    expect((wrapper.get('input[value="labor"]').element as HTMLInputElement).checked).toBe(true)
    expect((quantity.element as HTMLInputElement).value).toBe('1')
    expect((unitPrice.element as HTMLInputElement).value).toBe('')
  })

  it('emite cantidad y precio como texto, tal como se escribieron', async () => {
    const wrapper = setup()
    const { description, quantity, unitPrice } = fields(wrapper)

    await wrapper.get('input[value="part"]').setValue(true)
    await description.setValue('  Pastillas delanteras  ')
    await quantity.setValue(' 2 ')
    await unitPrice.setValue('24.99')
    await wrapper.get('form').trigger('submit')

    expect(wrapper.emitted('submit')).toEqual([
      [{ type: 'part', description: 'Pastillas delanteras', quantity: '2', unit_price: '24.99' }],
    ])
  })

  it('al editar empieza con los valores de la línea', () => {
    const wrapper = setup({ item: workOrderItem(4, { type: 'part', type_label: 'Repuesto', unit_price: '24.99' }) })
    const { description, quantity, unitPrice } = fields(wrapper)

    expect((wrapper.get('input[value="part"]').element as HTMLInputElement).checked).toBe(true)
    expect((description.element as HTMLInputElement).value).toBe('Cambio de pastillas')
    expect((quantity.element as HTMLInputElement).value).toBe('1.50')
    expect((unitPrice.element as HTMLInputElement).value).toBe('24.99')
  })

  it('muestra los errores de cada campo, también el de decimales', () => {
    const error = new ApiError(422, 'VALIDATION_ERROR', 'Los datos enviados no son válidos.', [
      { field: 'quantity', message: 'La cantidad puede tener como máximo 2 decimales.' },
      { field: 'unit_price', message: 'El campo precio unitario es obligatorio.' },
    ])
    const wrapper = setup({ error })
    const { quantity, unitPrice } = fields(wrapper)

    expect(wrapper.text()).toContain('La cantidad puede tener como máximo 2 decimales.')
    expect(wrapper.text()).toContain('El campo precio unitario es obligatorio.')
    expect(quantity.classes()).toContain('is-invalid')
    expect(unitPrice.classes()).toContain('is-invalid')
  })
})
