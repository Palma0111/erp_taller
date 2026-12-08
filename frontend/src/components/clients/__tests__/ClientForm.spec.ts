import { mount, type VueWrapper } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { ApiError } from '@/services/apiError'
import type { Client, ClientPayload } from '@/types/client'
import ClientForm from '../ClientForm.vue'

const client: Client = {
  id: 3,
  name: 'Lucía Pereira',
  phone: '+50374873341',
  email: 'lucia@example.com',
  address: null,
  notes: 'Prefiere contacto por WhatsApp.',
  created_at: '2026-12-08T15:10:36+00:00',
  updated_at: '2026-12-08T15:10:36+00:00',
}

/** Busca el input o textarea por el texto de su etiqueta, como lo haría una persona. */
function field(wrapper: VueWrapper, label: string) {
  const labelElement = wrapper.findAll('label').find((item) => item.text().startsWith(label))
  if (!labelElement) throw new Error(`No hay campo con la etiqueta "${label}"`)
  return wrapper.get(`[id="${labelElement.attributes('for')}"]`)
}

function submitted(wrapper: VueWrapper): ClientPayload | undefined {
  return wrapper.emitted<[ClientPayload]>('submit')?.at(-1)?.[0]
}

describe('ClientForm', () => {
  it('emite los datos recortados y los opcionales vacíos como null', async () => {
    const wrapper = mount(ClientForm, { props: { formId: 'client-form' } })

    await field(wrapper, 'Nombre').setValue('  Ana Gómez  ')
    await field(wrapper, 'Teléfono').setValue(' +50370000001 ')
    await field(wrapper, 'Correo electrónico').setValue('   ')
    await wrapper.get('form').trigger('submit')

    expect(submitted(wrapper)).toEqual({
      name: 'Ana Gómez',
      phone: '+50370000001',
      email: null,
      address: null,
      notes: null,
    })
  })

  it('empieza con los datos del cliente que se edita', async () => {
    const wrapper = mount(ClientForm, { props: { formId: 'client-form', client } })

    expect((field(wrapper, 'Nombre').element as HTMLInputElement).value).toBe('Lucía Pereira')
    expect((field(wrapper, 'Dirección').element as HTMLInputElement).value).toBe('')

    await wrapper.get('form').trigger('submit')

    expect(submitted(wrapper)).toEqual({
      name: 'Lucía Pereira',
      phone: '+50374873341',
      email: 'lucia@example.com',
      address: null,
      notes: 'Prefiere contacto por WhatsApp.',
    })
  })

  it('usa el id recibido para que un botón externo pueda enviarlo', () => {
    const wrapper = mount(ClientForm, { props: { formId: 'client-form' } })

    expect(wrapper.get('form').attributes('id')).toBe('client-form')
  })

  it('muestra cada error de la API junto a su campo y el mensaje general arriba', () => {
    const error = new ApiError(422, 'VALIDATION_ERROR', 'Los datos enviados no son válidos.', [
      { field: 'name', message: 'El campo nombre es obligatorio.' },
      { field: 'phone', message: 'El teléfono solo puede contener dígitos y un signo + al inicio.' },
    ])
    const wrapper = mount(ClientForm, { props: { formId: 'client-form', error } })

    expect(wrapper.get('[role="alert"]').text()).toContain('Los datos enviados no son válidos.')

    const name = field(wrapper, 'Nombre')
    expect(name.classes()).toContain('is-invalid')
    expect(name.attributes('aria-invalid')).toBe('true')

    const phoneErrorId = field(wrapper, 'Teléfono').attributes('aria-describedby')?.split(' ').at(-1)
    expect(wrapper.get(`[id="${phoneErrorId}"]`).text()).toBe(
      'El teléfono solo puede contener dígitos y un signo + al inicio.',
    )

    expect(field(wrapper, 'Correo electrónico').attributes('aria-invalid')).toBe('false')
  })

  it('lista en la alerta los errores de campos que el formulario no muestra', () => {
    const error = new ApiError(422, 'VALIDATION_ERROR', 'Los datos enviados no son válidos.', [
      { field: 'unexpected', message: 'Un campo que el formulario no tiene.' },
    ])
    const wrapper = mount(ClientForm, { props: { formId: 'client-form', error } })

    expect(wrapper.get('[role="alert"]').text()).toContain('Un campo que el formulario no tiene.')
  })

  it('no muestra alerta si no hay error', () => {
    const wrapper = mount(ClientForm, { props: { formId: 'client-form' } })

    expect(wrapper.find('[role="alert"]').exists()).toBe(false)
  })
})
