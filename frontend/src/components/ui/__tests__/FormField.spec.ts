import { mount } from '@vue/test-utils'
import { h } from 'vue'
import { describe, expect, it } from 'vitest'
import FormField from '../FormField.vue'

interface FieldSlotProps {
  id: string
  invalid: boolean
  describedBy: string | undefined
}

// El input usa las props del slot igual que los formularios reales.
const inputSlot = (field: FieldSlotProps) =>
  h('input', {
    id: field.id,
    'aria-invalid': field.invalid,
    'aria-describedby': field.describedBy,
  })

function mountField(props: { label: string; error?: string; hint?: string; required?: boolean }) {
  return mount(FormField, { props, slots: { default: inputSlot } })
}

describe('FormField', () => {
  it('enlaza la etiqueta con el input', () => {
    const wrapper = mountField({ label: 'Nombre' })
    const input = wrapper.get('input')

    expect(wrapper.get('label').attributes('for')).toBe(input.attributes('id'))
    expect(wrapper.get('label').text()).toBe('Nombre')
  })

  it('describe el input con la ayuda y el error', () => {
    const wrapper = mountField({
      label: 'Teléfono',
      hint: 'Solo dígitos.',
      error: 'El campo teléfono es obligatorio.',
    })
    const input = wrapper.get('input')
    const describedBy = input.attributes('aria-describedby')?.split(' ') ?? []

    expect(describedBy).toHaveLength(2)
    expect(wrapper.get(`[id="${describedBy[0]}"]`).text()).toBe('Solo dígitos.')
    expect(wrapper.get(`[id="${describedBy[1]}"]`).text()).toBe(
      'El campo teléfono es obligatorio.',
    )
    expect(input.attributes('aria-invalid')).toBe('true')
  })

  it('no marca el input como inválido ni lo describe si no hay ayuda ni error', () => {
    const wrapper = mountField({ label: 'Correo' })
    const input = wrapper.get('input')

    expect(input.attributes('aria-describedby')).toBeUndefined()
    expect(input.attributes('aria-invalid')).toBe('false')
    expect(wrapper.find('.invalid-feedback').exists()).toBe(false)
  })

  it('muestra el asterisco de obligatorio oculto para lectores de pantalla', () => {
    const required = mountField({ label: 'Nombre', required: true })
    const optional = mountField({ label: 'Notas' })

    expect(required.get('.form-required').attributes('aria-hidden')).toBe('true')
    expect(optional.find('.form-required').exists()).toBe(false)
  })
})
