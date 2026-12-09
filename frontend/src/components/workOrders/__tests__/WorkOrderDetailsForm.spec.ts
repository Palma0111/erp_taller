import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { ApiError } from '@/services/apiError'
import WorkOrderDetailsForm from '../WorkOrderDetailsForm.vue'

const ORDER = {
  reported_issue: 'Ruido al frenar.',
  diagnosis: 'Pastillas gastadas.',
  notes: null,
  // 23:00 UTC son las 17:00 en El Salvador (las pruebas corren en UTC-6).
  promised_at: '2026-12-12T23:00:00+00:00',
}

function setup(error: ApiError | null = null) {
  return mount(WorkOrderDetailsForm, { props: { formId: 'details-form', order: ORDER, error } })
}

describe('WorkOrderDetailsForm', () => {
  it('empieza con los datos de la orden y la fecha en hora local', () => {
    const wrapper = setup()
    const [issue, diagnosis, notes] = wrapper.findAll('textarea')

    expect((issue!.element as HTMLTextAreaElement).value).toBe('Ruido al frenar.')
    expect((diagnosis!.element as HTMLTextAreaElement).value).toBe('Pastillas gastadas.')
    expect((notes!.element as HTMLTextAreaElement).value).toBe('')
    expect((wrapper.get('input[type="datetime-local"]').element as HTMLInputElement).value).toBe(
      '2026-12-12T17:00',
    )
  })

  it('emite todos los campos; lo vacío va como null y la fecha en UTC', async () => {
    const wrapper = setup()
    const [, diagnosis, notes] = wrapper.findAll('textarea')

    await diagnosis!.setValue('   ')
    await notes!.setValue('  Cliente espera en sala.  ')
    await wrapper.get('input[type="datetime-local"]').setValue('2026-12-13T08:30')
    await wrapper.get('form').trigger('submit')

    expect(wrapper.emitted('submit')).toEqual([
      [
        {
          reported_issue: 'Ruido al frenar.',
          diagnosis: null,
          notes: 'Cliente espera en sala.',
          promised_at: '2026-12-13T14:30:00.000Z',
        },
      ],
    ])
  })

  it('permite quitar la fecha prometida', async () => {
    const wrapper = setup()

    await wrapper.get('input[type="datetime-local"]').setValue('')
    await wrapper.get('form').trigger('submit')

    expect(wrapper.emitted('submit')?.[0]?.[0]).toMatchObject({ promised_at: null })
  })

  it('no limita la fecha prometida a hoy: se pueden corregir órdenes viejas', () => {
    expect(setup().get('input[type="datetime-local"]').attributes('min')).toBeUndefined()
  })

  it('muestra los errores de cada campo y el 409 de una orden cerrada', () => {
    const fieldError = new ApiError(422, 'VALIDATION_ERROR', 'Los datos enviados no son válidos.', [
      { field: 'reported_issue', message: 'El campo falla reportada es obligatorio.' },
    ])
    const withField = setup(fieldError)
    expect(withField.text()).toContain('El campo falla reportada es obligatorio.')
    expect(withField.find('textarea').classes()).toContain('is-invalid')

    const closed = setup(new ApiError(409, 'WORK_ORDER_CLOSED', 'La orden está entregada y ya no se puede editar.'))
    expect(closed.get('[role="alert"]').text()).toBe('La orden está entregada y ya no se puede editar.')
  })
})
