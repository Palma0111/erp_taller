import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { page } from '@/components/inventory/__tests__/fixtures'
import { listFuelMovements } from '@/services/fuel'
import type { FuelConsumptionReport } from '@/types/fuel'
import FuelConsumptionTable from '../FuelConsumptionTable.vue'
import FuelTankMovements from '../FuelTankMovements.vue'
import { fuelMovement } from './fixtures'

vi.mock('@/services/fuel', () => ({ listFuelMovements: vi.fn() }))

function report(total: string | null): FuelConsumptionReport {
  const vehicle = { id: 1, plate: 'P100001', brand: 'Toyota', model: 'Hilux' }
  return {
    from: '2026-12-01',
    to: '2026-12-15',
    group_by: 'vehicle',
    rows: [{ vehicle, dispatches: 1, gallons: '15.500', total }],
    totals: { dispatches: 1, gallons: '15.500', total },
  }
}

/** Sin fuel.costs, la API manda el dinero en null: la columna entera desaparece. */
describe('costos del combustible', () => {
  beforeEach(() => vi.resetAllMocks())

  it.each([
    ['58.9000', 4],
    [null, 3],
  ])('consumo con total %s: %i columnas', (total, columns) => {
    const wrapper = mount(FuelConsumptionTable, {
      props: { report: report(total) },
      global: { stubs: { RouterLink: RouterLinkStub } },
    })

    for (const row of wrapper.findAll('tr')) expect(row.findAll('th, td')).toHaveLength(columns)
    expect(wrapper.text().includes('$')).toBe(total !== null)
  })

  it.each([
    ['3.8000', 7],
    [null, 6],
  ])('movimientos con costo %s: %i columnas', async (cost, columns) => {
    vi.mocked(listFuelMovements).mockResolvedValue(page([fuelMovement(1, { unit_cost: cost, total: cost })]))
    const wrapper = mount(FuelTankMovements, { props: { tankId: 1 } })
    await flushPromises()

    for (const row of wrapper.findAll('tr')) expect(row.findAll('th, td')).toHaveLength(columns)
    expect(wrapper.text().includes('$')).toBe(cost !== null)
  })
})
