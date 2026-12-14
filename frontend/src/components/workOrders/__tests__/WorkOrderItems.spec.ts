import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { useToast } from '@/composables/useToast'
import { ApiError } from '@/services/apiError'
import { addWorkOrderItem, removeWorkOrderItem, updateWorkOrderItem } from '@/services/workOrders'
import type { WorkOrder } from '@/types/workOrder'
import WorkOrderItems from '../WorkOrderItems.vue'
import { workOrder, workOrderItem } from './fixtures'
import { signInAs } from '@/composables/__tests__/session'

vi.mock('@/services/workOrders', () => ({
  addWorkOrderItem: vi.fn(),
  updateWorkOrderItem: vi.fn(),
  removeWorkOrderItem: vi.fn(),
}))

const addMock = vi.mocked(addWorkOrderItem)
const updateMock = vi.mocked(updateWorkOrderItem)
const removeMock = vi.mocked(removeWorkOrderItem)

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

const LABOR = workOrderItem(1)
const PART = workOrderItem(2, {
  type: 'part',
  type_label: 'Repuesto',
  description: 'Pastillas delanteras',
  quantity: '3.00',
  unit_price: '24.99',
  subtotal: '74.97',
})

function orderWith(overrides: Partial<WorkOrder> = {}): WorkOrder {
  return workOrder(12, { items: [LABOR, PART], total: '1574.97', ...overrides })
}

function setup(order: WorkOrder = orderWith()) {
  return mount(WorkOrderItems, {
    props: { order },
    global: { stubs: { AppModal: AppModalStub } },
  })
}

function button(wrapper: ReturnType<typeof setup>, text: string) {
  return wrapper.findAll('button').find((candidate) => candidate.text() === text)
}

function toastMessages(): string[] {
  return useToast().toasts.value.map((toast) => toast.message)
}

// Las acciones solo se muestran con sesión y permiso: se entra como administrador.
beforeEach(() => signInAs('admin'))

describe('WorkOrderItems', () => {
  beforeEach(() => {
    addMock.mockReset()
    updateMock.mockReset()
    removeMock.mockReset()
  })

  it('muestra cada línea con su subtotal y el total que da la API', () => {
    const wrapper = setup()
    const rows = wrapper
      .findAll('tbody tr')
      .map((row) => row.findAll('td').slice(0, 5).map((cell) => cell.text().replace(/\s+/g, ' ')))

    expect(rows).toEqual([
      ['Mano de obra', 'Cambio de pastillas Mano de obra · 1.5 × $1,000.00', '1.5', '$1,000.00', '$1,500.00'],
      ['Repuesto', 'Pastillas delanteras Repuesto · 3 × $24.99', '3', '$24.99', '$74.97'],
    ])
    expect(wrapper.get('[data-testid="order-total"]').text()).toBe('$1,574.97')
  })

  it('agrega una línea y entrega la orden que devuelve la API', async () => {
    const updated = orderWith({ total: '1599.96' })
    addMock.mockResolvedValue(updated)
    const wrapper = setup()

    await button(wrapper, 'Agregar línea')!.trigger('click')
    const modal = wrapper.get('[data-title="Agregar línea"]')
    const [description, , unitPrice] = modal.findAll('input[type="text"]')
    await description!.setValue('Líquido de frenos')
    await unitPrice!.setValue('24.99')
    await modal.get('form').trigger('submit')
    await flushPromises()

    expect(addMock).toHaveBeenCalledWith(12, {
      type: 'labor',
      description: 'Líquido de frenos',
      quantity: '1',
      unit_price: '24.99',
    })
    expect(wrapper.emitted('changed')).toEqual([[updated]])
    expect(wrapper.find('[data-title="Agregar línea"]').exists()).toBe(false)
    expect(toastMessages()).toContain('Línea agregada.')
  })

  it('edita una línea con sus valores actuales', async () => {
    updateMock.mockResolvedValue(orderWith())
    const wrapper = setup()

    await wrapper.get('button[aria-label="Editar Pastillas delanteras"]').trigger('click')
    const modal = wrapper.get('[data-title="Editar línea"]')
    await modal.findAll('input[type="text"]')[1]!.setValue('4')
    await modal.get('form').trigger('submit')
    await flushPromises()

    expect(updateMock).toHaveBeenCalledWith(12, 2, {
      type: 'part',
      description: 'Pastillas delanteras',
      quantity: '4',
      unit_price: '24.99',
    })
    expect(toastMessages()).toContain('Línea actualizada.')
  })

  it('elimina una línea después de confirmar', async () => {
    const updated = orderWith({ items: [LABOR], total: '1500.00' })
    removeMock.mockResolvedValue(updated)
    const wrapper = setup()

    await wrapper.get('button[aria-label="Eliminar Pastillas delanteras"]').trigger('click')
    const dialog = wrapper.get('[data-title="Eliminar línea"]')
    expect(dialog.text().replace(/\s+/g, ' ')).toContain('Se restarán $74.97 del total.')
    expect(removeMock).not.toHaveBeenCalled()

    await dialog.findAll('button').find((candidate) => candidate.text() === 'Eliminar')!.trigger('click')
    await flushPromises()

    expect(removeMock).toHaveBeenCalledWith(12, 2)
    expect(wrapper.emitted('changed')).toEqual([[updated]])
    expect(toastMessages()).toContain('Línea eliminada.')
  })

  it('si la orden ya no admite líneas, muestra el 409 y pide recargarla', async () => {
    const message = 'La orden está terminada: sus líneas solo se cambian mientras está recibida o en proceso.'
    addMock.mockRejectedValue(new ApiError(409, 'WORK_ORDER_ITEMS_LOCKED', message))
    const wrapper = setup()

    await button(wrapper, 'Agregar línea')!.trigger('click')
    const modal = wrapper.get('[data-title="Agregar línea"]')
    await modal.get('form').trigger('submit')
    await flushPromises()

    expect(modal.get('[role="alert"]').text()).toBe(message)
    expect(wrapper.emitted('stale')).toHaveLength(1)
    expect(wrapper.emitted('changed')).toBeUndefined()
  })

  it('una orden que no admite líneas queda en solo lectura', () => {
    const wrapper = setup(orderWith({ status: 'completed', items_editable: false }))

    expect(button(wrapper, 'Agregar línea')).toBeUndefined()
    expect(wrapper.find('button[aria-label^="Editar"]').exists()).toBe(false)
    expect(wrapper.find('button[aria-label^="Eliminar"]').exists()).toBe(false)
    expect(wrapper.text()).toContain('Solo lectura')
    expect(wrapper.get('[data-testid="order-total"]').text()).toBe('$1,574.97')
  })

  it('distingue «sin líneas todavía» de «orden cerrada sin líneas»', () => {
    expect(setup(orderWith({ items: [], total: '0.00' })).text()).toContain('Aún no hay líneas.')
    expect(
      setup(orderWith({ items: [], total: '0.00', status: 'cancelled', items_editable: false })).text(),
    ).toContain('Esta orden no tiene líneas.')
  })
})
