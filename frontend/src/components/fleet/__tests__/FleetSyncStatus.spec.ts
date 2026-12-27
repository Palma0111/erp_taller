import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { page } from '@/components/inventory/__tests__/fixtures'
import { signInAs } from '@/composables/__tests__/session'
import { useToast } from '@/composables/useToast'
import { ApiError } from '@/services/apiError'
import { listFleetSyncRuns, syncFleet } from '@/services/fuel'
import type { Role } from '@/types/auth'
import FleetSyncStatus from '../FleetSyncStatus.vue'
import { syncRun } from '@/components/fuel/__tests__/fixtures'

vi.mock('@/services/fuel', () => ({
  listFleetSyncRuns: vi.fn(),
  syncFleet: vi.fn(),
}))

const listMock = vi.mocked(listFleetSyncRuns)
const syncMock = vi.mocked(syncFleet)

async function mountAs(role: Role = 'admin') {
  await signInAs(role)
  const stub = { render: () => null }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: stub },
      { path: '/flota/sincronizaciones', name: 'fleet-sync-runs', component: stub },
    ],
  })
  await router.push('/')
  const wrapper = mount(FleetSyncStatus, { global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

function syncButton(wrapper: Awaited<ReturnType<typeof mountAs>>) {
  return wrapper.findAll('button').find((button) => button.text().includes('Sincronizar'))
}

describe('FleetSyncStatus', () => {
  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(new Date('2026-12-15T15:05:00Z'))
    listMock.mockReset()
    syncMock.mockReset()
    listMock.mockResolvedValue(page([syncRun(1)]))
  })

  afterEach(() => vi.useRealTimers())

  it('muestra hace cuánto fue la última sincronización y su resultado', async () => {
    const wrapper = await mountAs()

    expect(listMock).toHaveBeenCalledWith(1, 1)
    expect(wrapper.get('[data-testid="fleet-sync-latest"]').text()).toBe(
      'Última sincronización: hace 5 minutos · Correcta',
    )
  })

  it('avisa si todavía no hay sincronizaciones', async () => {
    listMock.mockResolvedValue(page([]))

    const wrapper = await mountAs()

    expect(wrapper.text()).toContain('Todavía no se ha sincronizado la flota.')
  })

  it('muestra el error de la última sincronización fallida', async () => {
    listMock.mockResolvedValue(
      page([syncRun(1, { status: 'failed', status_label: 'Fallida', summary: null, error: 'El proveedor no respondió.' })]),
    )

    const wrapper = await mountAs()

    expect(wrapper.text()).toContain('La última sincronización falló: El proveedor no respondió.')
  })

  it.each<[Role, boolean]>([
    ['admin', true],
    ['reception', false],
    ['mechanic', false],
    ['inventory_manager', false],
    ['fuel_dispatcher', false],
  ])('%s ve «Sincronizar ahora»: %s', async (role, visible) => {
    const wrapper = await mountAs(role)

    expect(syncButton(wrapper) !== undefined).toBe(visible)
  })

  it('al sincronizar muestra lo creado, actualizado, desactivado y omitido, y avisa', async () => {
    syncMock.mockResolvedValue(
      syncRun(2, {
        trigger: 'manual',
        trigger_label: 'Manual',
        started_at: '2026-12-15T15:05:00+00:00',
        summary: {
          vehicles: { created: 1, updated: 2, reactivated: 0, deactivated: 1, skipped: 2 },
          drivers: { created: 0, updated: 1, reactivated: 0, deactivated: 0, skipped: 0 },
        },
        skipped: [{ type: 'vehicle', external_id: 'FL-0016', problems: ['No trae placa.'] }],
      }),
    )
    const wrapper = await mountAs()

    await syncButton(wrapper)!.trigger('click')
    await flushPromises()

    const result = wrapper.get('[data-testid="fleet-sync-result"]').text()
    expect(result).toContain('Vehículos: 1 creado, 2 actualizados, 0 reactivados, 1 desactivado, 2 omitidos.')
    expect(result).toContain('Conductores: 0 creados, 1 actualizado, 0 reactivados, 0 desactivados, 0 omitidos.')
    expect(result).toContain('mira el detalle en la bitácora')
    expect(wrapper.get('[data-testid="fleet-sync-latest"]').text()).toContain('hace un momento')
    expect(wrapper.emitted('synced')).toHaveLength(1)
    expect(useToast().toasts.value.at(-1)?.message).toBe('Flota sincronizada.')
  })

  it('una sincronización fallida muestra el error del proveedor', async () => {
    syncMock.mockResolvedValue(
      syncRun(2, { status: 'failed', status_label: 'Fallida', summary: null, error: 'El proveedor no respondió.' }),
    )
    const wrapper = await mountAs()

    await syncButton(wrapper)!.trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('La sincronización falló y no cambió nada.')
    expect(wrapper.text()).toContain('El proveedor no respondió.')
  })

  it('si ya hay otra en curso, avisa sin cambiar nada', async () => {
    syncMock.mockRejectedValue(new ApiError(409, 'FLEET_SYNC_IN_PROGRESS', 'Ya hay una sincronización en curso.'))
    const wrapper = await mountAs()

    await syncButton(wrapper)!.trigger('click')
    await flushPromises()

    expect(useToast().toasts.value.at(-1)?.variant).toBe('danger')
    expect(wrapper.emitted('synced')).toBeUndefined()
    expect(wrapper.find('[data-testid="fleet-sync-result"]').exists()).toBe(false)
  })
})
