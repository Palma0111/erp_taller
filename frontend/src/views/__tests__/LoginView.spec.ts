import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import type { User } from '@/types/auth'

vi.mock('@/services/auth', () => ({
  getCsrfCookie: vi.fn(),
  login: vi.fn(),
  logout: vi.fn(),
  getCurrentUser: vi.fn(),
}))

// role, role_label y permissions completan el usuario que devuelve me (Issue #55).
const ana: User = {
  id: 1,
  name: 'Ana Gómez',
  email: 'ana@taller.test',
  role: 'admin',
  role_label: 'Administrador',
  permissions: [],
}
const Empty = { render: () => null }

// La sesión vive a nivel de módulo: cada prueba carga módulos nuevos.
async function setup(url = '/login') {
  vi.resetModules()
  const service = vi.mocked(await import('@/services/auth'))
  const { ApiError } = await import('@/services/apiError')
  const { useAuth } = await import('@/composables/useAuth')
  const { default: LoginView } = await import('../LoginView.vue')

  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', redirect: '/clientes' },
      { path: '/clientes', name: 'clients', component: Empty },
      { path: '/clientes/:id', name: 'client-detail', component: Empty },
      { path: '/login', name: 'login', component: LoginView, meta: { public: true } },
    ],
  })
  await router.push(url)
  await router.isReady()

  return { service, ApiError, auth: useAuth(), router, LoginView }
}

function mountLogin(context: Awaited<ReturnType<typeof setup>>): VueWrapper {
  return mount(context.LoginView, { global: { plugins: [context.router] } })
}

async function fill(wrapper: VueWrapper, email: string, password: string) {
  await wrapper.get('input[type="email"]').setValue(email)
  await wrapper.get('input[type="password"]').setValue(password)
  await wrapper.get('form').trigger('submit')
  await flushPromises()
}

describe('LoginView', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('inicia sesión y vuelve a la ruta pedida', async () => {
    const context = await setup('/login?redirect=/clientes/3')
    context.service.login.mockResolvedValue(ana)
    const wrapper = mountLogin(context)

    await fill(wrapper, '  ana@taller.test ', 'clave-segura-1')

    expect(context.service.getCsrfCookie).toHaveBeenCalled()
    expect(context.service.login).toHaveBeenCalledWith({
      email: 'ana@taller.test',
      password: 'clave-segura-1',
    })
    expect(context.router.currentRoute.value.fullPath).toBe('/clientes/3')
  })

  it('sin ruta pedida, entra a Clientes', async () => {
    const context = await setup('/login')
    context.service.login.mockResolvedValue(ana)
    const wrapper = mountLogin(context)

    await fill(wrapper, 'ana@taller.test', 'clave-segura-1')

    expect(context.router.currentRoute.value.fullPath).toBe('/clientes')
  })

  it('muestra en español que las credenciales no coinciden y borra la contraseña', async () => {
    const context = await setup()
    context.service.login.mockRejectedValue(
      new context.ApiError(422, 'INVALID_CREDENTIALS', 'El correo o la contraseña no son correctos.'),
    )
    const wrapper = mountLogin(context)

    await fill(wrapper, 'ana@taller.test', 'mala-clave')

    expect(wrapper.get('[role="alert"]').text()).toContain(
      'El correo o la contraseña no son correctos.',
    )
    expect((wrapper.get('input[type="password"]').element as HTMLInputElement).value).toBe('')
    expect((wrapper.get('input[type="email"]').element as HTMLInputElement).value).toBe(
      'ana@taller.test',
    )
    expect(context.router.currentRoute.value.name).toBe('login')
  })

  it('muestra cada error de validación junto a su campo', async () => {
    const context = await setup()
    context.service.login.mockRejectedValue(
      new context.ApiError(422, 'VALIDATION_ERROR', 'Los datos enviados no son válidos.', [
        { field: 'email', message: 'El campo correo electrónico es obligatorio.' },
      ]),
    )
    const wrapper = mountLogin(context)

    await fill(wrapper, '', 'clave')

    const email = wrapper.get('input[type="email"]')
    expect(email.attributes('aria-invalid')).toBe('true')
    const errorId = email.attributes('aria-describedby')
    expect(wrapper.get(`[id="${errorId}"]`).text()).toBe(
      'El campo correo electrónico es obligatorio.',
    )
  })

  it('avisa que la sesión expiró cuando se llega por un 401', async () => {
    const context = await setup('/login?redirect=/clientes')
    context.auth.expireSession()
    const wrapper = mountLogin(context)

    expect(wrapper.get('[role="status"]').text()).toContain('Tu sesión expiró.')
  })

  it('no muestra el aviso de sesión expirada al entrar normalmente', async () => {
    const context = await setup()
    const wrapper = mountLogin(context)

    expect(wrapper.find('[role="status"]').exists()).toBe(false)
  })
})
