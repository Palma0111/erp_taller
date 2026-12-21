<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, shallowRef } from 'vue'
import { RouterLink } from 'vue-router'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppIcon from '@/components/ui/AppIcon.vue'
import { usePermissions } from '@/composables/usePermissions'
import { useRequest } from '@/composables/useRequest'
import { useSubmit } from '@/composables/useSubmit'
import { useToast } from '@/composables/useToast'
import { listFleetSyncRuns, syncFleet } from '@/services/fuel'
import type { FleetSyncRun } from '@/types/fuel'
import { formatDateTime, formatTimeAgo } from '@/utils/format'
import { describeCounts } from './fleetSync'

/**
 * Última sincronización de la flota y, con fuel.manage, el botón para
 * sincronizar en el momento. Al terminar muestra qué cambió y avisa con
 * «synced» para que las listas se recarguen.
 */
const emit = defineEmits<{
  synced: [run: FleetSyncRun]
}>()

const toast = useToast()
const { can } = usePermissions()

const latest = shallowRef<FleetSyncRun | null>(null)
const { data: runs, error: loadError, run: loadRuns } = useRequest(listFleetSyncRuns)

async function loadLatest(): Promise<void> {
  const page = await loadRuns(1, 1)
  if (page) latest.value = page.data[0] ?? null
}

// «hace X» se refresca cada minuto.
const now = ref(Date.now())
let clock: ReturnType<typeof setInterval> | undefined

onMounted(() => {
  void loadLatest()
  clock = setInterval(() => (now.value = Date.now()), 60_000)
})

onBeforeUnmount(() => clearInterval(clock))

// Resultado de la sincronización hecha desde aquí; se quita al cerrar el aviso.
const result = shallowRef<FleetSyncRun | null>(null)
const { busy: syncing, error: syncError, submit } = useSubmit()

async function syncNow(): Promise<void> {
  let finished: FleetSyncRun | null = null
  const ok = await submit(async () => {
    finished = await syncFleet()
  })

  if (!ok || finished === null) {
    // 409: otra sincronización en curso; o el servidor no respondió.
    toast.error(syncError.value?.message ?? 'No se pudo sincronizar la flota.')
    return
  }

  const run: FleetSyncRun = finished
  latest.value = run
  now.value = Date.now()
  result.value = run
  if (run.status === 'succeeded') toast.success('Flota sincronizada.')
  emit('synced', run)
}
</script>

<template>
  <div class="sync-status">
    <div class="sync-line">
      <p class="sync-text mb-0" data-testid="fleet-sync-latest">
        <template v-if="latest">
          Última sincronización:
          <time :datetime="latest.started_at" :title="formatDateTime(latest.started_at)">
            {{ formatTimeAgo(latest.started_at, now) }}
          </time>
          <span class="sync-status-label" :class="`is-${latest.status}`">
            · {{ latest.status_label }}
          </span>
        </template>
        <template v-else-if="loadError">No se pudo leer la última sincronización.</template>
        <template v-else-if="runs">Todavía no se ha sincronizado la flota.</template>
        <template v-else>Leyendo la última sincronización…</template>
      </p>

      <button
        v-if="can('fuel.manage')"
        type="button"
        class="btn btn-sm btn-outline-secondary"
        :disabled="syncing"
        @click="syncNow"
      >
        <AppIcon name="refresh" :size="16" />
        {{ syncing ? 'Sincronizando…' : 'Sincronizar ahora' }}
      </button>
    </div>

    <AppAlert v-if="latest?.status === 'failed' && !result" class="mt-3">
      <p class="mb-0">La última sincronización falló: {{ latest.error }}</p>
    </AppAlert>

    <template v-if="result">
      <AppAlert v-if="result.status === 'failed'" class="mt-3">
        <p class="mb-1">La sincronización falló y no cambió nada.</p>
        <p class="mb-0">{{ result.error }}</p>
      </AppAlert>

      <AppAlert v-else-if="result.summary" variant="info" class="mt-3" data-testid="fleet-sync-result">
        <p class="mb-1">
          <strong>Vehículos:</strong> {{ describeCounts(result.summary.vehicles) }}.
        </p>
        <p class="mb-1">
          <strong>Conductores:</strong> {{ describeCounts(result.summary.drivers) }}.
        </p>
        <p v-if="result.skipped.length" class="mb-0">
          Hubo registros omitidos por datos incompletos;
          <RouterLink :to="{ name: 'fleet-sync-runs' }">mira el detalle en la bitácora</RouterLink>.
        </p>
      </AppAlert>
    </template>
  </div>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.sync-line {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: $space-2 $space-4;
}

.sync-text {
  color: $color-steel;
}

.sync-status-label {
  font-weight: 600;

  &.is-succeeded {
    color: $color-success;
  }

  &.is-failed {
    color: $color-danger;
  }
}
</style>
