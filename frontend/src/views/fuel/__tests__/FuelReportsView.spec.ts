import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { ApiError } from '@/services/apiError'
import {
  getFuelConsumption,
  getFuelEfficiency,
  getFuelReconciliation,
  getFuelReportCsv,
} from '@/services/fuel'
import type { FuelConsumptionReport, FuelEfficiencyRow, FuelReconciliationRow } from '@/types/fuel'
import { downloadBlob } from '@/utils/download'
import FuelReportsView from '../FuelReportsView.vue'

const toastError = vi.hoisted(() => vi.fn())

vi.mock('@/services/fuel', () => ({
  getFuelConsumption: vi.fn(),
  getFuelEfficiency: vi.fn(),
  getFuelReconciliation: vi.fn(),
  getFuelReportCsv: vi.fn(),
}))
vi.mock('@/utils/download', () => ({ downloadBlob: vi.fn() }))
vi.mock('@/composables/useToast', () => ({ useToast: () => ({ error: toastError }) }))

const consumptionMock = vi.mocked(getFuelConsumption)
const efficiencyMock = vi.mocked(getFuelEfficiency)
const reconciliationMock = vi.mocked(getFuelReconciliation)
const csvMock = vi.mocked(getFuelReportCsv)

const PERIOD = { from: '2026-12-01', to: '2026-12-15' }
const VEHICLE = { id: 3, plate: 'C123456', brand: 'Isuzu', model: 'NPR' }

function consumption(overrides: Partial<FuelConsumptionReport> = {}): FuelConsumptionReport {
  return {
    ...PERIOD,
    group_by: 'vehicle',
    rows: [{ vehicle: VEHICLE, dispatches: 2, gallons: '1500.500', total: '5701.9000' }],
    totals: { dispatches: 2, gallons: '1500.500', total: '5701.9000' },
    ...overrides,
  }
}

function efficiencyRow(overrides: Partial<FuelEfficiencyRow> = {}): FuelEfficiencyRow {
  return {
    vehicle: VEHICLE,
    dispatches: 2,
    distance: 450,
    gallons: '15.000',
    km_per_gallon: '30.00',
    expected: '30.00',
    min: '24.00',
    max: '36.00',
    status: 'in_range',
    status_label: 'En rango',
    ...overrides,
  }
}

function reconciliationRow(overrides: Partial<FuelReconciliationRow> = {}): FuelReconciliationRow {
  return {
    tank: { id: 4, name: 'Tanque diésel', fuel_type: 'diesel', fuel_type_label: 'Diésel' },
    opening_stock: '1000.000',
    entries: '200.500',
    dispatches: '50.125',
    adjustments: '-2.000',
    closing_stock: '1148.375',
    difference: '0.000',
    ...overrides,
  }
}

async function setup(query = '') {
  const stub = { render: () => null }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/combustible/reportes', name: 'fuel-reports', component: stub },
      { path: '/combustible/despachos', name: 'fuel-dispatches', component: stub },
      { path: '/combustible/flota/:id', name: 'fuel-fleet-detail', component: stub },
      { path: '/combustible/tanques/:id', name: 'fuel-tank-detail', component: stub },
    ],
  })
  await router.push(`/combustible/reportes${query}`)
  const wrapper = mount(FuelReportsView, { global: { plugins: [router] } })
  await flushPromises()
  return { router, wrapper }
}

const exportButton = (wrapper: Awaited<ReturnType<typeof setup>>['wrapper']) =>
  wrapper.findAll('button').find((button) => button.text() === 'Exportar CSV')!

