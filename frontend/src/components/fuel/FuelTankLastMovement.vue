<script setup lang="ts">
import { computed, watch } from 'vue'
import { useRequest } from '@/composables/useRequest'
import { listFuelMovements } from '@/services/fuel'
import type { FuelTank } from '@/types/fuel'
import { formatDateTime, formatGallons, formatSignedGallons } from '@/utils/format'

/**
 * Último movimiento de un tanque, de cualquier tipo. Se vuelve a pedir cuando
 * cambia el tanque o cuando la vista lo recarga con otra existencia.
 */
const props = defineProps<{
  tank: FuelTank
}>()

const { data: movements, error, run } = useRequest(listFuelMovements)
const movement = computed(() => movements.value?.data[0] ?? null)

function load(): void {
  void run(props.tank.id, { perPage: 1 })
}

watch(
  () => props.tank,
  (tank, previous) => {
    // Sin esto se vería el movimiento del tanque anterior mientras carga.
    if (tank.id !== previous?.id) movements.value = null
    load()
  },
  { immediate: true },
)
</script>

<template>
  <section class="last-movement" aria-labelledby="last-movement-title" data-testid="last-movement">
    <header class="last-movement-header">
      <h2 id="last-movement-title" class="last-movement-title">Último movimiento del tanque</h2>
      <span v-if="movement && !error" class="text-data last-movement-note">
        {{ formatDateTime(movement.created_at) }}
      </span>
    </header>

    <!-- Es solo informativo: si falla, se puede despachar igual. -->
    <p v-if="error" class="last-movement-note mb-0">
      No se pudo cargar.
      <button type="button" class="btn btn-link btn-sm p-0 align-baseline" @click="load">Reintentar</button>
    </p>
    <p v-else-if="!movements" class="last-movement-note mb-0">Cargando…</p>
    <p v-else-if="!movement" class="last-movement-note mb-0">Todavía no hay movimientos.</p>
    <dl v-else class="data-list last-movement-data">
      <div>
        <dt>Movimiento</dt>
        <dd>{{ movement.type_label }}</dd>
      </div>
      <div>
        <dt>Galones</dt>
        <dd class="text-data">{{ formatSignedGallons(movement.quantity) }}</dd>
      </div>
      <div>
        <dt>Quedó</dt>
        <dd class="text-data">{{ formatGallons(movement.stock_after) }}</dd>
      </div>
      <div>
        <dt>Registró</dt>
        <dd>{{ movement.creator.name }}</dd>
      </div>
    </dl>
  </section>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.last-movement {
  padding: $space-3 $space-4;
  border: 1px solid $color-line;
  border-radius: $radius-control;
}

.last-movement-header {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  justify-content: space-between;
  gap: $space-1 $space-3;
  margin-bottom: $space-2;
}

.last-movement-title {
  margin: 0;
  font-size: 0.9375rem;
}

.last-movement-note {
  color: $color-steel;
  font-size: 0.875rem;
}

.last-movement-data {
  grid-template-columns: repeat(auto-fill, minmax(110px, 1fr));
  gap: $space-3;
}
</style>
