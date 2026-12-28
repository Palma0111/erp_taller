<script setup lang="ts">
import { computed, watch } from 'vue'
import { RouterLink, useRoute, useRouter, type LocationQueryRaw } from 'vue-router'
import FuelConsumptionTable from '@/components/fuel/FuelConsumptionTable.vue'
import FuelEfficiencyTable from '@/components/fuel/FuelEfficiencyTable.vue'
import FuelReconciliationTable from '@/components/fuel/FuelReconciliationTable.vue'
import AppAlert from '@/components/ui/AppAlert.vue'
import { useRequest } from '@/composables/useRequest'
import { useSubmit } from '@/composables/useSubmit'
import { useToast } from '@/composables/useToast'
import {
  getFuelConsumption,
  getFuelEfficiency,
  getFuelReconciliation,
  getFuelReportCsv,
} from '@/services/fuel'
import type { FuelReportPeriod } from '@/types/fuel'
import { downloadBlob } from '@/utils/download'

/**
 * Reportes de combustible. Todo queda en la URL
 * (?reporte=rendimiento&desde=2026-12-01&hasta=2026-12-15); sin fechas, el mes
 * en curso. El de rendimiento puede dejar solo los vehículos fuera de su
 * rango (&fuera_de_rango=1).
 */
const REPORTS = [
  { slug: 'consumo-vehiculo', label: 'Consumo por vehículo', name: 'consumption', groupBy: 'vehicle' },
  { slug: 'consumo-conductor', label: 'Consumo por conductor', name: 'consumption', groupBy: 'driver' },
  { slug: 'rendimiento', label: 'Rendimiento', name: 'efficiency' },
  { slug: 'conciliacion', label: 'Conciliación de tanques', name: 'reconciliation' },
] as const

type Report = (typeof REPORTS)[number]

const route = useRoute()
const router = useRouter()
const toast = useToast()

const current = computed<Report>(() => REPORTS.find(({ slug }) => slug === route.query.reporte) ?? REPORTS[0])

function localDate(date: Date): string {
  const pad = (value: number) => String(value).padStart(2, '0')
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}

function queryDate(name: string): string | null {
  const value = route.query[name]
  return typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) ? value : null
}

const period = computed<FuelReportPeriod>(() => {
  const today = new Date()
  return {
    from: queryDate('desde') ?? localDate(new Date(today.getFullYear(), today.getMonth(), 1)),
    to: queryDate('hasta') ?? localDate(today),
  }
})

const outOfRange = computed(() => current.value.name === 'efficiency' && route.query.fuera_de_rango === '1')

async function loadReport(report: Report, range: FuelReportPeriod, onlyOutOfRange: boolean) {
  switch (report.name) {
    case 'consumption':
      return { name: report.name, data: await getFuelConsumption(range, report.groupBy) }
    case 'efficiency':
      return { name: report.name, data: await getFuelEfficiency(range, onlyOutOfRange) }
    case 'reconciliation':
      return { name: report.name, data: await getFuelReconciliation(range) }
  }
}

const { data: result, loading, error: loadError, run } = useRequest(loadReport)

function reload(): void {
  void run(current.value, period.value, outOfRange.value)
}

watch([() => current.value.slug, () => period.value.from, () => period.value.to, outOfRange], reload, {
  immediate: true,
})

const loadMessage = computed(() => {
  const errors = loadError.value?.fieldErrors() ?? {}
  return errors.to ?? errors.from ?? loadError.value?.message
})

function reportQuery(report: Report): LocationQueryRaw {
  return { ...route.query, reporte: report === REPORTS[0] ? undefined : report.slug }
}

function setDate(name: 'desde' | 'hasta', event: Event): void {
  const value = (event.target as HTMLInputElement).value
  router.push({ query: { ...route.query, [name]: value || undefined } })
}

function setOutOfRange(event: Event): void {
  const checked = (event.target as HTMLInputElement).checked
  router.push({ query: { ...route.query, fuera_de_rango: checked ? '1' : undefined } })
}

const { busy: exporting, error: exportError, submit } = useSubmit()

