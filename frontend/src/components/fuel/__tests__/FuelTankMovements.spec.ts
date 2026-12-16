import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { page } from '@/components/inventory/__tests__/fixtures'
import { ApiError } from '@/services/apiError'
import { listFuelMovements } from '@/services/fuel'
import FuelTankMovements from '../FuelTankMovements.vue'
import { fuelMovement } from './fixtures'

vi.mock('@/services/fuel', () => ({ listFuelMovements: vi.fn() }))

const listMock = vi.mocked(listFuelMovements)

async function setup() {
  const wrapper = mount(FuelTankMovements, { props: { tankId: 4 } })
  await flushPromises()
  return wrapper
}

describe('FuelTankMovements', () => {
  beforeEach(() => {
    listMock.mockReset()
    listMock.mockResolvedValue(page([]))
  })

  it('muestra galones con signo y 3 decimales, dinero con 4 y el detalle', async () => {
    listMock.mockResolvedValue(
      page([
        fuelMovement(2, {
          type: 'adjustment',
          type_label: 'Ajuste',
          quantity: '-19.750',
          total: '-75.0500',
          stock_after: '1480.250',
          supplier: null,
          invoice_number: null,
          reason: 'Medición de fin de mes',
        }),
        fuelMovement(1),
      ]),
    )

    const rows = (await setup()).findAll('tbody tr')

    expect(rows[0]!.text()).toContain('−19.750')
    expect(rows[0]!.text()).toContain('-$75.0500')
    expect(rows[0]!.text()).toContain('1,480.250')
    expect(rows[0]!.text()).toContain('Medición de fin de mes')
    expect(rows[0]!.find('.movement-out').exists()).toBe(true)
    expect(rows[1]!.text()).toContain('+1,500.000')
    expect(rows[1]!.text()).toContain('$3.8000')
    expect(rows[1]!.text()).toContain('Distribuidora del Sur · Factura F-001')
  })

  it('filtra por tipo desde la primera página y conserva el filtro al paginar y recargar', async () => {
    listMock.mockResolvedValue(page([fuelMovement(1)], { last_page: 3, total: 40 }))
    const wrapper = await setup()
    expect(listMock).toHaveBeenLastCalledWith(4, { page: 1, type: null })

    wrapper.findComponent({ name: 'AppPagination' }).vm.$emit('change', 2)
    await flushPromises()
    expect(listMock).toHaveBeenLastCalledWith(4, { page: 2, type: null })

    await wrapper.get('select').setValue('entry')
    await flushPromises()
    expect(listMock).toHaveBeenLastCalledWith(4, { page: 1, type: 'entry' })

    wrapper.findComponent({ name: 'AppPagination' }).vm.$emit('change', 2)
    await flushPromises()
    expect(listMock).toHaveBeenLastCalledWith(4, { page: 2, type: 'entry' })

    wrapper.vm.reload()
    expect(listMock).toHaveBeenLastCalledWith(4, { page: 1, type: 'entry' })
  })

  it('distingue un tanque sin movimientos de un filtro sin resultados', async () => {
    const wrapper = await setup()
    expect(wrapper.text()).toContain('Todavía no hay movimientos.')

    await wrapper.get('select').setValue('void')
    await flushPromises()

    expect(wrapper.text()).toContain('No hay movimientos de este tipo.')
  })

  it('si falla, muestra el mensaje y permite reintentar', async () => {
    listMock.mockRejectedValueOnce(new ApiError(500, 'HTTP_ERROR', 'Falló el servidor.'))
    const wrapper = await setup()
    expect(wrapper.text()).toContain('Falló el servidor.')

    await wrapper.findAll('button').find((button) => button.text() === 'Reintentar')!.trigger('click')
    await flushPromises()

    expect(listMock).toHaveBeenCalledTimes(2)
    expect(wrapper.text()).not.toContain('Falló el servidor.')
  })
})
