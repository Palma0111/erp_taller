<script setup lang="ts">
import { watch } from 'vue'
import AppAlert from '@/components/ui/AppAlert.vue'
import { useRequest } from '@/composables/useRequest'
import { listFuelDispatches } from '@/services/fuel'
import { formatDateTime, formatGallons, formatMileage, formatQuantity, orDash } from '@/utils/format'

/** Últimos despachos de un vehículo de la flota, del más reciente al más antiguo. */
const props = withDefaults(
  defineProps<{
    vehicleId: number
    limit?: number
  }>(),
  { limit: 5 },
)

const { data: dispatches, error, run } = useRequest(listFuelDispatches)

function load(): void {
  void run({ fleetVehicleId: props.vehicleId, perPage: props.limit })
}

watch(() => props.vehicleId, load, { immediate: true })
</script>

<template>
  <section class="panel" aria-labelledby="fleet-dispatches-title">
    <header class="panel-header">
      <h2 id="fleet-dispatches-title" class="panel-title">Últimos despachos</h2>
    </header>

    <div v-if="error" class="panel-body">
      <AppAlert>
        <p class="mb-2">{{ error.message }}</p>
        <button type="button" class="btn btn-sm btn-outline-danger" @click="load">Reintentar</button>
      </AppAlert>
    </div>

    <p v-else-if="!dispatches" class="empty-state mb-0">Cargando despachos…</p>

    <p v-else-if="dispatches.data.length === 0" class="empty-state mb-0">
      Este vehículo todavía no tiene despachos.
    </p>

    <div v-else class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th scope="col">Fecha</th>
            <th scope="col" class="text-end">Galones</th>
            <th scope="col" class="d-none d-sm-table-cell text-end">Kilometraje</th>
            <th scope="col" class="d-none d-md-table-cell text-end">km/gal</th>
            <th scope="col" class="d-none d-lg-table-cell">Conductor</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="dispatch in dispatches.data"
            :key="dispatch.id"
            :class="{ 'dispatch-voided': dispatch.is_voided }"
          >
            <td class="text-data text-nowrap">
              {{ formatDateTime(dispatch.dispatched_at) }}
              <span v-if="dispatch.is_voided" class="dispatch-voided-label">Anulado</span>
            </td>
            <td class="text-data text-end">{{ formatGallons(dispatch.gallons) }}</td>
            <td class="d-none d-sm-table-cell text-data text-end text-nowrap">
              {{ formatMileage(dispatch.odometer) }}
            </td>
            <td class="d-none d-md-table-cell text-data text-end">
              {{ dispatch.km_per_gallon === null ? '—' : formatQuantity(dispatch.km_per_gallon) }}
            </td>
            <td class="d-none d-lg-table-cell">{{ orDash(dispatch.driver.name) }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.dispatch-voided td {
  color: $color-steel;
  text-decoration: line-through;
}

.dispatch-voided-label {
  display: inline-block;
  margin-left: $space-2;
  color: $color-danger;
  font-size: 0.75rem;
  font-weight: 600;
  text-decoration: none;
}
</style>