async function exportCsv(): Promise<void> {
  const report = current.value
  const { from, to } = period.value
  const onlyOutOfRange = outOfRange.value
  const done = await submit(async () => {
    const csv = await getFuelReportCsv(report.name, { from, to }, {
      groupBy: 'groupBy' in report ? report.groupBy : undefined,
      outOfRange: onlyOutOfRange,
    })
    downloadBlob(csv, `combustible-${report.slug}_${from}_${to}.csv`)
  })
  if (!done) toast.error(exportError.value?.message ?? 'No se pudo exportar el reporte.')
}
</script>

<template>
  <div class="panel">
    <div class="panel-header report-controls">
      <nav class="report-options" aria-label="Reportes">
        <RouterLink
          v-for="report in REPORTS"
          :key="report.slug"
          :to="{ query: reportQuery(report) }"
          class="btn btn-sm"
          :class="report === current ? 'btn-secondary' : 'btn-outline-secondary'"
          :aria-current="report === current ? 'page' : undefined"
        >
          {{ report.label }}
        </RouterLink>
      </nav>
      <div class="report-period">
        <div v-if="current.name === 'efficiency'" class="form-check report-check">
          <input
            id="report-out-of-range"
            class="form-check-input"
            type="checkbox"
            :checked="outOfRange"
            @change="setOutOfRange"
          />
          <label class="form-check-label" for="report-out-of-range">Solo fuera de rango</label>
        </div>
        <div>
          <label for="report-from" class="report-label">Desde</label>
          <input
            id="report-from"
            type="date"
            class="form-control form-control-sm"
            :value="period.from"
            @change="setDate('desde', $event)"
          />
        </div>
        <div>
          <label for="report-to" class="report-label">Hasta</label>
          <input
            id="report-to"
            type="date"
            class="form-control form-control-sm"
            :value="period.to"
            @change="setDate('hasta', $event)"
          />
        </div>
        <button
          type="button"
          class="btn btn-sm btn-outline-secondary"
          :disabled="exporting || loading || !result?.data.rows.length || loadError !== null"
          @click="exportCsv"
        >
          {{ exporting ? 'Exportando…' : 'Exportar CSV' }}
        </button>
      </div>
    </div>

    <div v-if="loadError" class="panel-body">
      <AppAlert>
        <p class="mb-2">{{ loadMessage }}</p>
        <button type="button" class="btn btn-sm btn-outline-danger" @click="reload">Reintentar</button>
      </AppAlert>
    </div>

    <p v-else-if="!result" class="empty-state mb-0">Cargando reporte…</p>

    <p v-else-if="result.data.rows.length === 0" class="empty-state mb-0">
      {{
        result.name === 'reconciliation'
          ? 'Ningún tanque tenía movimientos al terminar el período.'
          : outOfRange
            ? 'Ningún vehículo se salió de su rango en el período.'
            : 'No hubo despachos en el período.'
      }}
    </p>

    <template v-else>
      <div class="table-responsive" :class="{ 'is-loading': loading }">
        <FuelConsumptionTable v-if="result.name === 'consumption'" :report="result.data" />
        <FuelEfficiencyTable v-else-if="result.name === 'efficiency'" :report="result.data" />
        <FuelReconciliationTable v-else :report="result.data" />
      </div>
      <p class="panel-footer report-note">
        <template v-if="result.name === 'consumption'">No incluye los despachos anulados.</template>
        <template v-else-if="result.name === 'efficiency'">
          Kilómetros desde el despacho anterior, aunque sea de antes del período, entre los galones. El rango
          normal es el esperado ±{{ result.data.tolerance }} %. El primer despacho de un vehículo no se puede
          medir.
        </template>
        <template v-else>En galones. Los despachos van sin los anulados.</template>
      </p>
    </template>
  </div>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.report-controls {
  display: flex;
  flex-wrap: wrap;
  align-items: end;
  justify-content: space-between;
  gap: $space-3;
}

.report-options,
.report-period {
  display: flex;
  flex-wrap: wrap;
  align-items: end;
  gap: $space-2;
}

.report-check {
  margin-bottom: $space-1;
  margin-right: $space-3;
}

.report-label {
  margin-bottom: $space-1;
  color: $color-steel;
  font-size: 0.8125rem;
}

.report-note {
  margin: 0;
  color: $color-steel;
  font-size: 0.875rem;
}

.is-loading {
  opacity: 0.6;
  transition: opacity $transition-fast;
}
</style>
