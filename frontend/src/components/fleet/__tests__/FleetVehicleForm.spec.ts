import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { ApiError } from '@/services/apiError'
import FleetVehicleForm from '../FleetVehicleForm.vue'
import { fleetVehicle } from '@/components/fuel/__tests__/fixtures'

describe('FleetVehicleForm', () => {
  it('empieza con los datos propios y envía un campo vacío como null', async () => {
    const wrapper = mount(FleetVehicleForm, {
      props: { formId: 'f', vehicle: fleetVehicle(1, { local_tank_capacity: '18.000', expected_km_per_gallon: '30.00' }) },
    })
    const [capacity, efficiency] = wrapper.findAll('input')

    expect(capacity!.element.value).toBe('18.000')
    expect(efficiency!.element.value).toBe('30.00')

    await capacity!.setValue('  ')
    await efficiency!.setValue(' 28.5 ')
    await wrapper.get('form').trigger('submit')

    expect(wrapper.emitted('submit')![0]).toEqual([{ local_tank_capacity: null, expected_km_per_gallon: '28.5' }])
  })

  it('explica cuándo vale la capacidad propia', () => {
    const withProvider = mount(FleetVehicleForm, { props: { formId: 'f', vehicle: fleetVehicle(1) } })
    expect(withProvider.text()).toContain('El proveedor ya trae la suya')

    const withoutProvider = mount(FleetVehicleForm, {
      props: { formId: 'f', vehicle: fleetVehicle(1, { provider_tank_capacity: null }) },
    })
    expect(withoutProvider.text()).toContain('esta es la que se usa en los despachos')
  })

  it('muestra el error de cada campo', () => {
    const error = new ApiError(422, 'VALIDATION_ERROR', 'Datos inválidos.', [
      { field: 'expected_km_per_gallon', message: 'El campo rendimiento esperado debe ser mayor que 0.' },
    ])

    const wrapper = mount(FleetVehicleForm, { props: { formId: 'f', vehicle: fleetVehicle(1), error } })

    expect(wrapper.text()).toContain('El campo rendimiento esperado debe ser mayor que 0.')
    expect(wrapper.findAll('input')[1]!.classes()).toContain('is-invalid')
  })
})
