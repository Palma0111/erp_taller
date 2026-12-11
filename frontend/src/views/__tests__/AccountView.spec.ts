import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { signInAs } from '@/composables/__tests__/session'
import { useToast } from '@/composables/useToast'
import { ApiError } from '@/services/apiError'
import { changePassword } from '@/services/auth'
import AccountView from '../AccountView.vue'

vi.mock('@/services/auth', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/services/auth')>()),
  changePassword: vi.fn(),
}))

const changeMock = vi.mocked(changePassword)

async function fill(wrapper: ReturnType<typeof mount>, current: string, password: string, confirmation: string) {
  const [currentInput, passwordInput, confirmationInput] = wrapper.findAll('input[type="password"]')
  await currentInput!.setValue(current)
  await passwordInput!.setValue(password)
  await confirmationInput!.setValue(confirmation)
  await wrapper.get('form').trigger('submit')
  await flushPromises()
}

describe('AccountView', () => {
  beforeEach(async () => {
    vi.clearAllMocks()
    const toast = useToast()
    for (const { id } of toast.toasts.value) toast.dismiss(id)
    await signInAs('mechanic')
  })

  it('muestra el nombre, el correo y el rol de la sesión', () => {
    const wrapper = mount(AccountView)

    expect(wrapper.text()).toContain('Ana Gómez')
    expect(wrapper.text()).toContain('ana@taller.test')
    expect(wrapper.text()).toContain('Mecánico')
  })

  it('cambia la contraseña, vacía el formulario y avisa', async () => {
    changeMock.mockResolvedValue()
    const wrapper = mount(AccountView)

    await fill(wrapper, 'clave-actual-1', 'clave-nueva-1', 'clave-nueva-1')

    expect(changeMock).toHaveBeenCalledWith({
      current_password: 'clave-actual-1',
      password: 'clave-nueva-1',
      password_confirmation: 'clave-nueva-1',
    })
    for (const input of wrapper.findAll('input[type="password"]')) {
      expect((input.element as HTMLInputElement).value).toBe('')
    }
    expect(useToast().toasts.value.map((toast) => toast.message)).toContain(
      'Contraseña cambiada. Se cerraron tus sesiones en otros equipos.',
    )
  })

  it('muestra el error de la API junto a su campo y conserva lo escrito', async () => {
    changeMock.mockRejectedValue(
      new ApiError(422, 'VALIDATION_ERROR', 'Los datos no son válidos.', [
        { field: 'current_password', message: 'La contraseña actual no es correcta.' },
      ]),
    )
    const wrapper = mount(AccountView)

    await fill(wrapper, 'equivocada', 'clave-nueva-1', 'clave-nueva-1')

    expect(wrapper.text()).toContain('La contraseña actual no es correcta.')
    expect((wrapper.findAll('input[type="password"]')[1]!.element as HTMLInputElement).value).toBe(
      'clave-nueva-1',
    )
    expect(useToast().toasts.value).toHaveLength(0)
  })
})
