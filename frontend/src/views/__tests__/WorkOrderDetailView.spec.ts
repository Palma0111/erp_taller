import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { workOrder } from '@/components/workOrders/__tests__/fixtures'
import { useToast } from '@/composables/useToast'
import { ApiError } from '@/services/apiError'
import { getWorkOrder, updateWorkOrder } from '@/services/workOrders'
import WorkOrderDetailView from '../WorkOrderDetailView.vue'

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
      { path: '/vehiculos/:id', name: 'vehicle-record', component: stub },
      { path: '/clientes/:id', name: 'client-detail', component: stub },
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

describe('WorkOrderDetailView: datos', () => {
  beforeEach(() => {
    getWorkOrderMock.mockReset()
    updateWorkOrderMock.mockReset()
  })

  it('muestra folio, estado, vehículo, cliente, creador y fechas en hora local', async () => {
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
    expect(dataValue(wrapper, 'Cliente')).toBe('Lucía Pereira+50370000000')
    expect(dataValue(wrapper, 'Km de entrada')).toBe('80,200 km')
    expect(dataValue(wrapper, 'Abrió')).toBe('Recepción')
    expect(dataValue(wrapper, 'Iniciada')).toBe('09/12/2026, 5:00 p. m.')
    expect(dataValue(wrapper, 'Terminada')).toBeUndefined()
    expect(wrapper.get('a.plate').attributes('href')).toBe('/vehiculos/7')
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
