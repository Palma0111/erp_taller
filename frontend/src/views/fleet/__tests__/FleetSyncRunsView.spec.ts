import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import { FLEET_SYNC_VERSION } from '@/components/fleet/fleetSync'
import { syncRun } from '@/components/fuel/__tests__/fixtures'
import { page } from '@/components/inventory/__tests__/fixtures'
import { listFleetSyncRuns } from '@/services/fuel'
import FleetSyncRunsView from '../FleetSyncRunsView.vue'

vi.mock('@/services/fuel', () => ({ listFleetSyncRuns: vi.fn() }))

const listMock = vi.mocked(listFleetSyncRuns)

async function setup() {
  const syncVersion = ref(0)
  const wrapper = mount(FleetSyncRunsView, { global: { provide: { [FLEET_SYNC_VERSION]: syncVersion } } })
  await flushPromises()
  return { wrapper, syncVersion }
}

describe('FleetSyncRunsView', () => {
  beforeEach(() => {
    listMock.mockReset()
    listMock.mockResolvedValue(page([]))
  })

  it('muestra cada sincronización con su origen, resultado y conteos', async () => {
    listMock.mockResolvedValue(
      page([
        syncRun(2, {
          trigger: 'manual',
          trigger_label: 'Manual',
          triggered_by: { id: 1, name: 'Anderson' },
          summary: {
            vehicles: { created: 15, updated: 0, reactivated: 0, deactivated: 0, skipped: 1 },
            drivers: { created: 10, updated: 0, reactivated: 0, deactivated: 0, skipped: 0 },
          },
          skipped: [{ type: 'vehicle', external_id: 'FL-0017', problems: ['El combustible «glp» no es diésel, regular ni especial.'] }],
        }),
        syncRun(1, { status: 'failed', status_label: 'Fallida', summary: null, error: 'El proveedor no respondió.' }),
      ]),
    )

    const { wrapper } = await setup()
    const items = wrapper.findAll('.sync-run')

    expect(items[0]!.text()).toContain('Correcta')
    expect(items[0]!.text()).toContain('Manual · Anderson')
    expect(items[0]!.text()).toContain('15 creados, 0 actualizados, 0 reactivados, 0 desactivados, 1 omitido')
    expect(items[0]!.get('details').text()).toContain('1 omitido: por qué')
    expect(items[0]!.get('details').text()).toContain('Vehículo FL-0017: El combustible «glp» no es diésel, regular ni especial.')
    expect(items[1]!.text()).toContain('Fallida')
    expect(items[1]!.text()).toContain('Automática')
    expect(items[1]!.get('.sync-run-error').text()).toBe('El proveedor no respondió.')
    expect(items[1]!.find('dl').exists()).toBe(false)
  })

  it('avisa si todavía no hay sincronizaciones', async () => {
    const { wrapper } = await setup()

    expect(wrapper.text()).toContain('Todavía no hay sincronizaciones.')
  })

  it('vuelve a la primera página después de sincronizar', async () => {
    const { syncVersion } = await setup()

    syncVersion.value++
    await flushPromises()

    expect(listMock).toHaveBeenLastCalledWith(1)
    expect(listMock).toHaveBeenCalledTimes(2)
  })
})
