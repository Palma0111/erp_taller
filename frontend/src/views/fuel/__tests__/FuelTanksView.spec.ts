import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { fuelTank } from '@/components/fuel/__tests__/fixtures'
import { page } from '@/components/inventory/__tests__/fixtures'
import { signInAs } from '@/composables/__tests__/session'
import { ApiError } from '@/services/apiError'
import { createFuelTank, listFuelTanks } from '@/services/fuel'
import type { Role } from '@/types/auth'
import FuelTanksView from '../FuelTanksView.vue'
import FuelView from '../FuelView.vue'

vi.mock('@/services/fuel', () => ({ listFuelTanks: vi.fn(), createFuelTank: vi.fn() }))

const listMock = vi.mocked(listFuelTanks)
const createMock = vi.mocked(createFuelTank)

// jsdom no implementa <dialog>.showModal().
const AppModalStub = defineComponent({
  props: { open: Boolean, title: String },
  setup(props, { slots }) {
    return () => (props.open ? h('div', { class: 'modal-stub' }, [slots.default?.(), slots.footer?.()]) : null)
  },
})

const stub = { render: () => null }

function testRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/combustible/flota', name: 'fuel-fleet', component: stub },
      { path: '/combustible/conductores', name: 'fuel-drivers', component: stub },
      { path: '/combustible/sincronizaciones', name: 'fuel-sync-runs', component: stub },
      { path: '/combustible/tanques', name: 'fuel-tanks', component: stub },
      { path: '/combustible/despachos', name: 'fuel-dispatches', component: stub },
      { path: '/combustible/reportes', name: 'fuel-reports', component: stub },
      { path: '/combustible/despachar', name: 'fuel-dispatch-create', component: stub },
      { path: '/combustible/tanques/:id', name: 'fuel-tank-detail', component: stub },
    ],
  })
}

async function setup(url = '/combustible/tanques', role: Role = 'admin') {
  await signInAs(role)
  const router = testRouter()
  await router.push(url)
  const wrapper = mount(FuelTanksView, { global: { plugins: [router], stubs: { AppModal: AppModalStub } } })
  await flushPromises()
  return { router, wrapper }
}

function newButton(wrapper: Awaited<ReturnType<typeof setup>>['wrapper']) {
  return wrapper.findAll('button').find((button) => button.text() === 'Nuevo tanque')
}

