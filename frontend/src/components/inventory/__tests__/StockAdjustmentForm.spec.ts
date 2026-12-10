import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { ApiError } from '@/services/apiError'
import StockAdjustmentForm from '../StockAdjustmentForm.vue'
import { product } from './fixtures'

function setup(props: Record<string, unknown> = {}) {
  return mount(StockAdjustmentForm, {
    props: { formId: 'adjustment-form', product: product(1, { stock: '10.00', unit: 'pieza' }), ...props },
  })
}

function fields(wrapper: ReturnType<typeof setup>) {
  const [counted, reason] = wrapper.findAll('input')
  return { counted: counted!, reason: reason! }
}

describe('StockAdjustmentForm', () => {
  it('muestra la existencia del sistema', () => {
    expect(setup().get('[data-testid="current-stock"]').text()).toBe('10 pieza')
  })

  it.each([
    ['7', 'Se registrará una salida de 3 pieza.'],
    ['12.5', 'Se registrará una entrada de 2.5 pieza.'],
    ['10', 'Coincide con la existencia: no se registrará ningún ajuste.'],
  ])('con %s contadas avisa la diferencia', async (counted, message) => {
    const wrapper = setup()

    await fields(wrapper).counted.setValue(counted)

    expect(wrapper.get('[data-testid="difference"]').text()).toBe(message)
  })

  it.each(['', '-1', '1.005', 'diez'])('no avisa nada con "%s"', async (counted) => {
    const wrapper = setup()

    await fields(wrapper).counted.setValue(counted)

    expect(wrapper.find('[data-testid="difference"]').exists()).toBe(false)
  })

  it('emite lo contado y el motivo', async () => {
    const wrapper = setup()
    const { counted, reason } = fields(wrapper)

    await counted.setValue(' 7 ')
    await reason.setValue(' Conteo de fin de mes ')
    await wrapper.get('form').trigger('submit')

    expect(wrapper.emitted('submit')).toEqual([[{ counted_stock: '7', reason: 'Conteo de fin de mes' }]])
  })

  it('muestra los errores de la API en su campo', () => {
    const error = new ApiError(422, 'VALIDATION_ERROR', 'Los datos enviados no son válidos.', [
      { field: 'reason', message: 'El campo motivo es obligatorio.' },
    ])
    const wrapper = setup({ error })

    expect(fields(wrapper).reason.classes()).toContain('is-invalid')
    expect(wrapper.text()).toContain('El campo motivo es obligatorio.')
  })
})
