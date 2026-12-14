import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { useToast } from '@/composables/useToast'
import { ApiError } from '@/services/apiError'
import { getWorkshopSettings, updateWorkshopSettings } from '@/services/settings'
import type { WorkshopSettings } from '@/types/settings'
import WorkshopSettingsView from '../WorkshopSettingsView.vue'

vi.mock('@/services/settings', () => ({
  getWorkshopSettings: vi.fn(),
  updateWorkshopSettings: vi.fn(),
}))

const getMock = vi.mocked(getWorkshopSettings)
const updateMock = vi.mocked(updateWorkshopSettings)

// jsdom no implementa <dialog>.showModal().
const AppModalStub = defineComponent({
  props: { open: Boolean, title: String },
  setup(props, { slots }) {
    return () =>
      props.open
        ? h('div', { class: 'modal-stub', 'data-title': props.title }, [slots.default?.(), slots.footer?.()])
        : null
  },
})

function settings(overrides: Partial<WorkshopSettings> = {}): WorkshopSettings {
  return {
    trade_name: 'Taller P&P',
    legal_name: 'Servicios Automotrices P&P, S.A. de C.V.',
    nit: '06141234561023',
    nrc: '1234567',
    economic_activity: 'Reparación mecánica de automotores',
    address: 'Calle El Progreso 123, San Salvador',
    phone: '+50322223333',
    email: 'contacto@tallerpp.test',
    configured: true,
    updated_at: '2026-12-11T15:00:00+00:00',
    updated_by: { id: 3, name: 'Admin' },
    ...overrides,
  }
}

const empty = settings({
  trade_name: null,
  legal_name: null,
  nit: null,
  nrc: null,
  economic_activity: null,
  address: null,
  phone: null,
  email: null,
  configured: false,
  updated_by: null,
})

async function setup() {
  const wrapper = mount(WorkshopSettingsView, { global: { stubs: { AppModal: AppModalStub } } })
  await flushPromises()
  return wrapper
}

function dataValue(wrapper: Awaited<ReturnType<typeof setup>>, label: string) {
  const term = wrapper.findAll('dt').find((dt) => dt.text() === label)
  return term?.element.nextElementSibling?.textContent?.trim()
}

function button(wrapper: Awaited<ReturnType<typeof setup>>, text: string) {
  return wrapper.findAll('button').find((candidate) => candidate.text() === text)!
}

describe('WorkshopSettingsView', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    const toast = useToast()
    for (const { id } of toast.toasts.value) toast.dismiss(id)
  })

  it('muestra los datos con el NIT y el NRC con formato, y quién los cambió', async () => {
    getMock.mockResolvedValue(settings())
    const wrapper = await setup()

    expect(dataValue(wrapper, 'Nombre comercial')).toBe('Taller P&P')
    expect(dataValue(wrapper, 'NIT')).toBe('0614-123456-102-3')
    expect(dataValue(wrapper, 'NRC')).toBe('123456-7')
    expect(wrapper.text()).toContain('Último cambio por Admin:')
    expect(wrapper.text()).not.toContain('..')
  })

  it('sin configurar, invita a llenar los datos', async () => {
    getMock.mockResolvedValue(empty)
    const wrapper = await setup()

    expect(wrapper.text()).toContain('Aún no has llenado los datos del taller.')
    expect(wrapper.find('dl').exists()).toBe(false)

    await button(wrapper, 'Llenar los datos').trigger('click')
    expect(wrapper.find('[data-title="Datos del taller"]').exists()).toBe(true)
  })

  it('edita con los valores actuales y envía todo el formulario, lo vacío como null', async () => {
    getMock.mockResolvedValue(settings())
    updateMock.mockResolvedValue(settings({ trade_name: 'Taller Nuevo', email: null }))
    const wrapper = await setup()

    await button(wrapper, 'Editar').trigger('click')
    const form = wrapper.get('form')
    const inputs = form.findAll('input')
    expect((inputs[2]!.element as HTMLInputElement).value).toBe('0614-123456-102-3')

    await inputs[0]!.setValue('  Taller Nuevo ')
    await inputs[7]!.setValue('')
    await form.trigger('submit')
    await flushPromises()

    expect(updateMock).toHaveBeenCalledWith({
      trade_name: 'Taller Nuevo',
      legal_name: 'Servicios Automotrices P&P, S.A. de C.V.',
      nit: '0614-123456-102-3',
      nrc: '123456-7',
      economic_activity: 'Reparación mecánica de automotores',
      address: 'Calle El Progreso 123, San Salvador',
      phone: '+50322223333',
      email: null,
    })
    expect(wrapper.find('[data-title="Datos del taller"]').exists()).toBe(false)
    expect(dataValue(wrapper, 'Nombre comercial')).toBe('Taller Nuevo')
    expect(useToast().toasts.value.map((toast) => toast.message)).toContain(
      'Datos del taller guardados.',
    )
  })

  it('un error de la API queda junto a su campo y la ventana sigue abierta', async () => {
    getMock.mockResolvedValue(settings())
    updateMock.mockRejectedValue(
      new ApiError(422, 'VALIDATION_ERROR', 'Los datos no son válidos.', [
        { field: 'nit', message: 'El NIT debe tener 14 dígitos, o 9 si es un DUI.' },
      ]),
    )
    const wrapper = await setup()

    await button(wrapper, 'Editar').trigger('click')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.find('[data-title="Datos del taller"]').exists()).toBe(true)
    expect(wrapper.text()).toContain('El NIT debe tener 14 dígitos, o 9 si es un DUI.')
  })
})