describe('FuelReportsView', () => {
  beforeEach(() => {
    vi.resetAllMocks()
    // 20:00 del día 15 en el taller; en UTC ya es 16.
    vi.useFakeTimers({ now: new Date('2026-12-16T02:00:00Z'), toFake: ['Date'] })
    consumptionMock.mockResolvedValue(consumption())
    efficiencyMock.mockResolvedValue({ ...PERIOD, tolerance: 20, rows: [efficiencyRow()] })
    reconciliationMock.mockResolvedValue({ ...PERIOD, rows: [reconciliationRow()] })
  })

  afterEach(() => vi.useRealTimers())

  it('sin nada en la URL muestra el consumo por vehículo del mes en curso', async () => {
    const { wrapper } = await setup()

    expect(consumptionMock).toHaveBeenCalledExactlyOnceWith(PERIOD, 'vehicle')
    expect(wrapper.get<HTMLInputElement>('#report-from').element.value).toBe('2026-12-01')
    expect(wrapper.get<HTMLInputElement>('#report-to').element.value).toBe('2026-12-15')
    expect(wrapper.get('tbody tr').text()).toContain('1,500.500')
    expect(wrapper.get('tfoot').text()).toContain('$5,701.9000')
  })

  it('cada fila del consumo lleva a los despachos que suma', async () => {
    const { wrapper } = await setup()

    expect(wrapper.get('tbody a').attributes('href')).toBe(
      '/combustible/despachos?desde=2026-12-01&hasta=2026-12-15&anulados=0&vehiculo=3',
    )
  })

  it('lee el reporte y el período de la URL', async () => {
    consumptionMock.mockResolvedValue(
      consumption({
        group_by: 'driver',
        rows: [
          {
            driver: { id: 8, name: 'Ana López', license_number: null },
            dispatches: 1,
            gallons: '1.000',
            total: '3.8000',
          },
        ],
      }),
    )

    const { wrapper } = await setup('?reporte=consumo-conductor&desde=2026-11-01&hasta=2026-11-30')

    expect(consumptionMock).toHaveBeenCalledWith({ from: '2026-11-01', to: '2026-11-30' }, 'driver')
    expect(wrapper.get('tbody').text()).toContain('Ana López')
    expect(wrapper.get('nav [aria-current="page"]').text()).toBe('Consumo por conductor')
  })

  it('cambiar de reporte o de fecha se guarda en la URL y conserva lo demás', async () => {
    const { router, wrapper } = await setup('?desde=2026-11-01')

    await wrapper.findAll('nav a').find((link) => link.text() === 'Rendimiento')!.trigger('click')
    await flushPromises()
    await wrapper.get('#report-to').setValue('2026-11-30')
    await wrapper.get('#report-to').trigger('change')
    await flushPromises()

    expect(router.currentRoute.value.query).toEqual({
      reporte: 'rendimiento',
      desde: '2026-11-01',
      hasta: '2026-11-30',
    })
    expect(efficiencyMock).toHaveBeenLastCalledWith({ from: '2026-11-01', to: '2026-11-30' }, false)
  })

  it('el rendimiento puede dejar solo los fuera de rango, también en el CSV', async () => {
    const { router, wrapper } = await setup('?reporte=rendimiento&fuera_de_rango=1')
    expect(efficiencyMock).toHaveBeenLastCalledWith(PERIOD, true)

    csvMock.mockResolvedValue(new Blob(['x']))
    await exportButton(wrapper).trigger('click')
    expect(csvMock).toHaveBeenCalledWith('efficiency', PERIOD, { groupBy: undefined, outOfRange: true })

    efficiencyMock.mockResolvedValue({ ...PERIOD, tolerance: 20, rows: [] })
    await wrapper.get('#report-out-of-range').setValue(false)
    await flushPromises()
    expect(router.currentRoute.value.query).toEqual({ reporte: 'rendimiento' })
    expect(efficiencyMock).toHaveBeenLastCalledWith(PERIOD, false)
    expect(wrapper.text()).toContain('No hubo despachos en el período.')

    await wrapper.get('#report-out-of-range').setValue(true)
    await flushPromises()
    expect(wrapper.text()).toContain('Ningún vehículo se salió de su rango en el período.')
  })

  it('los demás reportes no tienen el filtro fuera de rango', async () => {
    const { wrapper } = await setup('?fuera_de_rango=1')

    expect(wrapper.find('#report-out-of-range').exists()).toBe(false)
    expect(consumptionMock).toHaveBeenCalledOnce()
  })

  it('resalta los vehículos fuera del rango y los que no se pueden medir', async () => {
    efficiencyMock.mockResolvedValue({
      ...PERIOD,
      tolerance: 20,
      rows: [
        efficiencyRow(),
        efficiencyRow({
          vehicle: { ...VEHICLE, id: 4 },
          km_per_gallon: '20.00',
          status: 'below',
          status_label: 'Bajo lo esperado',
        }),
        efficiencyRow({
          vehicle: { ...VEHICLE, id: 5 },
          distance: null,
          gallons: null,
          km_per_gallon: null,
          status: 'unknown',
          status_label: 'Sin comparar',
        }),
      ],
    })

    const { wrapper } = await setup('?reporte=rendimiento')
    const rows = wrapper.findAll('tbody tr')

    expect(rows[0]!.get('.efficiency-in_range').text()).toBe('En rango')
    expect(rows[1]!.get('.efficiency-below').text()).toBe('Bajo lo esperado')
    expect(rows[1]!.text()).toContain('24 a 36')
    expect(rows[2]!.text()).toContain('—')
    expect(wrapper.text()).toContain('±20 %')
  })

  it('la conciliación muestra la cuenta y avisa si no cuadra', async () => {
    reconciliationMock.mockResolvedValue({
      ...PERIOD,
      rows: [
        reconciliationRow(),
        reconciliationRow({
          tank: { id: 5, name: 'Regular', fuel_type: 'regular', fuel_type_label: 'Regular' },
          adjustments: '3.000',
          difference: '10.000',
        }),
      ],
    })

    const rows = (await setup('?reporte=conciliacion')).wrapper.findAll('tbody tr')

    for (const text of ['1,000.000', '200.500', '50.125', '-2.000', '1,148.375']) {
      expect(rows[0]!.text()).toContain(text)
    }
    expect(rows[0]!.text()).not.toContain('No cuadra')
    expect(rows[1]!.text()).toContain('+3.000')
    expect(rows[1]!.text()).toContain('No cuadra: +10.000 gal')
  })

  it.each([
    ['consumo-conductor', 'consumption', 'driver'],
    ['rendimiento', 'efficiency', undefined],
    ['conciliacion', 'reconciliation', undefined],
  ])('exporta %s a CSV', async (slug, name, groupBy) => {
    const csv = new Blob(['x'])
    csvMock.mockResolvedValue(csv)
    const { wrapper } = await setup(`?reporte=${slug}`)

    await exportButton(wrapper).trigger('click')
    await flushPromises()

    expect(csvMock).toHaveBeenCalledWith(name, PERIOD, { groupBy, outOfRange: false })
    expect(downloadBlob).toHaveBeenCalledWith(csv, `combustible-${slug}_2026-12-01_2026-12-15.csv`)
  })

  it('si la exportación falla, lo dice', async () => {
    csvMock.mockRejectedValue(new ApiError(500, 'HTTP_ERROR', 'El servidor falló.'))
    const { wrapper } = await setup()

    await exportButton(wrapper).trigger('click')
    await flushPromises()

    expect(downloadBlob).not.toHaveBeenCalled()
    expect(toastError).toHaveBeenCalledWith('El servidor falló.')
  })

  it('sin despachos lo dice y no deja exportar', async () => {
    consumptionMock.mockResolvedValue(consumption({ rows: [] }))

    const { wrapper } = await setup()

    expect(wrapper.text()).toContain('No hubo despachos en el período.')
    expect(exportButton(wrapper).attributes('disabled')).toBeDefined()
  })

  it('explica un período al revés', async () => {
    const message = 'La fecha hasta no puede ser anterior a la fecha desde.'
    consumptionMock.mockRejectedValue(
      new ApiError(422, 'VALIDATION_ERROR', 'Los datos enviados no son válidos.', [{ field: 'to', message }]),
    )

    const { wrapper } = await setup('?desde=2026-12-10&hasta=2026-12-01')

    expect(wrapper.text()).toContain(message)
    expect(exportButton(wrapper).attributes('disabled')).toBeDefined()
  })
})
