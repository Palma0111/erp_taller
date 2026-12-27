import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'
import { signInAs } from '@/composables/__tests__/session'
import { useToast } from '@/composables/useToast'
import { ApiError } from '@/services/apiError'
import { createUser, listRoles, listUsers, setUserPassword, updateUser } from '@/services/users'
import type { Paginated } from '@/types/api'
import type { ManagedUser } from '@/types/user'
import UsersView from '../UsersView.vue'

vi.mock('@/services/users', () => ({
  listUsers: vi.fn(),
  listRoles: vi.fn(),
  createUser: vi.fn(),
  updateUser: vi.fn(),
  setUserPassword: vi.fn(),
}))

const listMock = vi.mocked(listUsers)
const createMock = vi.mocked(createUser)
const updateMock = vi.mocked(updateUser)
const passwordMock = vi.mocked(setUserPassword)

// jsdom no implementa <dialog>.showModal(): los modales y la confirmación
// muestran su contenido y su pie mientras están abiertos.
const AppModalStub = defineComponent({
  props: { open: Boolean, title: String },
  setup(props, { slots }) {
    return () =>
      props.open
        ? h('div', { class: 'modal-stub', 'data-title': props.title }, [slots.default?.(), slots.footer?.()])
        : null
  },
})

const ConfirmDialogStub = defineComponent({
  props: { open: Boolean, title: String, error: String, confirmLabel: String },
  emits: ['confirm', 'close'],
  setup(props, { slots, emit }) {
    return () =>
      props.open
        ? h('div', { class: 'confirm-stub', 'data-title': props.title }, [
            slots.default?.(),
            props.error ? h('p', { class: 'confirm-error' }, props.error) : null,
            h('button', { class: 'confirm-ok', onClick: () => emit('confirm') }, props.confirmLabel),
          ])
        : null
  },
})

function user(id: number, name: string, overrides: Partial<ManagedUser> = {}): ManagedUser {
  return {
    id,
    name,
    email: `${name.split(' ')[0]!.toLowerCase()}@taller.test`,
    role: 'mechanic',
    role_label: 'Mecánico',
    is_active: true,
    is_root: false,
    created_at: '2026-12-11T15:00:00+00:00',
    updated_at: '2026-12-11T15:00:00+00:00',
    ...overrides,
  }
}

function page(data: ManagedUser[]): Paginated<ManagedUser> {
  return {
    data,
    meta: { current_page: 1, last_page: 1, per_page: 15, total: data.length, from: 1, to: data.length },
  }
}

// signInAs abre la sesión con el usuario 1: es «Ana Gómez», la propia cuenta.
const ana = user(1, 'Ana Gómez', { role: 'admin', role_label: 'Administrador' })
const beto = user(8, 'Beto Mecánico')
const carla = user(9, 'Carla Inventario', {
  role: 'inventory_manager',
  role_label: 'Encargado de inventario',
  is_active: false,
})

async function setup(url = '/configuracion/usuarios'): Promise<{ wrapper: ReturnType<typeof mount>; router: Router }> {
  const stub = { render: () => null }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/configuracion/usuarios', name: 'settings-users', component: UsersView },
      { path: '/mi-cuenta', name: 'account', component: stub },
    ],
  })
  await router.push(url)
  await router.isReady()
  const wrapper = mount(UsersView, {
    global: { plugins: [router], stubs: { AppModal: AppModalStub, ConfirmDialog: ConfirmDialogStub } },
  })
  await flushPromises()
  return { wrapper, router }
}

function rowOf(wrapper: ReturnType<typeof mount>, name: string) {
  return wrapper.findAll('tbody tr').find((row) => row.text().includes(name))!
}

function toastMessages(): string[] {
  return useToast().toasts.value.map((toast) => toast.message)
}

