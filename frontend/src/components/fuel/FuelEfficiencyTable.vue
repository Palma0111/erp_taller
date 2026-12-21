<script setup lang="ts">
import { RouterLink } from 'vue-router'
import type { FuelEfficiencyReport } from '@/types/fuel'
import { formatGallons, formatMileage, formatQuantity } from '@/utils/format'

/** Rendimiento por vehículo; se resaltan los que se salen del rango. */
defineProps<{
  report: FuelEfficiencyReport
}>()
</script>

<template>
  <table class="table">
    <thead>
      <tr>
        <th scope="col">Vehículo</th>
        <th scope="col" class="d-none d-lg-table-cell text-end">Recorrido</th>
        <th scope="col" class="d-none d-lg-table-cell text-end">Galones medidos</th>
        <th scope="col" class="text-end">km/gal</th>
        <th scope="col" class="d-none d-md-table-cell text-end">Esperado</th>
        <th scope="col">Resultado</th>
      </tr>
    </thead>
    <tbody>
      <tr v-for="row in report.rows" :key="row.vehicle.id">
        <td>
          <RouterLink :to="{ name: 'fleet-vehicle-detail', params: { id: row.vehicle.id } }" class="text-data">
            {{ row.vehicle.plate }}
          </RouterLink>
        </td>
        <td class="d-none d-lg-table-cell text-data text-end">
          {{ row.distance === null ? '—' : formatMileage(row.distance) }}
        </td>
        <td class="d-none d-lg-table-cell text-data text-end">
          {{ row.gallons === null ? '—' : formatGallons(row.gallons) }}
        </td>
        <td class="text-data text-end">
          {{ row.km_per_gallon === null ? '—' : formatQuantity(row.km_per_gallon) }}
        </td>
        <td class="d-none d-md-table-cell text-data text-end">
          {{ row.expected === null ? '—' : formatQuantity(row.expected) }}
        </td>
        <td>
          <span :class="`efficiency-${row.status}`">{{ row.status_label }}</span>
          <span v-if="row.min !== null && row.max !== null" class="efficiency-range">
            {{ formatQuantity(row.min) }} a {{ formatQuantity(row.max) }}
          </span>
        </td>
      </tr>
    </tbody>
  </table>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.efficiency-below {
  color: $color-danger;
  font-weight: 600;
}

.efficiency-above {
  color: $color-warning-text;
  font-weight: 600;
}

.efficiency-unknown {
  color: $color-steel;
}

.efficiency-range {
  display: block;
  color: $color-steel;
  font-size: 0.8125rem;
}
</style>
