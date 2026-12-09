import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { ApiError } from '@/services/apiError'
import FormErrorAlert from '../FormErrorAlert.vue'

const FIELDS = ['mileage_in', 'reported_issue'] as const

function setup(error: ApiError | null) {
  return mount(FormErrorAlert, { props: { error, fields: FIELDS } })
}

describe('FormErrorAlert', () => {
  it('no se muestra sin error', () => {
    expect(setup(null).find('[role="alert"]').exists()).toBe(false)
  })

  it('muestra el mensaje general de un error sin campos', () => {
    const wrapper = setup(new ApiError(409, 'VEHICLE_HAS_OPEN_WORK_ORDER', 'Ya tiene una orden abierta.'))

    expect(wrapper.get('[role="alert"]').text()).toBe('Ya tiene una orden abierta.')
  })

  it('lista los errores de campos que el formulario no muestra', () => {
    const wrapper = setup(
      new ApiError(422, 'VALIDATION_ERROR', 'Los datos enviados no son válidos.', [
        { field: 'reported_issue', message: 'La falla es obligatoria.' },
        { field: 'vehicle_id', message: 'El vehículo no existe.' },
      ]),
    )

    expect(wrapper.text()).toContain('Los datos enviados no son válidos.')
    expect(wrapper.findAll('li').map((item) => item.text())).toEqual(['El vehículo no existe.'])
  })

  it('no repite el mensaje que ya se ve junto a su campo', () => {
    const message = 'El kilometraje de entrada no puede ser menor que el registrado en el vehículo (80,000 km).'
    const wrapper = setup(
      new ApiError(422, 'MILEAGE_BELOW_VEHICLE', message, [{ field: 'mileage_in', message }]),
    )

    expect(wrapper.get('[role="alert"]').text()).toBe('Revisa los campos marcados.')
  })

  it('sí lo muestra si el campo no está en el formulario', () => {
    const message = 'El cliente no existe.'
    const wrapper = setup(new ApiError(422, 'CLIENT_NOT_FOUND', message, [{ field: 'client_id', message }]))

    expect(wrapper.text()).toContain(message)
  })
})
