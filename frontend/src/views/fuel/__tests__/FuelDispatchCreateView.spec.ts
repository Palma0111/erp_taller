import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { driver, fleetVehicle, fuelDispatch, fuelTank } from '@/components/fuel/__tests__/fixtures'
import { page } from '@/components/inventory/__tests__/fixtures'
import { ApiError } from '@/services/apiError'
import { createFuelDispatch, listDrivers, listFleetVehicles, listFuelTanks } from '@/services/fuel'
import type { FleetVehicle } from '@/types/fuel'
import FuelDispatchCreateView from '../FuelDispatchCreateView.vue'

vi.mock('@/services/fuel', () => ({
  listFuelTanks: vi.fn(),
  listFleetVehicles: vi.fn(),
  listDrivers: vi.fn(),
  createFuelDispatch: vi.fn(),
}))

const tanksMock = vi.mocked(listFuelTanks)
const vehiclesMock = vi.mocked(listFleetVehicles)
const driversMock = vi.mocked(listDrivers)
const createMock = vi.mocked(createFuelDispatch)

async function setup() {
  const stub = { render: () => null }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/combustible/despachos', name: 'fuel-dispatches', component: stub },
      { path: '/combustible/despachos/:id', name: 'fuel-dispatch-detail', component: stub },
    ],
  })
  await router.push('/combustible/despachos')
  const wrapper = mount(FuelDispatchCreateView, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return wrapper
}

type Wrapper = Awaited<ReturnType<typeof setup>>

/** Campos en el orden en que se llenan. */
function fields(wrapper: Wrapper) {
  const [plate, driverInput, gallons, odometer, meterStart, meterEnd] = wrapper.findAll('input')
  return {
    plate: plate!,
    driver: driverInput!,
    tank: wrapper.get('select'),
    gallons: gallons!,
    odometer: odometer!,
    meterStart: meterStart!,
    meterEnd: meterEnd!,
  }
}

async function choosePlate(wrapper: Wrapper, vehicle: FleetVehicle) {
  vehiclesMock.mockResolvedValue(page([vehicle]))
  await fields(wrapper).plate.setValue(vehicle.plate)
  await fields(wrapper).plate.trigger('blur')
  await flushPromises()
}

async function submit(wrapper: Wrapper) {
  await wrapper.get('form').trigger('submit')
  await flushPromises()
}

