import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { ApiError } from '@/services/apiError'
import type { ManagedUser, RoleOption } from '@/types/user'
import UserForm from '../UserForm.vue'

const roles: RoleOption[] = [
  { value: 'admin', label: 'Administrador', description: 'Todo el sistema.' },
  { value: 'mechanic', label: 'Mecánico', description: 'Diagnostica las órdenes y las inicia y termina.' },
]

const beto: ManagedUser = {
  id: 8,
  name: 'Beto Mecánico',
  email: 'beto@taller.test',
  role: 'mechanic',
  role_label: 'Mecánico',
  is_active: true,
  is_root: false,
  created_at: '2026-12-11T15:00:00+00:00',
  updated_at: '2026-12-11T15:00:00+00:00',
}

describe('UserForm', () => {
  it('muestra cada rol con lo que hace', () => {
    const wrapper = mount(UserForm, { props: { formId: 'f', roles } })

    expect(wrapper.text()).toContain('Mecánico')
    expect(wrapper.text()).toContain('Diagnostica las órdenes y las inicia y termina.')
  })

  it('al crear pide la contraseña y la emite con su confirmación', async () => {
    const wrapper = mount(UserForm, { props: { formId: 'f', roles } })

    const [name, email, password, confirmation] = wrapper.findAll(
      'input[type="text"], input[type="email"], input[type="password"]',
    )
    await name!.setValue(' Ana Recepción ')
    await email!.setValue(' ana@taller.test ')
    await wrapper.get('input[value="admin"]').setValue(true)
    await password!.setValue('clave-segura-1')
    await confirmation!.setValue('clave-segura-1')
    await wrapper.get('form').trigger('submit')

    expect(wrapper.emitted('submit')![0]).toEqual([
      {
        name: 'Ana Recepción',
        email: 'ana@taller.test',
        role: 'admin',
        password: 'clave-segura-1',
        password_confirmation: 'clave-segura-1',
      },
    ])
  })

  it('al editar parte de los datos actuales y no pide contraseña', async () => {
    const wrapper = mount(UserForm, { props: { formId: 'f', roles, user: beto } })

    expect(wrapper.find('input[type="password"]').exists()).toBe(false)
    expect((wrapper.get('input[value="mechanic"]').element as HTMLInputElement).checked).toBe(true)

    await wrapper.get('form').trigger('submit')

    expect(wrapper.emitted('submit')![0]).toEqual([
      { name: 'Beto Mecánico', email: 'beto@taller.test', role: 'mechanic' },
    ])
  })

  it('con el rol bloqueado no deja cambiarlo y lo explica', () => {
    const wrapper = mount(UserForm, { props: { formId: 'f', roles, user: beto, roleLocked: true } })

    for (const radio of wrapper.findAll('input[type="radio"]')) {
      expect(radio.attributes('disabled')).toBeDefined()
    }
    expect(wrapper.text()).toContain('Tu propio rol no se puede cambiar.')
  })

  it('un correo repetido se muestra junto a su campo', () => {
    const error = new ApiError(409, 'USER_EMAIL_TAKEN', 'Ya existe un usuario con ese correo.', [
      { field: 'email', message: 'Ya existe un usuario con ese correo.' },
    ])
    const wrapper = mount(UserForm, { props: { formId: 'f', roles, error } })

    const email = wrapper.get('input[type="email"]')
    expect(email.classes()).toContain('is-invalid')
    expect(wrapper.text()).toContain('Ya existe un usuario con ese correo.')
  })
})
