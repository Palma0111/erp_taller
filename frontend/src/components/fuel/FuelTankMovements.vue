<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppPagination from '@/components/ui/AppPagination.vue'
import { useRequest } from '@/composables/useRequest'
import { listFuelMovements } from '@/services/fuel'
import { FUEL_MOVEMENT_TYPE_LABELS, type FuelMovement, type FuelMovementType } from '@/types/fuel'
import { formatDateTime, formatFuelMoney, formatGallons, formatSignedGallons, orDash } from '@/utils/format'

/**
 * Historial de un tanque, del más reciente al más antiguo, con filtro por
 * tipo. La vista llama a reload() después de una entrada o un ajuste.
 */
const props = defineProps<{
  tankId: number
}>()

const TYPES = Object.entries(FUEL_MOVEMENT_TYPE_LABELS) as [FuelMovementType, string][]

const type = ref<FuelMovementType | ''>('')
const { data: movements, loading, error, run } = useRequest(listFuelMovements)
// Sin permiso para ver costos, la API los manda en null.
const showCosts = computed(() => movements.value?.data.some((movement) => movement.unit_cost !== null) ?? false)

function load(page = 1): void {
  void run(props.tankId, { page, type: type.value || null })
}

watch([() => props.tankId, type], () => load(1), { immediate: true })

/** Vuelve a la primera página, donde aparece el movimiento nuevo. */
function reload(): void {
  load(1)
}

defineExpose({ reload })

function isNegative(quantity: string): boolean {
  return quantity.startsWith('-')
}

/** Lo que se anotó del movimiento: proveedor y factura, o el motivo. */
function detail(movement: FuelMovement): string {
  const invoice = movement.invoice_number ? `Factura ${movement.invoice_number}` : null
  return orDash([movement.supplier, invoice, movement.reason].filter(Boolean).join(' · '))
}
</script>

<template>
  <section class="panel" aria-labelledby="tank-movements-title">
    <header class="panel-header">
      <h2 id="tank-movements-title" class="panel-title">Historial de movimientos</h2>
      <div>
        <label for="movement-type-filter" class="visually-hidden">Tipo de movimiento</label>
        <select id="movement-type-filter" v-model="type" class="form-select form-select-sm">
          <option value="">Todos los movimientos</option>
          <option v-for="[value, label] in TYPES" :key="value" :value="value">{{ label }}</option>
        </select>
      </div>
    </header>

    <div v-if="error" class="panel-body">
      <AppAlert>
        <p class="mb-2">{{ error.message }}</p>
        <button type="button" class="btn btn-sm btn-outline-danger" @click="load(1)">Reintentar</button>
      </AppAlert>
    </div>

    <p v-else-if="!movements" class="empty-state mb-0">Cargando historial…</p>

    <p v-else-if="movements.data.length === 0 && type" class="empty-state mb-0">
      No hay movimientos de este tipo.
    </p>

    <p v-else-if="movements.data.length === 0" class="empty-state mb-0">
      Todavía no hay movimientos. La existencia empieza con una entrada.
    </p>

    <div v-else class="table-responsive" :class="{ 'is-loading': loading }">
      <table class="table">
        <thead>
          <tr>
            <th scope="col">Fecha</th>
            <th scope="col" class="d-none d-sm-table-cell">Movimiento</th>
            <th scope="col" class="text-end">Galones</th>
            <th v-if="showCosts" scope="col" class="d-none d-xl-table-cell text-end">Costo/gal y total</th>
            <th scope="col" class="text-end">Quedó</th>
            <th scope="col" class="d-none d-lg-table-cell">Detalle</th>
            <th scope="col" class="d-none d-xl-table-cell">Registró</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="movement in movements.data" :key="movement.id">
            <td>
              <span class="d-block d-sm-none fw-semibold">{{ movement.type_label }}</span>
              <span class="text-data">{{ formatDateTime(movement.created_at) }}</span>
            </td>
            <td class="d-none d-sm-table-cell">{{ movement.type_label }}</td>
            <td
              class="text-data text-end text-nowrap fw-semibold"
              :class="isNegative(movement.quantity) ? 'movement-out' : 'movement-in'"
            >
              {{ formatSignedGallons(movement.quantity) }}
            </td>
            <td
              v-if="movement.unit_cost !== null && movement.total !== null"
              class="d-none d-xl-table-cell text-data text-end text-nowrap"
            >
              {{ formatFuelMoney(movement.unit_cost) }}
              <span class="d-block movement-total">{{ formatFuelMoney(movement.total) }}</span>
            </td>
            <td class="text-data text-end text-nowrap">{{ formatGallons(movement.stock_after) }}</td>
            <td class="d-none d-lg-table-cell">{{ detail(movement) }}</td>
            <td class="d-none d-xl-table-cell">{{ movement.creator.name }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="movements && !error && movements.meta.total > 0" class="panel-footer">
      <AppPagination :meta="movements.meta" items-label="movimientos" :disabled="loading" @change="load" />
    </div>
  </section>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.is-loading {
  opacity: 0.6;
  transition: opacity $transition-fast;
}

.movement-total {
  color: $color-steel;
  font-size: 0.875rem;
}

.movement-in {
  color: $color-success;
}

.movement-out {
  color: $color-danger;
}
</style>
