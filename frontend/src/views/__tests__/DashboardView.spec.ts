import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { signInAs } from '@/composables/__tests__/session'
import { ApiError } from '@/services/apiError'
import { getDashboard } from '@/services/dashboard'
import type { Role } from '@/types/auth'
import type { Dashboard } from '@/types/dashboard'
import DashboardView from '../DashboardView.vue'

vi.mock('@/services/dashboard', () => ({
  getDashboard: vi.fn(),
}))

const getDashboardMock = vi.mocked(getDashboard)

type Fuel = NonNullable<Dashboard['fuel']>

function fuel(overrides: Partial<Fuel> = {}): Fuel {
  return {
    low_stock_tanks: 0,
    tanks: [],
    today: { date: '2026-12-15', dispatches: 3, gallons: '45.250', mine: { dispatches: 2, gallons: '30.000' } },
    this_month: {
      from: '2026-12-01',
      to: '2026-12-15',
      dispatches: 12,
      gallons: '1500.500',
      out_of_range_vehicles: 0,
      unusual_readings: 0,
    },
    recent_dispatches: [],
    fleet_sync: { status: 'ok', last_run_at: '2026-12-15T15:00:00+00:00' },
    ...overrides,
  }
}

function dashboard(overrides: Partial<Dashboard> = {}): Dashboard {
  return {
    work_orders: { received: 3, in_progress: 2, completed: 1, overdue: 0 },
    delivered_this_month: { month: '2026-12', count: 5, total: '1234.50' },
    low_stock_products: 0,
    fuel: fuel(),
    timezone: 'America/El_Salvador',
    ...overrides,
  }
}

