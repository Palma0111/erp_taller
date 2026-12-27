import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { workOrder, workOrderItem } from '@/components/workOrders/__tests__/fixtures'
import { useToast } from '@/composables/useToast'
import { ApiError } from '@/services/apiError'
import { addWorkOrderItem, changeWorkOrderStatus, getWorkOrder, updateWorkOrder } from '@/services/workOrders'
import WorkOrderDetailView from '../WorkOrderDetailView.vue'
import { signInAs } from '@/composables/__tests__/session'

vi.mock('@/services/workOrders', () => ({
  getWorkOrder: vi.fn(),
  updateWorkOrder: vi.fn(),
  changeWorkOrderStatus: vi.fn(),
  addWorkOrderItem: vi.fn(),
  updateWorkOrderItem: vi.fn(),
  removeWorkOrderItem: vi.fn(),
}))

const getWorkOrderMock = vi.mocked(getWorkOrder)
const updateWorkOrderMock = vi.mocked(updateWorkOrder)
const changeStatusMock = vi.mocked(changeWorkOrderStatus)
const addItemMock = vi.mocked(addWorkOrderItem)

// jsdom no implementa <dialog>.showModal(): los modales se reemplazan por
// uno que muestra su contenido y su pie mientras están abiertos.
const AppModalStub = defineComponent({
  props: { open: Boolean, title: String },
  setup(props, { slots }) {
    return () =>
      props.open
        ? h('div', { class: 'modal-stub', 'data-title': props.title }, [slots.default?.(), slots.footer?.()])
        : null
  },
})

export async function mountDetail(id = 12) {
  const stub = { render: () => null }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/ordenes', name: 'work-orders', component: stub },
      { path: '/ordenes/:id', name: 'work-order-detail', component: WorkOrderDetailView },
      { path: '/flota/:id', name: 'fleet-vehicle-detail', component: stub },
    ],
  })
  await router.push(`/ordenes/${id}`)
  await router.isReady()

  const wrapper = mount(WorkOrderDetailView, {
    props: { id },
    global: { plugins: [router], stubs: { AppModal: AppModalStub } },
  })
  await flushPromises()
  return wrapper
}

/** Valor (<dd>) de un dato de la vista, buscado por su etiqueta (<dt>). */
function dataValue(wrapper: Awaited<ReturnType<typeof mountDetail>>, label: string): string | undefined {
  const term = wrapper.findAll('dt').find((dt) => dt.text() === label)
  return term?.element.nextElementSibling?.textContent?.replace(/\s+/g, ' ').trim()
}

function buttonByText(wrapper: Awaited<ReturnType<typeof mountDetail>>, text: string) {
  return wrapper.findAll('button').find((button) => button.text() === text)
}

// Las acciones solo se muestran con sesión y permiso: se entra como administrador.
beforeEach(() => signInAs('admin'))

