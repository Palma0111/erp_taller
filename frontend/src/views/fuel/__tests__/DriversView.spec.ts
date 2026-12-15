import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { FLEET_SYNC_VERSION } from '@/components/fuel/fleetSync'
import { driver } from '@/components/fuel/__tests__/fixtures'
import { page } from '@/components/inventory/__tests__/fixtures'
import { signInAs } from '@/composables/__tests__/session'
import { listDrivers } from '@/services/fuel'
import DriversView from '../DriversView.vue'

vi.mock('@/services/fuel', () => ({ listDrivers: vi.fn() }))

const listMock = vi.mocked(listDrivers)

async function setup(url = '/combustible/conductores') {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/combustible/conductores', name: 'fuel-drivers', component: DriversView }],
  })
  await router.push(url)
  await router.isReady()
  const syncVersion = ref(0)
  const wrapper = mount(DriversView, { global: { plugins: [router], provide: { [FLEET_SYNC_VERSION]: syncVersion } } })
  await flushPromises()
  return { router, wrapper, syncVersion }
}

beforeEach(() => signInAs('mechanic'))

describe('DriversView', () => {
  beforeEach(() => {
    listMock.mockReset()
    listMock.mockResolvedValue(page([]))
  })

  it('lista nombre, licencia e identificador, y marca los inactivos', async () => {
    listMock.mockResolvedValue(
      page([driver(2), driver(10, { name: 'Óscar Mauricio Pineda', license_number: null, is_active: false })]),
    )

    const { wrapper } = await setup('/combustible/conductores?inactivos=1')
    const rows = wrapper.findAll('tbody tr')

    expect(rows[0]!.text()).toContain('María Elena Hernández')
    expect(rows[0]!.text()).toContain('LIC-0210-220791')
    expect(rows[0]!.text()).toContain('CD-0002')
    expect(rows[1]!.classes()).toContain('driver-inactive')
    expect(rows[1]!.text()).toContain('Inactivo')
    expect(rows[1]!.text()).toContain('—')
    expect(wrapper.text()).toContain('no se les puede asignar un despacho')
  })

  it('lee página, búsqueda y filtro de la URL', async () => {
    await setup('/combustible/conductores?buscar=maria&inactivos=1&pagina=2')

    expect(listMock).toHaveBeenCalledWith({ page: 2, search: 'maria', includeInactive: true })
  })

  it('el filtro de inactivos va a la URL', async () => {
    const { router, wrapper } = await setup('/combustible/conductores?pagina=2')

    await wrapper.get('#driver-filter-inactive').setValue(true)
    await flushPromises()

    expect(router.currentRoute.value.query).toEqual({ inactivos: '1' })
  })

  it('distingue una lista vacía de una búsqueda sin resultados', async () => {
    expect((await setup()).wrapper.text()).toContain('Aún no hay conductores activos.')
    expect((await setup('/combustible/conductores?buscar=zzz')).wrapper.text()).toContain(
      'Ningún conductor coincide con la búsqueda.',
    )
  })

  it('se recarga después de sincronizar', async () => {
    const { syncVersion } = await setup()

    syncVersion.value++
    await flushPromises()

    expect(listMock).toHaveBeenCalledTimes(2)
  })
})
