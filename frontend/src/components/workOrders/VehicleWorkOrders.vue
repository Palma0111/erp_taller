<script setup lang="ts">
import { ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppIcon from '@/components/ui/AppIcon.vue'
import AppPagination from '@/components/ui/AppPagination.vue'
import { useRequest } from '@/composables/useRequest'
import { listWorkOrders } from '@/services/workOrders'
import { formatDate, formatMileage, formatMoney } from '@/utils/format'
import WorkOrderStatusBadge from './WorkOrderStatusBadge.vue'

/**
 * Historial de órdenes de un vehículo, de la más reciente a la más antigua.
 * La página es estado local: la URL del expediente ya identifica al vehículo.
 */
const props = defineProps<{
  vehicleId: number
}>()

const { data: orders, loading, error, run } = useRequest(listWorkOrders)
const page = ref(1)

function load(): void {
  run({ vehicleId: props.vehicleId, page: page.value })
}

watch(
  () => props.vehicleId,
  () => {
    orders.value = null
    page.value = 1
    load()
  },
  { immediate: true },
)

function goToPage(target: number): void {
  page.value = target
  load()
}

/** Vuelve a la primera página, donde aparece una orden recién abierta. */
function reload(): void {
  page.value = 1
  load()
}

defineExpose({ reload })
</script>

<template>
  <div v-if="error" class="panel-body">
    <AppAlert>
      <p class="mb-2">{{ error.message }}</p>
      <button type="button" class="btn btn-sm btn-outline-danger" @click="load">Reintentar</button>
    </AppAlert>
  </div>

  <p v-else-if="!orders" class="empty-state mb-0">Cargando órdenes…</p>

  <div v-else-if="orders.data.length === 0" class="empty-state">
    <AppIcon name="clipboard" :size="32" class="mb-2" />
    <p class="mb-0">Este vehículo aún no tiene órdenes de trabajo.</p>
  </div>

  <template v-else>
    <div class="table-responsive" :class="{ 'is-loading': loading }">
      <table class="table">
        <thead>
          <tr>
            <th scope="col">Folio</th>
            <th scope="col">Estado</th>
            <th scope="col" class="d-none d-sm-table-cell">Abierta</th>
            <th scope="col" class="d-none d-md-table-cell text-end">Km de entrada</th>
            <th scope="col" class="text-end">Total</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="order in orders.data" :key="order.id">
            <td class="text-nowrap">
              <RouterLink
                :to="{ name: 'work-order-detail', params: { id: order.id } }"
                class="text-data fw-semibold"
              >
                {{ order.folio }}
              </RouterLink>
            </td>
            <td><WorkOrderStatusBadge :status="order.status" /></td>
            <td class="d-none d-sm-table-cell text-data text-nowrap">{{ formatDate(order.created_at) }}</td>
            <td class="d-none d-md-table-cell text-data text-end text-nowrap">
              {{ formatMileage(order.mileage_in) }}
            </td>
            <td class="text-data text-end text-nowrap">{{ formatMoney(order.total) }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="panel-footer">
      <AppPagination :meta="orders.meta" items-label="órdenes" :disabled="loading" @change="goToPage" />
    </div>
  </template>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.is-loading {
  opacity: 0.6;
  transition: opacity $transition-fast;
}
</style>