describe('WorkOrderDetailView: datos', () => {
  beforeEach(() => {
    getWorkOrderMock.mockReset()
    updateWorkOrderMock.mockReset()
  })

  it('muestra folio, estado, vehículo, conductor, creador y fechas en hora local', async () => {
    getWorkOrderMock.mockResolvedValue(
      workOrder(12, {
        status: 'in_progress',
        diagnosis: 'Pastillas gastadas.',
        // 23:00 UTC son las 17:00 en El Salvador (las pruebas corren en UTC-6).
        started_at: '2026-12-09T23:00:00+00:00',
      }),
    )

    const wrapper = await mountDetail(12)

    expect(getWorkOrderMock).toHaveBeenCalledWith(12)
    expect(wrapper.get('h1').text()).toContain('OT-000012')
    expect(wrapper.get('h1').text()).toContain('En proceso')
    expect(dataValue(wrapper, 'Diagnóstico')).toBe('Pastillas gastadas.')
    expect(dataValue(wrapper, 'Notas')).toBe('—')
    expect(dataValue(wrapper, 'Conductor al recibirlo')).toBe('Lucía Pereira Licencia LIC-0003')
    expect(dataValue(wrapper, 'Km de entrada')).toBe('80,200 km')
    expect(dataValue(wrapper, 'Abrió')).toBe('Recepción')
    expect(dataValue(wrapper, 'Iniciada')).toBe('09/12/2026, 5:00 p. m.')
    expect(dataValue(wrapper, 'Terminada')).toBeUndefined()
    expect(wrapper.get('a.plate').attributes('href')).toBe('/flota/7')
  })

  it('una orden sin conductor lo dice', async () => {
    getWorkOrderMock.mockResolvedValue(workOrder(12, { driver_id: null, driver: null }))

    const wrapper = await mountDetail(12)

    expect(dataValue(wrapper, 'Conductor al recibirlo')).toBe('Sin conductor asignado')
  })

  it('una orden que no existe muestra el aviso sin «Reintentar»', async () => {
    getWorkOrderMock.mockRejectedValue(
      new ApiError(404, 'WORK_ORDER_NOT_FOUND', 'Orden de trabajo no encontrada.'),
    )

    const wrapper = await mountDetail(99)

    expect(wrapper.text()).toContain('Orden de trabajo no encontrada.')
    expect(buttonByText(wrapper, 'Reintentar')).toBeUndefined()
  })

  it('edita los datos y muestra la orden que devuelve la API', async () => {
    getWorkOrderMock.mockResolvedValue(workOrder(12))
    updateWorkOrderMock.mockResolvedValue(workOrder(12, { diagnosis: 'Discos rayados.' }))
    const wrapper = await mountDetail(12)

    await buttonByText(wrapper, 'Editar')!.trigger('click')
    const modal = wrapper.get('[data-title="Editar orden"]')
    await modal.findAll('textarea')[1]!.setValue('Discos rayados.')
    await modal.get('form').trigger('submit')
    await flushPromises()

    expect(updateWorkOrderMock).toHaveBeenCalledWith(12, {
      reported_issue: 'Ruido al frenar.',
      diagnosis: 'Discos rayados.',
      notes: null,
      promised_at: null,
    })
    expect(wrapper.find('[data-title="Editar orden"]').exists()).toBe(false)
    expect(wrapper.text()).toContain('Discos rayados.')
    expect(useToast().toasts.value.map((toast) => toast.message)).toContain('Orden actualizada.')
  })

  it('una orden que no admite edición no muestra «Editar»', async () => {
    getWorkOrderMock.mockResolvedValue(
      workOrder(12, { status: 'delivered', editable: false, items_editable: false, allowed_transitions: [] }),
    )

    const wrapper = await mountDetail(12)

    expect(buttonByText(wrapper, 'Editar')).toBeUndefined()
  })
})

function toastMessages(): string[] {
  return useToast().toasts.value.map((toast) => toast.message)
}

function actionLabels(wrapper: Awaited<ReturnType<typeof mountDetail>>): string[] {
  return wrapper.findAll('.page-actions button').map((button) => button.text())
}