async function setup() {
  const stub = { render: () => null }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'dashboard', component: DashboardView },
      { path: '/ordenes', name: 'work-orders', component: stub },
      { path: '/inventario', name: 'products', component: stub },
      { path: '/combustible/tanques', name: 'fuel-tanks', component: stub },
      { path: '/combustible/tanques/:id', name: 'fuel-tank-detail', component: stub },
      { path: '/combustible/despachos', name: 'fuel-dispatches', component: stub },
      { path: '/combustible/despachos/:id', name: 'fuel-dispatch-detail', component: stub },
      { path: '/combustible/despachar', name: 'fuel-dispatch-create', component: stub },
      { path: '/combustible/reportes', name: 'fuel-reports', component: stub },
      { path: '/flota/sincronizaciones', name: 'fleet-sync-runs', component: stub },
    ],
  })
  await router.push('/')
  await router.isReady()

  const wrapper = mount(DashboardView, { global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

function card(wrapper: Awaited<ReturnType<typeof setup>>, id: string) {
  return wrapper.get(`[data-card="${id}"]`)
}

describe('DashboardView', () => {
  beforeEach(() => {
    getDashboardMock.mockReset()
  })

  it('muestra cada indicador con su número', async () => {
    getDashboardMock.mockResolvedValue(
      dashboard({
        work_orders: { received: 3, in_progress: 2, completed: 1, overdue: 4 },
        low_stock_products: 7,
      }),
    )
    const wrapper = await setup()

    expect(card(wrapper, 'received').get('.dashboard-value').text()).toBe('3')
    expect(card(wrapper, 'in-progress').get('.dashboard-value').text()).toBe('2')
    expect(card(wrapper, 'completed').get('.dashboard-value').text()).toBe('1')
    expect(card(wrapper, 'overdue').get('.dashboard-value').text()).toBe('4')
    expect(card(wrapper, 'low-stock').get('.dashboard-value').text()).toBe('7')
  })

  it('cada tarjeta lleva a su lista filtrada', async () => {
    getDashboardMock.mockResolvedValue(dashboard())
    const wrapper = await setup()

    expect(card(wrapper, 'received').attributes('href')).toBe('/ordenes?estado=recibida')
    expect(card(wrapper, 'in-progress').attributes('href')).toBe('/ordenes?estado=en_proceso')
    expect(card(wrapper, 'completed').attributes('href')).toBe('/ordenes?estado=terminada')
    expect(card(wrapper, 'overdue').attributes('href')).toBe('/ordenes?atrasadas=1')
    expect(card(wrapper, 'low-stock').attributes('href')).toBe('/inventario?bajo_minimo=1')
  })

  it('las entregadas del mes muestran el mes, la cantidad y el total, sin enlace', async () => {
    getDashboardMock.mockResolvedValue(dashboard())
    const wrapper = await setup()

    const delivered = card(wrapper, 'delivered')
    expect(delivered.element.tagName).not.toBe('A')
    expect(delivered.text()).toContain('Entregadas en diciembre de 2026')
    expect(delivered.get('.dashboard-value').text()).toBe('5')
    expect(delivered.text()).toContain('$1,234.50')
  })

  it('resalta las atrasadas y los repuestos bajo el mínimo solo cuando hay', async () => {
    getDashboardMock.mockResolvedValue(dashboard())
    const calm = await setup()

    expect(card(calm, 'overdue').classes()).not.toContain('is-alert')
    expect(card(calm, 'overdue').text()).toContain('Ninguna pasó su fecha prometida.')
    expect(card(calm, 'low-stock').classes()).not.toContain('is-alert')

    getDashboardMock.mockResolvedValue(
      dashboard({ work_orders: { received: 0, in_progress: 0, completed: 0, overdue: 1 }, low_stock_products: 2 }),
    )
    const busy = await setup()

    expect(card(busy, 'overdue').classes()).toContain('is-alert')
    expect(card(busy, 'overdue').text()).toContain('Pasaron su fecha prometida.')
    expect(card(busy, 'low-stock').classes()).toContain('is-alert')
    expect(card(busy, 'received').classes()).not.toContain('is-alert')
  })

  it('las tarjetas de combustible llevan a su pantalla filtrada', async () => {
    getDashboardMock.mockResolvedValue(dashboard())
    const wrapper = await setup()

    expect(card(wrapper, 'fuel-today').attributes('href')).toBe(
      '/combustible/despachos?desde=2026-12-15&hasta=2026-12-15&anulados=0',
    )
    expect(card(wrapper, 'unusual-readings').attributes('href')).toBe(
      '/combustible/despachos?desde=2026-12-01&hasta=2026-12-15&revisar=1',
    )
    expect(card(wrapper, 'fuel-month').attributes('href')).toBe(
      '/combustible/despachos?desde=2026-12-01&hasta=2026-12-15&anulados=0',
    )
    expect(card(wrapper, 'out-of-range').attributes('href')).toBe(
      '/combustible/reportes?reporte=rendimiento&desde=2026-12-01&hasta=2026-12-15&fuera_de_rango=1',
    )
    expect(card(wrapper, 'fuel-month').text()).toContain('1,500.500')
    expect(card(wrapper, 'fuel-month').text()).toContain('En 12 despachos')
    expect(card(wrapper, 'unusual-readings').classes()).not.toContain('is-alert')
    expect(card(wrapper, 'out-of-range').classes()).not.toContain('is-alert')
    // Sin tanques bajo el mínimo, el panel de niveles lleva a todos.
    expect(wrapper.find('[data-card="low-stock-tanks"]').exists()).toBe(false)
  })

  it('hoy muestra los despachos del usuario solo si despacha', async () => {
    getDashboardMock.mockResolvedValue(dashboard())
    expect(card(await setup(), 'fuel-today').text()).toContain('45.250')
    expect(card(await setup(), 'fuel-today').text()).toContain('En 3 despachos; tuyos: 2, 30.000 gal.')

    getDashboardMock.mockResolvedValue(dashboard({ fuel: fuel({ today: { ...fuel().today, mine: null } }) }))
    const text = card(await setup(), 'fuel-today').text()
    expect(text).toContain('En 3 despachos.')
    expect(text).not.toContain('tuyos')
  })

  it('muestra el nivel de cada tanque y avisa cuántos están bajo el mínimo', async () => {
    getDashboardMock.mockResolvedValue(
      dashboard({
        fuel: fuel({
          low_stock_tanks: 1,
          tanks: [
            { id: 4, name: 'Diésel patio', fuel_type: 'diesel', capacity: '5000.000', stock: '1250.500', min_stock: '1500.000', low_stock: true },
            { id: 5, name: 'Regular', fuel_type: 'regular', capacity: '1000.000', stock: '800.000', min_stock: '0.000', low_stock: false },
          ],
        }),
      }),
    )
    const wrapper = await setup()

    const flag = card(wrapper, 'low-stock-tanks')
    expect(flag.text()).toBe('1 bajo el mínimo')
    expect(flag.attributes('href')).toBe('/combustible/tanques?bajo_minimo=1')

    const low = wrapper.get('[data-tank="4"]')
    expect(low.get('a').attributes('href')).toBe('/combustible/tanques/4')
    expect(low.text()).toContain('Diésel')
    expect(low.text()).toContain('1,250.500 de 5,000.000 gal · en su mínimo o por debajo')
    expect(low.get('[role="meter"]').attributes('aria-valuenow')).toBe('25')
    expect(wrapper.get('[data-tank="5"]').text()).not.toContain('mínimo')
  })

  it('lista los últimos despachos y marca los anulados y los que hay que revisar', async () => {
    const base = {
      dispatched_at: '2026-12-15T15:00:00+00:00',
      tank: { id: 4, name: 'Diésel patio' },
      driver: { id: 8, name: 'Ana Gómez' },
      gallons: '15.500',
      is_voided: false,
      reading_issues: [],
    }
    getDashboardMock.mockResolvedValue(
      dashboard({
        fuel: fuel({
          recent_dispatches: [
            { ...base, id: 3, fleet_vehicle: { id: 1, plate: 'P123' }, reading_issues: ['meter_gap', 'long_distance'] },
            { ...base, id: 2, fleet_vehicle: { id: 2, plate: 'C456' }, is_voided: true },
            { ...base, id: 1, fleet_vehicle: { id: 1, plate: 'P123' } },
          ],
        }),
      }),
    )
    const wrapper = await setup()

    const rows = wrapper.findAll('[data-dispatch]')
    expect(rows.map((row) => row.attributes('data-dispatch'))).toEqual(['3', '2', '1'])
    expect(rows[0]!.get('a').attributes('href')).toBe('/combustible/despachos/3')
    expect(rows[0]!.text()).toContain(
      'Revisar: El medidor no sigue al despacho anterior. Demasiados km desde el último registro',
    )
    expect(rows[1]!.text()).toContain('Anulado')
    expect(rows[2]!.text()).toContain('15.500 gal')
    expect(rows[2]!.text()).toContain('Ana Gómez · Diésel patio')
    expect(rows[2]!.text()).not.toContain('Revisar')
  })

  it.each<[Role, boolean]>([
    ['admin', true],
    ['fuel_dispatcher', true],
    ['inventory_manager', false],
    ['reception', false],
    ['mechanic', false],
  ])('%s ve el botón Despachar: %s', async (role, visible) => {
    await signInAs(role)
    getDashboardMock.mockResolvedValue(dashboard())
    const button = (await setup()).find('[data-testid="dispatch-button"]')

    expect(button.exists()).toBe(visible)
    if (visible) expect(button.attributes('href')).toBe('/combustible/despachar')
  })

  it('sin tanques ni despachos lo dice', async () => {
    getDashboardMock.mockResolvedValue(dashboard())
    const wrapper = await setup()

    expect(card(wrapper, 'tank-levels').text()).toContain('No hay tanques activos.')
    expect(card(wrapper, 'recent-dispatches').text()).toContain('Todavía no hay despachos.')
  })

  it('resalta los tanques bajo el mínimo, las lecturas raras y los vehículos fuera de rango', async () => {
    getDashboardMock.mockResolvedValue(
      dashboard({
        fuel: fuel({
          low_stock_tanks: 2,
          this_month: { ...fuel().this_month, dispatches: 1, out_of_range_vehicles: 3, unusual_readings: 4 },
        }),
      }),
    )
    const wrapper = await setup()

    expect(card(wrapper, 'low-stock-tanks').text()).toBe('2 bajo el mínimo')
    expect(card(wrapper, 'unusual-readings').classes()).toContain('is-alert')
    expect(card(wrapper, 'unusual-readings').get('.dashboard-value').text()).toBe('4')
    expect(card(wrapper, 'out-of-range').classes()).toContain('is-alert')
    expect(card(wrapper, 'out-of-range').get('.dashboard-value').text()).toBe('3')
    expect(card(wrapper, 'fuel-month').text()).toContain('En 1 despacho,')
  })

  describe('aviso de sincronización', () => {
    beforeEach(() => {
      vi.useFakeTimers({ now: new Date('2026-12-15T16:00:00Z'), toFake: ['Date'] })
    })
    afterEach(() => vi.useRealTimers())

    it.each([
      ['failed', '2026-12-15T15:00:00+00:00', 'falló (hace 1 hora)'],
      ['stale', '2026-12-15T11:00:00+00:00', 'más de 3 horas sin sincronizarse: la última fue hace 5 horas'],
      ['never', null, 'La flota todavía no se ha sincronizado.'],
    ] as const)('%s: avisa y lleva a la bitácora', async (status, last_run_at, text) => {
      getDashboardMock.mockResolvedValue(dashboard({ fuel: fuel({ fleet_sync: { status, last_run_at } }) }))
      const notice = (await setup()).get('[data-testid="fleet-sync-notice"]')

      expect(notice.text()).toContain(text)
      expect(notice.get('a').attributes('href')).toBe('/flota/sincronizaciones')
    })

    it('no avisa si la flota está al día', async () => {
      getDashboardMock.mockResolvedValue(dashboard())

      expect((await setup()).find('[data-testid="fleet-sync-notice"]').exists()).toBe(false)
    })
  })

  it('sin las secciones que el rol no ve, no muestra sus tarjetas ni títulos', async () => {
    getDashboardMock.mockResolvedValue(
      dashboard({ work_orders: null, delivered_this_month: null, low_stock_products: null }),
    )
    const wrapper = await setup()

    expect(wrapper.findAll('[data-card]').map((c) => c.attributes('data-card'))).toEqual([
      'fuel-today',
      'fuel-month',
      'unusual-readings',
      'out-of-range',
      'tank-levels',
      'recent-dispatches',
    ])
    expect(wrapper.findAll('h2').map((h) => h.text())).toEqual(['Combustible'])
  })

  it('sin el total en dinero, muestra solo la cantidad de entregadas', async () => {
    getDashboardMock.mockResolvedValue(
      dashboard({
        delivered_this_month: { month: '2026-12', count: 5, total: null },
        low_stock_products: null,
        fuel: null,
      }),
    )
    const wrapper = await setup()

    expect(card(wrapper, 'delivered').get('.dashboard-value').text()).toBe('5')
    expect(card(wrapper, 'delivered').text()).not.toContain('Suma de sus totales')
    expect(wrapper.find('[data-card="low-stock"]').exists()).toBe(false)
    expect(wrapper.text()).not.toContain('Combustible')
  })

  it('si falla, muestra el error y deja reintentar', async () => {
    getDashboardMock.mockRejectedValueOnce(new ApiError(500, 'SERVER_ERROR', 'Error del servidor.'))
    getDashboardMock.mockResolvedValueOnce(dashboard())
    const wrapper = await setup()

    expect(wrapper.text()).toContain('Error del servidor.')
    expect(wrapper.find('[data-card]').exists()).toBe(false)

    await wrapper.get('button').trigger('click')
    await flushPromises()

    expect(getDashboardMock).toHaveBeenCalledTimes(2)
    expect(card(wrapper, 'received').get('.dashboard-value').text()).toBe('3')
  })
})
