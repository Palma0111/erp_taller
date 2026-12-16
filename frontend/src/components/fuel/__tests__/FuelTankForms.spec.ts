import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { ApiError } from '@/services/apiError'
import FuelAdjustmentForm from '../FuelAdjustmentForm.vue'
import FuelEntryForm from '../FuelEntryForm.vue'
import FuelTankForm from '../FuelTankForm.vue'
import FuelTankGauge from '../FuelTankGauge.vue'
import { fuelTank } from './fixtures'

describe('FuelEntryForm', () => {
  const setup = (error: ApiError | null = null) =>
    mount(FuelEntryForm, { props: { formId: 'f', tank: fuelTank(1), error } })

  it('dice cuánto cabe con 3 decimales', () => {
    expect(setup().get('[data-testid="free-capacity"]').text()).toBe('1,000.000 gal')
  })

  it('emite la entrada; proveedor y factura vacíos van como null', async () => {
    const wrapper = setup()
    const [gallons, cost, supplier] = wrapper.findAll('input')

    await gallons!.setValue(' 500.125 ')
    await cost!.setValue('4.1055')
    await supplier!.setValue(' Distribuidora del Sur ')
    await wrapper.get('form').trigger('submit')

    expect(wrapper.emitted('submit')).toEqual([
      [{ gallons: '500.125', unit_cost: '4.1055', supplier: 'Distribuidora del Sur', invoice_number: null }],
    ])
  })

  it('muestra junto a los galones que no caben', () => {
    const message = 'No caben 1,500 galones en el tanque.'
    const wrapper = setup(new ApiError(422, 'TANK_OVER_CAPACITY', message, [{ field: 'gallons', message }]))

    expect(wrapper.findAll('input')[0]!.classes()).toContain('is-invalid')
    expect(wrapper.text()).toContain(message)
  })
})

describe('FuelAdjustmentForm', () => {
  const setup = (error: ApiError | null = null) =>
    mount(FuelAdjustmentForm, { props: { formId: 'f', tank: fuelTank(1), error } })

  it.each([
    ['980.25', 'Se registrará una salida de 519.750 gal.'],
    ['1500.001', 'Se registrará una entrada de 0.001 gal.'],
    ['1500', 'Coincide con la existencia: no se registrará ningún ajuste.'],
  ])('con %s medidos avisa la diferencia', async (measured, message) => {
    const wrapper = setup()

    await wrapper.findAll('input')[0]!.setValue(measured)

    expect(wrapper.get('[data-testid="difference"]').text()).toBe(message)
  })

  it.each(['', '-1', '1.0005', 'diez'])('no avisa nada con "%s"', async (measured) => {
    const wrapper = setup()

    await wrapper.findAll('input')[0]!.setValue(measured)

    expect(wrapper.find('[data-testid="difference"]').exists()).toBe(false)
  })

  it('emite lo medido y el motivo', async () => {
    const wrapper = setup()
    const [measured, reason] = wrapper.findAll('input')

    await measured!.setValue(' 1490.5 ')
    await reason!.setValue(' Medición ')
    await wrapper.get('form').trigger('submit')

    expect(wrapper.emitted('submit')).toEqual([[{ measured_stock: '1490.5', reason: 'Medición' }]])
  })

  it('muestra los errores de la API en su campo', () => {
    const wrapper = setup(
      new ApiError(422, 'VALIDATION_ERROR', 'Los datos enviados no son válidos.', [
        { field: 'reason', message: 'El campo motivo es obligatorio.' },
      ]),
    )

    expect(wrapper.findAll('input')[1]!.classes()).toContain('is-invalid')
    expect(wrapper.text()).toContain('El campo motivo es obligatorio.')
  })
})

describe('FuelTankForm', () => {
  it('crea un tanque activo, sin el interruptor; el mínimo vacío es 0', async () => {
    const wrapper = mount(FuelTankForm, { props: { formId: 'f' } })
    const [name, capacity, minStock] = wrapper.findAll('input')

    expect(wrapper.find('[role="switch"]').exists()).toBe(false)
    await name!.setValue(' Tanque norte ')
    await wrapper.get('select').setValue('regular')
    await capacity!.setValue('2500.5')
    await minStock!.setValue('')
    await wrapper.get('form').trigger('submit')

    expect(wrapper.emitted('submit')).toEqual([
      [{ name: 'Tanque norte', fuel_type: 'regular', capacity: '2500.5', min_stock: '0', is_active: true }],
    ])
  })

  it('edita con los datos del tanque y permite desactivarlo', async () => {
    const wrapper = mount(FuelTankForm, { props: { formId: 'f', tank: fuelTank(1) } })

    await wrapper.get('[role="switch"]').setValue(false)
    await wrapper.get('form').trigger('submit')

    expect(wrapper.emitted('submit')).toEqual([
      [{ name: 'Tanque diésel', fuel_type: 'diesel', capacity: '2500.000', min_stock: '300.000', is_active: false }],
    ])
  })

  it.each([true, false])('con movimientos: %s, bloquea el combustible', (locked) => {
    const wrapper = mount(FuelTankForm, { props: { formId: 'f', tank: fuelTank(1, { fuel_type_locked: locked }) } })

    expect(wrapper.get('select').attributes('disabled') !== undefined).toBe(locked)
    expect(wrapper.text().includes('Ya tiene movimientos: no se puede cambiar.')).toBe(locked)
  })
})

describe('FuelTankGauge', () => {
  it('dibuja el nivel y la marca del mínimo', () => {
    const wrapper = mount(FuelTankGauge, { props: { tank: fuelTank(1) } })

    expect(wrapper.get('[role="meter"]').attributes('aria-valuenow')).toBe('60')
    expect(wrapper.get('.gauge-fill').attributes('style')).toContain('width: 60%')
    expect(wrapper.get('.gauge-minimum').attributes('style')).toContain('left: 12%')
    expect(wrapper.find('.is-low').exists()).toBe(false)
  })

  it('resalta un tanque bajo el mínimo y no marca un mínimo de 0', () => {
    const wrapper = mount(FuelTankGauge, {
      props: { tank: fuelTank(1, { stock: '0.000', min_stock: '0.000', low_stock: true }) },
    })

    expect(wrapper.find('.is-low').exists()).toBe(true)
    expect(wrapper.find('.gauge-minimum').exists()).toBe(false)
  })
})