describe('WorkOrderDetailView: estados', () => {
  beforeEach(() => {
    getWorkOrderMock.mockReset()
    changeStatusMock.mockReset()
  })

  it.each([
    ['received', ['in_progress', 'cancelled'], ['Iniciar', 'Cancelar orden']],
    ['in_progress', ['completed', 'cancelled'], ['Terminar', 'Cancelar orden']],
    ['completed', ['delivered'], ['Entregar']],
  ] as const)('una orden %s muestra solo los cambios que permite la API', async (status, transitions, labels) => {
    getWorkOrderMock.mockResolvedValue(workOrder(12, { status, allowed_transitions: [...transitions] }))

    const wrapper = await mountDetail(12)

    expect(actionLabels(wrapper)).toEqual(labels)
  })

  it('una orden entregada o cancelada no muestra botones de estado', async () => {
    getWorkOrderMock.mockResolvedValue(workOrder(12, { status: 'cancelled', allowed_transitions: [] }))

    const wrapper = await mountDetail(12)

    expect(wrapper.find('.page-actions').exists()).toBe(false)
  })

  it('«Iniciar» cambia el estado sin confirmar y avisa', async () => {
    getWorkOrderMock.mockResolvedValue(workOrder(12))
    changeStatusMock.mockResolvedValue(
      workOrder(12, { status: 'in_progress', allowed_transitions: ['completed', 'cancelled'] }),
    )
    const wrapper = await mountDetail(12)

    await buttonByText(wrapper, 'Iniciar')!.trigger('click')
    await flushPromises()

    expect(changeStatusMock).toHaveBeenCalledWith(12, 'in_progress')
    expect(wrapper.get('h1').text()).toContain('En proceso')
    expect(actionLabels(wrapper)).toEqual(['Terminar', 'Cancelar orden'])
    expect(toastMessages()).toContain('Orden OT-000012 en proceso.')
  })

  it('«Cancelar orden» pide confirmación y solo cancela al confirmar', async () => {
    getWorkOrderMock.mockResolvedValue(workOrder(12))
    changeStatusMock.mockResolvedValue(
      workOrder(12, { status: 'cancelled', allowed_transitions: [], editable: false, items_editable: false }),
    )
    const wrapper = await mountDetail(12)

    await buttonByText(wrapper, 'Cancelar orden')!.trigger('click')
    const dialog = wrapper.get('[data-title="Cancelar orden"]')
    expect(changeStatusMock).not.toHaveBeenCalled()
    expect(dialog.text()).toContain('Volver')

    await dialog.findAll('button').find((button) => button.text() === 'Cancelar orden')!.trigger('click')
    await flushPromises()

    expect(changeStatusMock).toHaveBeenCalledWith(12, 'cancelled')
    expect(wrapper.find('[data-title="Cancelar orden"]').exists()).toBe(false)
    expect(wrapper.find('.page-actions').exists()).toBe(false)
    expect(toastMessages()).toContain('Orden OT-000012 cancelada.')
  })

  it('«Volver» cierra la confirmación sin cancelar', async () => {
    getWorkOrderMock.mockResolvedValue(workOrder(12))
    const wrapper = await mountDetail(12)

    await buttonByText(wrapper, 'Cancelar orden')!.trigger('click')
    await buttonByText(wrapper, 'Volver')!.trigger('click')

    expect(wrapper.find('[data-title="Cancelar orden"]').exists()).toBe(false)
    expect(changeStatusMock).not.toHaveBeenCalled()
  })

  it('si la API rechaza el cambio, avisa y recarga la orden', async () => {
    const message = 'Una orden terminada no puede pasar a en proceso.'
    getWorkOrderMock
      .mockResolvedValueOnce(workOrder(12))
      .mockResolvedValueOnce(workOrder(12, { status: 'completed', allowed_transitions: ['delivered'] }))
    changeStatusMock.mockRejectedValue(new ApiError(409, 'WORK_ORDER_INVALID_TRANSITION', message))
    const wrapper = await mountDetail(12)

    await buttonByText(wrapper, 'Iniciar')!.trigger('click')
    await flushPromises()

    expect(toastMessages()).toContain(message)
    expect(getWorkOrderMock).toHaveBeenCalledTimes(2)
    expect(actionLabels(wrapper)).toEqual(['Entregar'])
  })
})

describe('WorkOrderDetailView: líneas', () => {
  beforeEach(() => {
    getWorkOrderMock.mockReset()
    addItemMock.mockReset()
  })

  it('al agregar una línea muestra la orden y el total que devuelve la API', async () => {
    getWorkOrderMock.mockResolvedValue(workOrder(12))
    addItemMock.mockResolvedValue(workOrder(12, { items: [workOrderItem(1)], total: '1500.00' }))
    const wrapper = await mountDetail(12)
    expect(wrapper.get('[data-testid="order-total"]').text()).toBe('$0.00')

    await buttonByText(wrapper, 'Agregar línea')!.trigger('click')
    const modal = wrapper.get('[data-title="Agregar línea"]')
    const [description, , unitPrice] = modal.findAll('input[type="text"]')
    await description!.setValue('Cambio de pastillas')
    await unitPrice!.setValue('1000')
    await modal.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.findAll('tbody tr')).toHaveLength(1)
    expect(wrapper.get('[data-testid="order-total"]').text()).toBe('$1,500.00')
  })

  it('si la API dice que las líneas ya no se pueden cambiar, recarga la orden', async () => {
    getWorkOrderMock
      .mockResolvedValueOnce(workOrder(12))
      .mockResolvedValueOnce(workOrder(12, { status: 'completed', items_editable: false }))
    addItemMock.mockRejectedValue(new ApiError(409, 'WORK_ORDER_ITEMS_LOCKED', 'La orden está terminada.'))
    const wrapper = await mountDetail(12)

    await buttonByText(wrapper, 'Agregar línea')!.trigger('click')
    await wrapper.get('[data-title="Agregar línea"] form').trigger('submit')
    await flushPromises()

    expect(getWorkOrderMock).toHaveBeenCalledTimes(2)
    expect(buttonByText(wrapper, 'Agregar línea')).toBeUndefined()
  })
})
