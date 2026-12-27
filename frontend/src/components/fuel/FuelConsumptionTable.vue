<script setup lang="ts">
import { RouterLink } from 'vue-router'
import type { FuelConsumptionReport, FuelConsumptionRow } from '@/types/fuel'
import { formatFuelMoney, formatGallons } from '@/utils/format'

/**
 * Consumo del período, del que más gastó al que menos. Sin permiso para ver
 * costos, no hay columna de costo. Cada nombre lleva a sus
 * despachos vigentes del mismo período, que son los que suma la fila.
 */
const props = defineProps<{
  report: FuelConsumptionReport
}>()

function dispatchesLink(row: FuelConsumptionRow) {
  const { from, to } = props.report
  const filter = row.vehicle ? { vehiculo: row.vehicle.id } : { conductor: row.driver?.id }
  return { name: 'fuel-dispatches', query: { desde: from, hasta: to, anulados: '0', ...filter } }
}
</script>

<template>
  <table class="table">
    <thead>
      <tr>
        <th scope="col">{{ report.group_by === 'vehicle' ? 'Vehículo' : 'Conductor' }}</th>
        <th scope="col" class="d-none d-md-table-cell text-end">Despachos</th>
        <th scope="col" class="text-end">Galones</th>
        <th v-if="report.totals.total !== null" scope="col" class="text-end">Costo</th>
      </tr>
    </thead>
    <tbody>
      <tr v-for="row in report.rows" :key="row.vehicle?.id ?? row.driver?.id">
        <td>
          <RouterLink :to="dispatchesLink(row)" :class="{ 'text-data': row.vehicle }">
            {{ row.vehicle?.plate ?? row.driver?.name }}
          </RouterLink>
          <span v-if="row.vehicle" class="vehicle-model">
            {{ [row.vehicle.brand, row.vehicle.model].filter(Boolean).join(' ') }}
          </span>
        </td>
        <td class="d-none d-md-table-cell text-data text-end">{{ row.dispatches }}</td>
        <td class="text-data text-end">{{ formatGallons(row.gallons) }}</td>
        <td v-if="row.total !== null" class="text-data text-end">{{ formatFuelMoney(row.total) }}</td>
      </tr>
    </tbody>
    <tfoot>
      <tr>
        <th scope="row">Total</th>
        <td class="d-none d-md-table-cell text-data text-end">{{ report.totals.dispatches }}</td>
        <td class="text-data text-end">{{ formatGallons(report.totals.gallons) }}</td>
        <td v-if="report.totals.total !== null" class="text-data text-end">{{ formatFuelMoney(report.totals.total) }}</td>
      </tr>
    </tfoot>
  </table>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.vehicle-model {
  display: block;
  color: $color-steel;
  font-size: 0.8125rem;
}

tfoot {
  border-top: 2px solid $color-line;
  font-weight: 600;
}
</style>
