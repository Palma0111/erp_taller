<script setup lang="ts">
import { watch } from 'vue'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppPagination from '@/components/ui/AppPagination.vue'
import ModuleLink from '@/components/ui/ModuleLink.vue'
import { useRequest } from '@/composables/useRequest'
import { listStockMovements } from '@/services/products'
import { formatDateTime, formatMoney, formatQuantity, orDash } from '@/utils/format'

/**
 * Historial de existencias de un producto, del más reciente al más antiguo.
 * La vista llama a reload() después de una entrada o un ajuste.
 */
const props = defineProps<{
  productId: number
}>()

const { data: movements, loading, error, run } = useRequest(listStockMovements)

function load(page = 1): void {
  void run(props.productId, page)
}

watch(() => props.productId, () => load(1), { immediate: true })

/** Vuelve a la primera página, donde aparece el movimiento nuevo. */
function reload(): void {
  load(1)
}

defineExpose({ reload })

function isNegative(quantity: string): boolean {
  return quantity.trim().startsWith('-')
}

/** Cantidad con signo explícito: "+5", "−2". */
function signed(quantity: string): string {
  return isNegative(quantity) ? `−${formatQuantity(quantity.slice(1))}` : `+${formatQuantity(quantity)}`
}
</script>

<template>
  <section class="panel" aria-labelledby="movements-title">
    <header class="panel-header">
      <h2 id="movements-title" class="panel-title">Historial de existencias</h2>
    </header>

    <div v-if="error" class="panel-body">
      <AppAlert>
        <p class="mb-2">{{ error.message }}</p>
        <button type="button" class="btn btn-sm btn-outline-danger" @click="load(1)">
          Reintentar
        </button>
      </AppAlert>
    </div>

    <p v-else-if="!movements" class="empty-state mb-0">Cargando historial…</p>

    <p v-else-if="movements.data.length === 0" class="empty-state mb-0">
      Todavía no hay movimientos. La existencia empieza con una entrada.
    </p>

    <div v-else class="table-responsive" :class="{ 'is-loading': loading }">
      <table class="table">
        <thead>
          <tr>
            <th scope="col">Fecha</th>
            <th scope="col">Movimiento</th>
            <th scope="col" class="text-end">Cantidad</th>
            <th scope="col" class="text-end">Quedó</th>
            <th scope="col" class="d-none d-md-table-cell">Detalle</th>
            <th scope="col" class="d-none d-lg-table-cell">Registró</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="movement in movements.data" :key="movement.id">
            <td class="text-data text-nowrap">{{ formatDateTime(movement.created_at) }}</td>
            <td class="text-nowrap">{{ movement.type_label }}</td>
            <td
              class="text-data text-end text-nowrap fw-semibold"
              :class="isNegative(movement.quantity) ? 'movement-out' : 'movement-in'"
            >
              {{ signed(movement.quantity) }}
            </td>
            <td class="text-data text-end text-nowrap">{{ formatQuantity(movement.stock_after) }}</td>
            <td class="d-none d-md-table-cell">
              <ModuleLink
                v-if="movement.work_order"
                :to="{ name: 'work-order-detail', params: { id: movement.work_order.id } }"
                class="text-data"
              >
                {{ movement.work_order.folio }}
              </ModuleLink>
              <span v-else>{{ orDash(movement.reason) }}</span>
              <span v-if="movement.unit_cost !== null" class="d-block movement-cost text-data">
                {{ formatMoney(movement.unit_cost) }} c/u
              </span>
            </td>
            <td class="d-none d-lg-table-cell">{{ movement.creator.name }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="movements && !error && movements.meta.total > 0" class="panel-footer">
      <AppPagination
        :meta="movements.meta"
        items-label="movimientos"
        :disabled="loading"
        @change="load"
      />
    </div>
  </section>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.is-loading {
  opacity: 0.6;
  transition: opacity $transition-fast;
}

.movement-in {
  color: $color-success;
}

.movement-out {
  color: $color-danger;
}

.movement-cost {
  color: $color-steel;
  font-size: 0.875rem;
}
</style>
