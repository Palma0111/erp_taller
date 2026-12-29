<script setup lang="ts">
import { inject, ref, watch } from 'vue'
import { describeCounts, FLEET_SYNC_VERSION } from '@/components/fleet/fleetSync'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppPagination from '@/components/ui/AppPagination.vue'
import { useRequest } from '@/composables/useRequest'
import { listFleetSyncRuns } from '@/services/fuel'
import type { FleetSyncRun } from '@/types/fuel'
import { formatDateTime } from '@/utils/format'

/** Bitácora de sincronizaciones, de la más reciente a la más antigua. */
const { data: runs, loading, error, run } = useRequest(listFleetSyncRuns)
const currentPage = ref(1)

function load(page = currentPage.value): void {
  currentPage.value = page
  void run(page)
}

load(1)
watch(inject(FLEET_SYNC_VERSION, ref(0)), () => load(1))

function origin(item: FleetSyncRun): string {
  return item.triggered_by ? `${item.trigger_label} · ${item.triggered_by.name}` : item.trigger_label
}

const SKIPPED_TYPES = { vehicle: 'Vehículo', driver: 'Conductor' } as const
</script>

<template>
  <section class="panel" aria-labelledby="sync-runs-title">
    <header class="panel-header">
      <h2 id="sync-runs-title" class="panel-title">Bitácora de sincronizaciones</h2>
    </header>

    <div v-if="error" class="panel-body">
      <AppAlert>
        <p class="mb-2">{{ error.message }}</p>
        <button type="button" class="btn btn-sm btn-outline-danger" @click="load()">Reintentar</button>
      </AppAlert>
    </div>

    <p v-else-if="!runs" class="empty-state mb-0">Cargando bitácora…</p>

    <p v-else-if="runs.data.length === 0" class="empty-state mb-0">
      Todavía no hay sincronizaciones. La tarea programada corre cada hora.
    </p>

    <ol v-else class="sync-runs" :class="{ 'is-loading': loading }">
      <li v-for="item in runs.data" :key="item.id" class="sync-run">
        <div class="sync-run-head">
          <span class="sync-run-status" :class="`is-${item.status}`">{{ item.status_label }}</span>
          <time class="text-data" :datetime="item.started_at">{{ formatDateTime(item.started_at) }}</time>
          <span class="sync-run-origin">{{ origin(item) }}</span>
        </div>

        <p v-if="item.error" class="sync-run-error mb-0">{{ item.error }}</p>

        <dl v-if="item.summary" class="sync-run-summary mb-0">
          <div>
            <dt>Vehículos</dt>
            <dd>{{ describeCounts(item.summary.vehicles) }}</dd>
          </div>
          <div>
            <dt>Conductores</dt>
            <dd>{{ describeCounts(item.summary.drivers) }}</dd>
          </div>
        </dl>

        <details v-if="item.skipped.length" class="sync-run-skipped">
          <summary>{{ item.skipped.length }} {{ item.skipped.length === 1 ? 'omitido' : 'omitidos' }}: por qué</summary>
          <ul class="mb-0">
            <li v-for="(skipped, index) in item.skipped" :key="index">
              {{ SKIPPED_TYPES[skipped.type] }}
              <span class="text-data">{{ skipped.external_id ?? 'sin identificador' }}</span>:
              {{ skipped.problems.join(' ') }}
            </li>
          </ul>
        </details>
      </li>
    </ol>

    <div v-if="runs && !error && runs.meta.total > 0" class="panel-footer">
      <AppPagination :meta="runs.meta" items-label="sincronizaciones" :disabled="loading" @change="load" />
    </div>
  </section>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.is-loading {
  opacity: 0.6;
  transition: opacity $transition-fast;
}

.sync-runs {
  margin: 0;
  padding: 0;
  list-style: none;
}

.sync-run {
  padding: $space-3 $space-4;
  border-bottom: 1px solid $color-line;

  &:last-child {
    border-bottom: 0;
  }
}

.sync-run-head {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: $space-1 $space-3;
}

.sync-run-status {
  font-weight: 600;

  &.is-succeeded {
    color: $color-success;
  }

  &.is-failed {
    color: $color-danger;
  }

  &.is-running {
    color: $color-warning-text;
  }
}

.sync-run-origin {
  color: $color-steel;
  font-size: 0.875rem;
}

.sync-run-error {
  margin-top: $space-2;
  color: $color-danger;
}

.sync-run-summary {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
  gap: $space-2 $space-5;
  margin-top: $space-2;
  font-size: 0.875rem;

  dt {
    color: $color-steel;
    font-weight: 600;
  }

  dd {
    margin: 0;
  }
}

.sync-run-skipped {
  margin-top: $space-2;
  font-size: 0.875rem;

  summary {
    color: $color-warning-text;
    font-weight: 600;
    cursor: pointer;
  }
}
</style>