describe('UsersView', () => {
  beforeEach(async () => {
    vi.clearAllMocks()
    const toast = useToast()
    for (const { id } of toast.toasts.value) toast.dismiss(id)
    await signInAs('admin')
    vi.mocked(listRoles).mockResolvedValue([
      { value: 'admin', label: 'Administrador', description: 'Todo el sistema.' },
      { value: 'mechanic', label: 'Mecánico', description: 'Diagnostica las órdenes.' },
    ])
    listMock.mockResolvedValue(page([ana, beto, carla]))
  })

  it('lista nombre, correo, rol y estado', async () => {
    const { wrapper } = await setup()

    const row = rowOf(wrapper, 'Carla Inventario')
    expect(row.text()).toContain('carla@taller.test')
    expect(row.text()).toContain('Encargado de inventario')
    expect(row.text()).toContain('Desactivado')
    expect(rowOf(wrapper, 'Beto Mecánico').text()).toContain('Activo')
  })

  it('lee la búsqueda, el filtro y la página de la URL', async () => {
    await setup('/configuracion/usuarios?buscar=beto&desactivados=1&pagina=2')

    expect(listMock).toHaveBeenLastCalledWith({ page: 2, search: 'beto', includeInactive: true })
  })

  it('el filtro de desactivados vuelve a la primera página', async () => {
    const { wrapper, router } = await setup('/configuracion/usuarios?pagina=3')

    await wrapper.get('#filter-inactive-users').setValue(true)
    await flushPromises()

    expect(router.currentRoute.value.query).toEqual({ desactivados: '1' })
    expect(listMock).toHaveBeenLastCalledWith({ page: 1, search: '', includeInactive: true })
  })

  it('la propia cuenta no se desactiva y su contraseña se cambia en Mi cuenta', async () => {
    const { wrapper } = await setup()

    const own = rowOf(wrapper, 'Ana Gómez')
    expect(own.text()).toContain('Tú')
    expect(own.find('[aria-label^="Desactivar"]').exists()).toBe(false)
    expect(own.get('a[aria-label="Cambiar tu contraseña en Mi cuenta"]').attributes('href')).toBe(
      '/mi-cuenta',
    )
  })

  it('la cuenta root se ve, pero sin acciones', async () => {
    listMock.mockResolvedValue(page([ana, user(2, 'Soporte', { role: 'admin', role_label: 'Root', is_root: true })]))
    const { wrapper } = await setup()

    const row = rowOf(wrapper, 'Soporte')
    expect(row.text()).toContain('Root')
    expect(row.text()).toContain('Protegida')
    expect(row.findAll('button, a')).toHaveLength(0)
  })

  it('en la propia cuenta el rol está bloqueado', async () => {
    const { wrapper } = await setup()

    await rowOf(wrapper, 'Ana Gómez').get('[aria-label="Editar a Ana Gómez"]').trigger('click')

    expect(wrapper.text()).toContain('Tu propio rol no se puede cambiar.')
  })

  it('crea un usuario, avisa y recarga el listado', async () => {
    createMock.mockResolvedValue(user(10, 'Dora Recepción'))
    const { wrapper } = await setup()

    await wrapper.findAll('button').find((button) => button.text() === 'Nuevo usuario')!.trigger('click')
    const modal = wrapper.get('[data-title="Nuevo usuario"]')
    await modal.get('input[type="text"]').setValue('Dora Recepción')
    await modal.get('input[type="email"]').setValue('dora@taller.test')
    await modal.get('input[value="mechanic"]').setValue(true)
    const [password, confirmation] = modal.findAll('input[type="password"]')
    await password!.setValue('clave-segura-1')
    await confirmation!.setValue('clave-segura-1')
    await modal.get('form').trigger('submit')
    await flushPromises()

    expect(createMock).toHaveBeenCalledWith({
      name: 'Dora Recepción',
      email: 'dora@taller.test',
      role: 'mechanic',
      password: 'clave-segura-1',
      password_confirmation: 'clave-segura-1',
    })
    expect(wrapper.find('[data-title="Nuevo usuario"]').exists()).toBe(false)
    expect(toastMessages()).toContain('Usuario Dora Recepción creado.')
    expect(listMock).toHaveBeenCalledTimes(2)
  })

  it('crea un despachador de combustible con el rol que manda la API', async () => {
    vi.mocked(listRoles).mockResolvedValue([
      { value: 'admin', label: 'Administrador', description: 'Todo el sistema.' },
      {
        value: 'fuel_dispatcher',
        label: 'Despachador de combustible',
        description: 'Despacha combustible a los vehículos de la flota.',
      },
    ])
    createMock.mockResolvedValue(
      user(11, 'Eva Despacho', { role: 'fuel_dispatcher', role_label: 'Despachador de combustible' }),
    )
    const { wrapper } = await setup()

    await wrapper.findAll('button').find((button) => button.text() === 'Nuevo usuario')!.trigger('click')
    const modal = wrapper.get('[data-title="Nuevo usuario"]')
    expect(modal.text()).toContain('Despachador de combustible')
    expect(modal.text()).toContain('Despacha combustible a los vehículos de la flota.')
    await modal.get('input[type="text"]').setValue('Eva Despacho')
    await modal.get('input[type="email"]').setValue('eva@taller.test')
    await modal.get('input[value="fuel_dispatcher"]').setValue(true)
    const [password, confirmation] = modal.findAll('input[type="password"]')
    await password!.setValue('clave-segura-1')
    await confirmation!.setValue('clave-segura-1')
    await modal.get('form').trigger('submit')
    await flushPromises()

    expect(createMock).toHaveBeenCalledWith(expect.objectContaining({ role: 'fuel_dispatcher' }))
    expect(toastMessages()).toContain('Usuario Eva Despacho creado.')
  })

  it('editar conserva el estado del usuario', async () => {
    updateMock.mockResolvedValue(beto)
    const { wrapper } = await setup()

    await rowOf(wrapper, 'Beto Mecánico').get('[aria-label="Editar a Beto Mecánico"]').trigger('click')
    const modal = wrapper.get('[data-title="Editar usuario"]')
    await modal.get('input[type="text"]').setValue('Beto Pérez')
    await modal.get('form').trigger('submit')
    await flushPromises()

    expect(updateMock).toHaveBeenCalledWith(8, {
      name: 'Beto Pérez',
      email: 'beto@taller.test',
      role: 'mechanic',
      is_active: true,
    })
    expect(toastMessages()).toContain('Usuario actualizado.')
  })

  it('un correo repetido queda en el formulario, que sigue abierto', async () => {
    updateMock.mockRejectedValue(
      new ApiError(409, 'USER_EMAIL_TAKEN', 'Ya existe un usuario con el correo ana@taller.test.', [
        { field: 'email', message: 'Ya existe un usuario con el correo ana@taller.test.' },
      ]),
    )
    const { wrapper } = await setup()

    await rowOf(wrapper, 'Beto Mecánico').get('[aria-label="Editar a Beto Mecánico"]').trigger('click')
    await wrapper.get('[data-title="Editar usuario"] form').trigger('submit')
    await flushPromises()

    const modal = wrapper.get('[data-title="Editar usuario"]')
    expect(modal.get('input[type="email"]').classes()).toContain('is-invalid')
    expect(modal.text()).toContain('Ya existe un usuario con el correo ana@taller.test.')
  })

  it('desactivar pide confirmación y envía el usuario completo inactivo', async () => {
    updateMock.mockResolvedValue({ ...beto, is_active: false })
    const { wrapper } = await setup()

    await rowOf(wrapper, 'Beto Mecánico').get('[aria-label="Desactivar a Beto Mecánico"]').trigger('click')
    expect(updateMock).not.toHaveBeenCalled()
    expect(wrapper.get('.confirm-stub').text()).toContain('se cerrarán sus sesiones abiertas')

    await wrapper.get('.confirm-ok').trigger('click')
    await flushPromises()

    expect(updateMock).toHaveBeenCalledWith(8, {
      name: 'Beto Mecánico',
      email: 'beto@taller.test',
      role: 'mechanic',
      is_active: false,
    })
    expect(wrapper.find('.confirm-stub').exists()).toBe(false)
    expect(toastMessages()).toContain('Beto Mecánico quedó desactivado.')
  })

  it('si no puede quedarse sin administradores, lo dice en la confirmación', async () => {
    updateMock.mockRejectedValue(
      new ApiError(409, 'LAST_ADMIN', 'Debe quedar al menos un administrador activo.', [
        { field: 'is_active', message: 'Debe quedar al menos un administrador activo.' },
      ]),
    )
    const { wrapper } = await setup()

    await rowOf(wrapper, 'Beto Mecánico').get('[aria-label="Desactivar a Beto Mecánico"]').trigger('click')
    await wrapper.get('.confirm-ok').trigger('click')
    await flushPromises()

    expect(wrapper.get('.confirm-error').text()).toBe('Debe quedar al menos un administrador activo.')
  })

  it('reactivar no pide confirmación', async () => {
    updateMock.mockResolvedValue({ ...carla, is_active: true })
    const { wrapper } = await setup()

    await rowOf(wrapper, 'Carla Inventario').get('[aria-label="Reactivar a Carla Inventario"]').trigger('click')
    await flushPromises()

    expect(updateMock).toHaveBeenCalledWith(9, expect.objectContaining({ is_active: true }))
    expect(toastMessages()).toContain('Carla Inventario puede volver a entrar.')
  })

  it('asigna una contraseña y avisa que se cerraron sus sesiones', async () => {
    passwordMock.mockResolvedValue()
    const { wrapper } = await setup()

    await rowOf(wrapper, 'Beto Mecánico')
      .get('[aria-label="Asignar contraseña a Beto Mecánico"]')
      .trigger('click')
    const modal = wrapper.get('[data-title="Contraseña de Beto Mecánico"]')
    const [password, confirmation] = modal.findAll('input[type="password"]')
    await password!.setValue('clave-nueva-1')
    await confirmation!.setValue('clave-nueva-1')
    await modal.get('form').trigger('submit')
    await flushPromises()

    expect(passwordMock).toHaveBeenCalledWith(8, {
      password: 'clave-nueva-1',
      password_confirmation: 'clave-nueva-1',
    })
    expect(toastMessages()).toContain('Contraseña asignada a Beto Mecánico. Se cerraron sus sesiones.')
  })
})
