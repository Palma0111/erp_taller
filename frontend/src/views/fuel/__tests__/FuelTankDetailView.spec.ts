import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { fuelTank } from '@/components/fuel/__tests__/fixtures'
import { page } from '@/components/inventory/__tests__/fixtures'
import { signInAs } from '@/composables/__tests__/session'
import { ApiError } from '@/services/apiError'
import {
  adjustFuelStock,
  getFuelTank,
  listFuelMovements,
  registerFuelEntry,
  updateFuelTank,
} from '@/services/fuel'
import type { Role } from '@/types/auth'
import FuelTankDetailView from '../FuelTankDetailView.vue'

vi.mock('@/services/fuel', () => ({
  getFuelTank: vi.fn(),
  updateFuelTank: vi.fn(),
  registerFuelEntry: vi.fn(),
  adjustFuelStock: vi.fn(),
  listFuelMovements: vi.fn(),
}))

const getMock = vi.mocked(getFuelTank)
const updateMock = vi.mocked(updateFuelTank)
const entryMock = vi.mocked(registerFuelEntry)
const adjustMock = vi.mocked(adjustFuelStock)
const movementsMock = vi.mocked(listFuelMovements)

// jsdom no implementa <dialog>.showModal().
const AppModalStub = defineComponent({
  props: { open: Boolean, title: String },
  setup(props, { slots }) {
    return () => (props.open ? h('div', { class: 'modal-stub' }, [slots.default?.(), slots.footer?.()]) : null)
  },
})

async function mountAs(role: Role = 'admin') {
  await signInAs(role)
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/combustible/tanques', name: 'fuel-tanks', component: { render: () => null } }],
  })
  await router.push('/combustible/tanques')
  const wrapper = mount(FuelTankDetailView, {
    props: { id: 1 },
    global: { plugins: [router], stubs: { AppModal: AppModalStub } },
  })
  await flushPromises()
  return wrapper
}

type Wrapper = Awaited<ReturnType<typeof mountAs>>

function button(wrapper: Wrapper, text: string) {
  return wrapper.findAll('button').find((candidate) => candidate.text() === text)
}

async function submitDialog(wrapper: Wrapper, values: string[]) {
  const inputs = wrapper.findAll('.modal-stub input')
  for (const [index, value] of values.entries()) await inputs[index]!.setValue(value)
  await wrapper.get('.modal-stub form').trigger('submit')
  await flushPromises()
}

describe('FuelTankDetailView', () => {
  beforeEach(() => {
    vi.resetAllMocks()
    getMock.mockResolvedValue(fuelTank(1))
    movementsMock.mockResolvedValue(page([]))
  })

  it('muestra galones con 3 decimales y dinero con 4', async () => {
    const wrapper = await mountAs()

    expect(wrapper.get('[data-testid="tank-stock"]').text()).toBe('1,500.000')
    expect(wrapper.get('[data-testid="average-cost"]').text()).toBe('$3.8000')
    expect(wrapper.text()).toContain('$5,700.0000')
    expect(wrapper.get('[role="meter"]').attributes('aria-valuenow')).toBe('60')
  })

  it.each<[Role, boolean, boolean]>([
    ['admin', true, true],
    ['reception', false, false],
    ['mechanic', false, false],
    ['inventory_manager', true, false],
    ['fuel_dispatcher', true, false],
  ])('%s mueve existencias: %s; edita el tanque: %s', async (role, stock, manage) => {
    const wrapper = await mountAs(role)

    expect(button(wrapper, 'Registrar entrada') !== undefined).toBe(stock)
    expect(button(wrapper, 'Ajustar por medición') !== undefined).toBe(stock)
    expect(button(wrapper, 'Editar') !== undefined).toBe(manage)
  })

  it('un tanque desactivado lo explica y no ofrece mover existencias, pero sí editarlo', async () => {
    getMock.mockResolvedValue(fuelTank(1, { is_active: false }))

    const wrapper = await mountAs()

    expect(wrapper.text()).toContain('Este tanque está desactivado')
    expect(button(wrapper, 'Registrar entrada')).toBeUndefined()
    expect(button(wrapper, 'Ajustar por medición')).toBeUndefined()
    expect(button(wrapper, 'Editar')).toBeDefined()
  })

  it('registra una entrada, muestra la respuesta y recarga el historial', async () => {
    entryMock.mockResolvedValue(fuelTank(1, { stock: '2000.000', average_cost: '3.8750' }))
    const wrapper = await mountAs()

    await button(wrapper, 'Registrar entrada')!.trigger('click')
    await submitDialog(wrapper, ['500', '4.1'])

    expect(entryMock).toHaveBeenCalledWith(1, {
      gallons: '500',
      unit_cost: '4.1',
      supplier: null,
      invoice_number: null,
    })
    expect(wrapper.find('.modal-stub').exists()).toBe(false)
    expect(wrapper.get('[data-testid="tank-stock"]').text()).toBe('2,000.000')
    expect(wrapper.get('[data-testid="average-cost"]').text()).toBe('$3.8750')
    expect(movementsMock).toHaveBeenCalledTimes(2)
  })

  it('una entrada que no cabe deja la ventana abierta con el error', async () => {
    const message = 'No caben 5,000 galones en el tanque «Tanque diésel».'
    entryMock.mockRejectedValue(new ApiError(422, 'TANK_OVER_CAPACITY', message, [{ field: 'gallons', message }]))
    const wrapper = await mountAs()

    await button(wrapper, 'Registrar entrada')!.trigger('click')
    await submitDialog(wrapper, ['5000', '4.1'])

    expect(wrapper.get('.modal-stub').text()).toContain(message)
    expect(movementsMock).toHaveBeenCalledTimes(1)
  })

  it('ajusta por medición', async () => {
    adjustMock.mockResolvedValue(fuelTank(1, { stock: '1480.250' }))
    const wrapper = await mountAs('fuel_dispatcher')

    await button(wrapper, 'Ajustar por medición')!.trigger('click')
    await submitDialog(wrapper, ['1480.25', 'Medición'])

    expect(adjustMock).toHaveBeenCalledWith(1, { measured_stock: '1480.25', reason: 'Medición' })
    expect(wrapper.get('[data-testid="tank-stock"]').text()).toBe('1,480.250')
  })

  it('edita el tanque', async () => {
    updateMock.mockResolvedValue(fuelTank(1, { name: 'Tanque sur' }))
    const wrapper = await mountAs()

    await button(wrapper, 'Editar')!.trigger('click')
    await submitDialog(wrapper, ['Tanque sur'])

    expect(updateMock).toHaveBeenCalledWith(1, {
      name: 'Tanque sur',
      fuel_type: 'diesel',
      capacity: '2500.000',
      min_stock: '300.000',
      is_active: true,
    })
    expect(wrapper.get('h1').text()).toContain('Tanque sur')
  })

  it('muestra un tanque inexistente sin botón de reintentar', async () => {
    getMock.mockRejectedValue(new ApiError(404, 'FUEL_TANK_NOT_FOUND', 'Tanque de combustible no encontrado.'))

    const wrapper = await mountAs()

    expect(wrapper.text()).toContain('Tanque de combustible no encontrado.')
    expect(button(wrapper, 'Reintentar')).toBeUndefined()
  })
})