describe('FuelDispatchCreateView', () => {
  beforeEach(() => {
    vi.resetAllMocks()
    document.body.innerHTML = ''
    driversMock.mockResolvedValue(page([]))
    tanksMock.mockResolvedValue(
      page([
        fuelTank(1, { name: 'Regular', fuel_type: 'regular', fuel_type_label: 'Regular' }),
        fuelTank(2, { name: 'Diésel vacío', stock: '0.000' }),
        fuelTank(3, { name: 'Diésel lleno' }),
      ]),
    )
  })

  it('empieza con el foco en la placa', async () => {
    const wrapper = await setup()

    expect(document.activeElement).toBe(fields(wrapper).plate.element)
  })

  it('al elegir el vehículo propone su conductor y un tanque con su combustible', async () => {
    const wrapper = await setup()

    await choosePlate(wrapper, fleetVehicle(1))

    expect(fields(wrapper).driver.element.value).toBe('Carlos Alberto Rivas')
    expect(fields(wrapper).tank.element.value).toBe('3')
    expect(wrapper.findAll('option').map((option) => option.text())).not.toContain('Regular · Regular')
  })

  it('no propone un conductor inactivo y lo explica', async () => {
    const wrapper = await setup()

    await choosePlate(
      wrapper,
      fleetVehicle(1, { driver: { id: 9, external_id: 'CD-9', name: 'Óscar Pineda', is_active: false } }),
    )

    expect(fields(wrapper).driver.element.value).toBe('')
    expect(wrapper.text()).toContain('El conductor asignado, Óscar Pineda, está inactivo.')
  })

  it('avisa si no hay tanques de su combustible', async () => {
    const wrapper = await setup()

    await choosePlate(wrapper, fleetVehicle(1, { fuel_type: 'special', fuel_type_label: 'Especial' }))

    expect(wrapper.text()).toContain('No hay tanques activos de especial.')
  })

  it('muestra el costo estimado solo con galones válidos', async () => {
    const wrapper = await setup()
    await choosePlate(wrapper, fleetVehicle(1))

    await fields(wrapper).gallons.setValue('15.5')
    expect(wrapper.get('[data-testid="estimate"]').text()).toContain('$58.9000')

    await fields(wrapper).gallons.setValue('0')
    expect(wrapper.get('[data-testid="estimate"]').text()).toBe('')
  })

  it('guarda, muestra el aviso de rendimiento y queda listo para el siguiente', async () => {
    createMock.mockResolvedValue({
      dispatch: fuelDispatch(7),
      warnings: [{ code: 'EFFICIENCY_OUT_OF_RANGE', message: 'El rendimiento está fuera del rango.' }],
    })
    const wrapper = await setup()
    await choosePlate(wrapper, fleetVehicle(1))
    await fields(wrapper).gallons.setValue(' 15.5 ')
    await fields(wrapper).odometer.setValue('184500')
    await submit(wrapper)

    expect(createMock).toHaveBeenCalledWith({
      fleet_vehicle_id: 1,
      driver_id: 1,
      fuel_tank_id: 3,
      gallons: '15.5',
      odometer: '184500',
      meter_start: null,
      meter_end: null,
    })
    const saved = wrapper.get('[data-testid="saved"]')
    expect(saved.text()).toContain('15.500 gal')
    expect(saved.get('a').attributes('href')).toBe('/combustible/despachos/7')
    expect(wrapper.text()).toContain('El rendimiento está fuera del rango.')
    expect(fields(wrapper).plate.element.value).toBe('')
    expect(fields(wrapper).gallons.element.value).toBe('')
    expect(document.activeElement).toBe(fields(wrapper).plate.element)
    expect(tanksMock).toHaveBeenCalledTimes(2)
  })

  it('permite cambiar el conductor y enviar las lecturas del medidor', async () => {
    createMock.mockResolvedValue({ dispatch: fuelDispatch(7), warnings: [] })
    const wrapper = await setup()
    await choosePlate(wrapper, fleetVehicle(1))

    driversMock.mockResolvedValue(page([driver(5)]))
    await fields(wrapper).driver.setValue('maría')
    await fields(wrapper).driver.trigger('blur')
    await flushPromises()
    expect(wrapper.text()).toContain('El asignado es Carlos Alberto Rivas.')

    await fields(wrapper).meterStart.setValue('100')
    await fields(wrapper).meterEnd.setValue('115.5')
    await submit(wrapper)

    expect(createMock).toHaveBeenCalledWith(
      expect.objectContaining({ driver_id: 5, meter_start: '100', meter_end: '115.5' }),
    )
  })

  it.each([
    ['fleet_vehicle_id', 0],
    ['driver_id', 1],
    ['gallons', 2],
    ['odometer', 3],
    ['meter_start', 4],
    ['meter_end', 5],
  ])('muestra el error de %s en su campo y conserva lo escrito', async (field, index) => {
    createMock.mockRejectedValue(
      new ApiError(422, 'VALIDATION_ERROR', 'Datos no válidos.', [{ field, message: `Error de ${field}` }]),
    )
    const wrapper = await setup()
    await fields(wrapper).gallons.setValue('15.5')
    await submit(wrapper)

    expect(wrapper.findAll('input')[index]!.classes()).toContain('is-invalid')
    expect(wrapper.text()).toContain(`Error de ${field}`)
    expect(fields(wrapper).gallons.element.value).toBe('15.5')
    expect(document.activeElement).toBe(wrapper.findAll('input')[index]!.element)
  })

  it('un tanque desactivado se marca en el campo del tanque', async () => {
    createMock.mockRejectedValue(new ApiError(409, 'FUEL_TANK_INACTIVE', 'El tanque está desactivado.'))
    const wrapper = await setup()

    await submit(wrapper)

    expect(fields(wrapper).tank.classes()).toContain('is-invalid')
  })
})