describe('FuelTanksView', () => {
  beforeEach(() => {
    listMock.mockReset()
    createMock.mockReset()
    listMock.mockResolvedValue(page([]))
  })

  it('muestra existencia, capacidad, mínimo y costo, y resalta los que están bajo el mínimo', async () => {
    listMock.mockResolvedValue(
      page([
        fuelTank(1),
        fuelTank(2, { name: 'Tanque regular', stock: '250.000', low_stock: true }),
        fuelTank(3, { name: 'Tanque viejo', is_active: false, low_stock: true }),
      ]),
    )

    const cards = (await setup()).wrapper.findAll('.tank-card')

    expect(cards[0]!.get('a').attributes('href')).toBe('/combustible/tanques/1')
    for (const text of ['1,500.000', '2,500.000 gal', '300.000 gal', '$3.8000']) {
      expect(cards[0]!.text()).toContain(text)
    }
    expect(cards[0]!.classes()).not.toContain('tank-low')
    expect(cards[1]!.classes()).toContain('tank-low')
    expect(cards[1]!.text()).toContain('Bajo mínimo')
    expect(cards[2]!.classes()).toEqual(expect.arrayContaining(['tank-inactive']))
    expect(cards[2]!.classes()).not.toContain('tank-low')
    expect(cards[2]!.text()).toContain('Desactivado')
  })

  it('lee los filtros de la URL y al cambiarlos vuelve a la primera página', async () => {
    const { router, wrapper } = await setup('/combustible/tanques?combustible=diesel&desactivados=1&pagina=2')
    expect(listMock).toHaveBeenLastCalledWith({ page: 2, fuelType: 'diesel', includeInactive: true, lowStock: false })

    await wrapper.get('select').setValue('special')
    await flushPromises()

    expect(router.currentRoute.value.query).toEqual({ combustible: 'special', desactivados: '1' })
    expect(listMock).toHaveBeenLastCalledWith({ page: 1, fuelType: 'special', includeInactive: true, lowStock: false })
  })

  it('filtra los que están bajo el mínimo y lo deja en la URL', async () => {
    const { router, wrapper } = await setup('/combustible/tanques?bajo_minimo=1&pagina=2')
    expect(listMock).toHaveBeenLastCalledWith({ page: 2, fuelType: null, includeInactive: false, lowStock: true })
    expect(wrapper.text()).toContain('Ningún tanque coincide con los filtros.')

    await wrapper.get('#tank-filter-low').setValue(false)
    await flushPromises()

    expect(router.currentRoute.value.fullPath).toBe('/combustible/tanques')
    expect(listMock).toHaveBeenLastCalledWith({ page: 1, fuelType: null, includeInactive: false, lowStock: false })
  })

  it.each<[Role, boolean]>([
    ['admin', true],
    ['reception', false],
    ['mechanic', false],
    ['inventory_manager', false],
    ['fuel_dispatcher', false],
  ])('%s puede crear tanques: %s', async (role, visible) => {
    const { wrapper } = await setup(undefined, role)

    expect(newButton(wrapper) !== undefined).toBe(visible)
  })

  it('crea un tanque y abre su detalle', async () => {
    createMock.mockResolvedValue(fuelTank(9))
    const { router, wrapper } = await setup()

    await newButton(wrapper)!.trigger('click')
    await wrapper.get('.modal-stub input').setValue('Tanque norte')
    await wrapper.get('.modal-stub form').trigger('submit')
    await flushPromises()

    expect(createMock).toHaveBeenCalledWith(expect.objectContaining({ name: 'Tanque norte', is_active: true }))
    expect(router.currentRoute.value.fullPath).toBe('/combustible/tanques/9')
  })

  it('un nombre repetido deja la ventana abierta con el error', async () => {
    const message = 'Ya existe un tanque llamado «Tanque norte».'
    createMock.mockRejectedValue(new ApiError(409, 'FUEL_TANK_NAME_TAKEN', message, [{ field: 'name', message }]))
    const { wrapper } = await setup()

    await newButton(wrapper)!.trigger('click')
    await wrapper.get('.modal-stub form').trigger('submit')
    await flushPromises()

    expect(wrapper.get('.modal-stub').text()).toContain(message)
  })
})

describe('FuelView', () => {
  it.each([
    ['/combustible/flota', true],
    ['/combustible/sincronizaciones', true],
    ['/combustible/tanques', false],
    ['/combustible/despachos', false],
    ['/combustible/reportes', false],
  ])('%s muestra la barra de sincronización: %s', async (url, visible) => {
    const router = testRouter()
    await router.push(url)

    const wrapper = mount(FuelView, {
      global: { plugins: [router], stubs: { FleetSyncStatus: { template: '<div class="sync-stub" />' } } },
    })

    expect(wrapper.find('.sync-stub').exists()).toBe(visible)
    expect(wrapper.get('nav').text()).toContain('Tanques')
  })

  it.each<[Role, boolean]>([
    ['admin', true],
    ['reception', false],
    ['mechanic', false],
    ['inventory_manager', false],
    ['fuel_dispatcher', true],
  ])('%s ve «Despachar»: %s', async (role, visible) => {
    await signInAs(role)
    const router = testRouter()
    await router.push('/combustible/tanques')

    const wrapper = mount(FuelView, { global: { plugins: [router] } })

    expect(wrapper.find('a[href="/combustible/despachar"]').exists()).toBe(visible)
  })
})
