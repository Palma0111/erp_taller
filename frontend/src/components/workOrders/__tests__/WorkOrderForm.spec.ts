import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { ApiError } from '@/services/apiError'
import WorkOrderForm from '../WorkOrderForm.vue'

const VEHICLE = { id: 7, mileage: 80_000 }

function setup(error: ApiError | null = null, vehicle: { id: number; mileage: number | null } = VEHICLE) {
  return mount(WorkOrderForm, { props: { formId: 'work-order-form', vehicle, error } })
}

function inputs(wrapper: ReturnType<typeof setup>) {
  return {
    mileage: wrapper.get('input[type="number"]'),
    promised: wrapper.get('input[type="datetime-local"]'),
    issue: wrapper.get('textarea'),
  }
}

describe('WorkOrderForm', () => {
  it('empieza con el último kilometraje conocido y lo muestra como mínimo', () => {
    const wrapper = setup()
    const { mileage } = inputs(wrapper)

    expect((mileage.element as HTMLInputElement).value).toBe('80000')
    expect(mileage.attributes('min')).toBe('80000')
    expect(wrapper.text()).toContain('Último registrado: 80,000 km')
    expect(wrapper.text()).toContain('Lo que cuenta el conductor')
  })

  it('sin kilometraje conocido empieza vacío y lo avisa', () => {
    const wrapper = setup(null, { id: 7, mileage: null })
    const { mileage } = inputs(wrapper)

    expect((mileage.element as HTMLInputElement).value).toBe('')
    expect(mileage.attributes('min')).toBe('0')
    expect(wrapper.text()).toContain('todavía no tiene kilometraje registrado')
  })

  it('emite los datos con la fecha prometida en ISO (UTC)', async () => {
    const wrapper = setup()
    const { mileage, promised, issue } = inputs(wrapper)

    await mileage.setValue('80350')
    // Las 17:00 en El Salvador (las pruebas corren en UTC-6) son las 23:00 UTC.
    await promised.setValue('2026-12-12T17:00')
    await issue.setValue('  Ruido al frenar.  ')
    await wrapper.get('form').trigger('submit')

    expect(wrapper.emitted('submit')).toEqual([
      [
        {
          fleet_vehicle_id: 7,
          mileage_in: 80_350,
          reported_issue: 'Ruido al frenar.',
          promised_at: '2026-12-12T23:00:00.000Z',
        },
      ],
    ])
  })

  it('sin fecha ni kilometraje envía null para que responda la API', async () => {
    const wrapper = setup()
    const { mileage } = inputs(wrapper)

    await mileage.setValue('')
    await wrapper.get('form').trigger('submit')

    expect(wrapper.emitted('submit')?.[0]?.[0]).toMatchObject({ mileage_in: null, promised_at: null })
  })

  it('no permite elegir una fecha prometida anterior a hoy', () => {
    const { promised } = inputs(setup())

    expect(promised.attributes('min')).toMatch(/^\d{4}-\d{2}-\d{2}T00:00$/)
  })

  it('muestra los errores de cada campo junto a su input', () => {
    const error = new ApiError(422, 'VALIDATION_ERROR', 'Los datos enviados no son válidos.', [
      { field: 'reported_issue', message: 'El campo falla reportada es obligatorio.' },
      { field: 'mileage_in', message: 'El campo kilometraje de entrada no puede ser menor que 0.' },
    ])
    const wrapper = setup(error)
    const { mileage, issue } = inputs(wrapper)

    expect(wrapper.text()).toContain('El campo falla reportada es obligatorio.')
    expect(issue.classes()).toContain('is-invalid')
    expect(mileage.classes()).toContain('is-invalid')
  })

  it('muestra en español el 409 de una orden ya abierta', () => {
    const message = 'El vehículo ya tiene una orden abierta: OT-000012. Termínala o cancélala antes de abrir otra.'
    const wrapper = setup(new ApiError(409, 'VEHICLE_HAS_OPEN_WORK_ORDER', message))

    expect(wrapper.get('[role="alert"]').text()).toBe(message)
  })
})
