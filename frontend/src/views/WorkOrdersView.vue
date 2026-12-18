<script setup lang="ts">
import { computed, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppPagination from '@/components/ui/AppPagination.vue'
import ModuleLink from '@/components/ui/ModuleLink.vue'
import WorkOrderStatusBadge from '@/components/workOrders/WorkOrderStatusBadge.vue'
import { useRequest } from '@/composables/useRequest'
import { WORK_ORDER_STATUSES, workOrderStatusFromSlug, workOrderStatusInfo } from '@/config/workOrderStatus'
import { listWorkOrders } from '@/services/workOrders'
import { formatDate, formatMoney } from '@/utils/format'

const route = useRoute()
const router = useRouter()

// Página, estado y atrasadas viven en la URL (?estado=en_proceso&atrasadas=1&pagina=2)
// para que "atrás" los conserve. Un estado desconocido en la URL se ignora.
// El Panel enlaza aquí con esos mismos filtros.
const { data: orders, loading, error: loadError, run: load } = useRequest(listWorkOrders)

const currentPage = computed(() => {
  const page = Number(route.query.pagina)
  return Number.isInteger(page) && page > 1 ? page : 1
})

const currentStatus = computed(() => workOrderStatusFromSlug(route.query.estado))
const overdueOnly = computed(() => route.query.atrasadas === '1')

function reload(): void {
  load({
    status: currentStatus.value,
    page: currentPage.value,
    // Solo cuando filtra: sin él, la petición queda como siempre.
    ...(overdueOnly.value ? { overdue: true } : {}),
  })
}

watch([currentPage, currentStatus, overdueOnly], reload, { immediate: true })

function goToPage(page: number): void {
  router.push({ query: { ...route.query, pagina: page > 1 ? String(page) : undefined } })
}

// Cambiar el filtro vuelve a la primera página.
function onStatusChange(event: Event): void {
  const slug = (event.target as HTMLSelectElement).value
  router.push({ query: { ...route.query, estado: slug || undefined, pagina: undefined } })
}

function onOverdueChange(event: Event): void {
  const checked = (event.target as HTMLInputElement).checked
  router.push({ query: { ...route.query, atrasadas: checked ? '1' : undefined, pagina: undefined } })
}

const selectedSlug = computed(() =>
  currentStatus.value ? workOrderStatusInfo(currentStatus.value).slug : '',
)
</script>

<template>
  <section aria-labelledby="work-orders-title">
    <header class="page-header">
      <div>
        <h1 id="work-orders-title" class="page-title">Órdenes de trabajo</h1>
        <p class="page-subtitle">Trabajos sobre los vehículos, de la más reciente a la más antigua.</p>
      </div>
    </header>

    <div class="panel">
      <div class="panel-header">
        <div class="status-filter">
          <label for="work-order-status-filter" class="form-label mb-0">Estado</label>
          <select
            id="work-order-status-filter"
            class="form-select"
            :value="selectedSlug"
            @change="onStatusChange"
          >
            <option value="">Todos</option>
            <option v-for="status in WORK_ORDER_STATUSES" :key="status.value" :value="status.slug">
              {{ status.label }}
            </option>
          </select>
        </div>
        <div class="form-check mb-0">
          <input
            id="filter-overdue"
            class="form-check-input"
            type="checkbox"
            :checked="overdueOnly"
            @change="onOverdueChange"
          />
          <label class="form-check-label" for="filter-overdue">Solo atrasadas</label>
        </div>
      </div>

      <div v-if="loadError" class="panel-body">
        <AppAlert>
          <p class="mb-2">{{ loadError.message }}</p>
          <button type="button" class="btn btn-sm btn-outline-danger" @click="reload">
            Reintentar
          </button>
        </AppAlert>
      </div>

      <p v-else-if="!orders" class="empty-state mb-0">Cargando órdenes…</p>

      <p v-else-if="orders.data.length === 0 && overdueOnly" class="empty-state mb-0">
        No hay órdenes atrasadas{{ currentStatus ? ` en estado «${workOrderStatusInfo(currentStatus).label}»` : '' }}.
        Una orden se atrasa cuando pasa su fecha prometida sin entregarse.
      </p>

      <p v-else-if="orders.data.length === 0 && currentStatus" class="empty-state mb-0">
        No hay órdenes en estado «{{ workOrderStatusInfo(currentStatus).label }}».
      </p>

      <p v-else-if="orders.data.length === 0" class="empty-state mb-0">
        Aún no hay órdenes de trabajo. Se abren desde el expediente del vehículo: búscalo por placa
        o entra desde la ficha de su cliente.
      </p>

      <div v-else class="table-responsive" :class="{ 'is-loading': loading }">
        <table class="table">
          <thead>
            <tr>
              <th scope="col">Folio</th>
              <th scope="col" class="d-none d-sm-table-cell">Placa</th>
              <th scope="col" class="d-none d-md-table-cell">Cliente</th>
              <th scope="col">Estado</th>
              <th scope="col" class="d-none d-lg-table-cell">Abierta</th>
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
                <!-- En móvil la placa va bajo el folio para que quepan estado y total. -->
                <div class="d-sm-none mt-1">
                  <RouterLink
                    :to="{ name: 'vehicle-record', params: { id: order.vehicle.id } }"
                    class="plate"
                    :aria-label="`Expediente del vehículo ${order.vehicle.plate}`"
                  >
                    {{ order.vehicle.plate }}
                  </RouterLink>
                </div>
              </td>
              <td class="d-none d-sm-table-cell">
                <RouterLink
                  :to="{ name: 'vehicle-record', params: { id: order.vehicle.id } }"
                  class="plate"
                  :aria-label="`Expediente del vehículo ${order.vehicle.plate}`"
                >
                  {{ order.vehicle.plate }}
                </RouterLink>
              </td>
              <td class="d-none d-md-table-cell">
                <ModuleLink :to="{ name: 'client-detail', params: { id: order.client.id } }">
                  {{ order.client.name }}
                </ModuleLink>
              </td>
              <td><WorkOrderStatusBadge :status="order.status" /></td>
              <td class="d-none d-lg-table-cell text-data text-nowrap">
                {{ formatDate(order.created_at) }}
              </td>
              <td class="text-data text-end text-nowrap">{{ formatMoney(order.total) }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="orders && !loadError" class="panel-footer">
        <AppPagination
          :meta="orders.meta"
          items-label="órdenes"
          :disabled="loading"
          @change="goToPage"
        />
      </div>
    </div>
  </section>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.is-loading {
  opacity: 0.6;
  transition: opacity $transition-fast;
}

.status-filter {
  display: flex;
  align-items: center;
  gap: $space-3;
  width: 100%;
  max-width: 280px;
}
</style>
