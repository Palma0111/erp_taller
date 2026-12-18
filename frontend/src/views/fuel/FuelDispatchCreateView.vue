<script setup lang="ts">
import { nextTick, ref, shallowRef, useTemplateRef } from 'vue'
import { RouterLink } from 'vue-router'
import FuelDispatchForm from '@/components/fuel/FuelDispatchForm.vue'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppIcon from '@/components/ui/AppIcon.vue'
import { useRequest } from '@/composables/useRequest'
import { useSubmit } from '@/composables/useSubmit'
import { createFuelDispatch, listFuelTanks } from '@/services/fuel'
import type { FuelDispatchPayload, FuelDispatchResult } from '@/types/fuel'
import { formatFuelMoney, formatGallons } from '@/utils/format'

/**
 * Despachar: al guardar muestra el resultado (y el aviso de rendimiento, si
 * lo hay) y deja el formulario vacío para el siguiente vehículo.
 */
const { data: tanks, error: loadError, run } = useRequest(listFuelTanks)

/** La API da hasta 100 por página, de sobra para los tanques propios. */
function loadTanks(): void {
  void run({ perPage: 100 })
}

loadTanks()

const saved = shallowRef<FuelDispatchResult | null>(null)
// Cada despacho monta un formulario nuevo, con el foco en la placa.
const formKey = ref(0)
const { busy: saving, error: saveError, submit } = useSubmit()

/**
 * En el teléfono se guarda desde el final de la página: se lleva a la vista el
 * primer campo con error o, si no hay, el resultado o el mensaje de arriba.
 */
const page = useTemplateRef<HTMLElement>('page')

async function showOutcome(): Promise<void> {
  await nextTick()
  const invalid = page.value?.querySelector<HTMLElement>('.is-invalid')
  if (invalid) invalid.focus()
  // jsdom no implementa scrollIntoView.
  else page.value?.scrollIntoView?.({ block: 'start' })
}

async function save(payload: FuelDispatchPayload): Promise<void> {
  saved.value = null
  const done = await submit(async () => {
    saved.value = await createFuelDispatch(payload)
  })
  if (done) formKey.value++
  void showOutcome()
  // La existencia cambió, con este despacho o con otro que hizo fallar este.
  loadTanks()
}
</script>

<template>
  <section ref="page" class="dispatch-page" aria-labelledby="dispatch-title">
    <RouterLink :to="{ name: 'fuel-dispatches' }" class="back-link">
      <AppIcon name="arrow-left" :size="16" />
      Despachos
    </RouterLink>
    <h1 id="dispatch-title" class="page-title mb-4">Despachar combustible</h1>

    <div role="status">
      <div v-if="saved" class="dispatch-saved" data-testid="saved">
        <p class="mb-0">
          <strong>Despacho registrado:</strong>{{ ' ' }}
          <span class="text-data">{{ formatGallons(saved.dispatch.gallons) }} gal</span> a
          <span class="text-data">{{ saved.dispatch.fleet_vehicle.plate }}</span
          ><template v-if="saved.dispatch.total !== null"
            >, <span class="text-data">{{ formatFuelMoney(saved.dispatch.total) }}</span></template
          >.
          <RouterLink :to="{ name: 'fuel-dispatch-detail', params: { id: saved.dispatch.id } }">
            Ver despacho
          </RouterLink>
        </p>
      </div>
    </div>
    <template v-if="saved">
      <AppAlert v-for="warning in saved.warnings" :key="warning.code" variant="warning" class="mb-4">
        {{ warning.message }}
      </AppAlert>
    </template>

    <div class="panel panel-body">
      <!-- Si falla al recargar, el formulario sigue con los tanques que ya tenía. -->
      <AppAlert v-if="loadError && !tanks">
        <p class="mb-2">{{ loadError.message }}</p>
        <button type="button" class="btn btn-sm btn-outline-danger" @click="loadTanks">Reintentar</button>
      </AppAlert>
      <p v-else-if="!tanks" class="empty-state mb-0">Cargando tanques…</p>
      <p v-else-if="tanks.data.length === 0" class="empty-state mb-0">
        No hay tanques activos de donde despachar.
      </p>
      <FuelDispatchForm
        v-else
        :key="formKey"
        :tanks="tanks.data"
        :saving="saving"
        :error="saveError"
        @submit="save"
      />
    </div>
  </section>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.dispatch-page {
  max-width: 640px;
}

.dispatch-saved {
  margin-bottom: $space-4;
  padding: $space-3 $space-4;
  border: 1px solid $color-success;
  border-left-width: 4px;
  border-radius: $radius-control;
  background: $color-surface;
}
</style>
