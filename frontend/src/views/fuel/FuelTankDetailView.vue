<script setup lang="ts">
import { ref, useTemplateRef, watch } from 'vue'
import { RouterLink } from 'vue-router'
import FuelAdjustmentForm from '@/components/fuel/FuelAdjustmentForm.vue'
import FuelEntryForm from '@/components/fuel/FuelEntryForm.vue'
import FuelTankForm from '@/components/fuel/FuelTankForm.vue'
import FuelTankGauge from '@/components/fuel/FuelTankGauge.vue'
import FuelTankMovements from '@/components/fuel/FuelTankMovements.vue'
import StockLevelBadge from '@/components/inventory/StockLevelBadge.vue'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppIcon from '@/components/ui/AppIcon.vue'
import AppModal from '@/components/ui/AppModal.vue'
import { usePermissions } from '@/composables/usePermissions'
import { useRequest } from '@/composables/useRequest'
import { useSubmit } from '@/composables/useSubmit'
import { useToast } from '@/composables/useToast'
import { adjustFuelStock, getFuelTank, registerFuelEntry, updateFuelTank } from '@/services/fuel'
import type { FuelAdjustmentPayload, FuelEntryPayload, FuelTank, FuelTankPayload } from '@/types/fuel'
import { formatFuelMoney, formatGallons } from '@/utils/format'

/**
 * Detalle de un tanque: existencia, entradas, ajustes e historial. Cada
 * acción reemplaza el tanque con la respuesta de la API y recarga el
 * historial.
 */
const props = defineProps<{
  id: number
}>()

const toast = useToast()

// Mover existencias pide fuel.stock; cambiar los datos del tanque, fuel.manage.
const { can } = usePermissions()

const { data: tank, error: loadError, run: load } = useRequest(getFuelTank)
const movements = useTemplateRef<InstanceType<typeof FuelTankMovements>>('movements')

watch(
  () => props.id,
  (id) => {
    tank.value = null
    void load(id)
  },
  { immediate: true },
)

/** Muestra el tanque que devolvió la API y el movimiento nuevo en el historial. */
function applyResult(updated: FuelTank): void {
  tank.value = updated
  movements.value?.reload()
}

// Las tres ventanas comparten el estado del envío: solo una está abierta a la vez.
type Dialog = 'entry' | 'adjustment' | 'edit'
const dialog = ref<Dialog | null>(null)
const { busy: saving, error: saveError, submit, reset } = useSubmit()

function open(target: Dialog): void {
  reset()
  dialog.value = target
}

async function saveEntry(payload: FuelEntryPayload): Promise<void> {
  const saved = await submit(async () => {
    applyResult(await registerFuelEntry(props.id, payload))
  })
  if (saved) {
    dialog.value = null
    toast.success('Entrada registrada.')
  }
}

async function saveAdjustment(payload: FuelAdjustmentPayload): Promise<void> {
  const before = tank.value?.stock
  const saved = await submit(async () => {
    applyResult(await adjustFuelStock(props.id, payload))
  })
  if (saved) {
    dialog.value = null
    toast.success(
      tank.value?.stock === before
        ? 'La existencia coincidía: no se registró ningún ajuste.'
        : 'Ajuste registrado.',
    )
  }
}

async function saveTank(payload: FuelTankPayload): Promise<void> {
  const saved = await submit(async () => {
    tank.value = await updateFuelTank(props.id, payload)
  })
  if (saved) {
    dialog.value = null
    toast.success('Tanque actualizado.')
  }
}
</script>

<template>
  <section aria-labelledby="tank-title">
    <RouterLink :to="{ name: 'fuel-tanks' }" class="back-link">
      <AppIcon name="arrow-left" :size="16" />
      Tanques
    </RouterLink>

    <template v-if="loadError">
      <h1 id="tank-title" class="page-title mb-4">Tanque de combustible</h1>
      <AppAlert>
        <p class="mb-2">{{ loadError.message }}</p>
        <button
          v-if="!loadError.isNotFound"
          type="button"
          class="btn btn-sm btn-outline-danger"
          @click="load(id)"
        >
          Reintentar
        </button>
      </AppAlert>
    </template>

    <p v-else-if="!tank" class="empty-state">Cargando tanque…</p>

    <template v-else>
      <header class="page-header">
        <div>
          <h1 id="tank-title" class="page-title tank-title">
            {{ tank.name }}
            <StockLevelBadge :product="tank" />
          </h1>
          <p class="page-subtitle">{{ tank.fuel_type_label }}</p>
        </div>
        <div v-if="can('fuel.stock') && tank.is_active" class="page-actions">
          <button type="button" class="btn btn-primary" @click="open('entry')">
            <AppIcon name="stock-in" :size="18" />
            Registrar entrada
          </button>
          <button type="button" class="btn btn-outline-secondary" @click="open('adjustment')">
            <AppIcon name="stock-count" :size="18" />
            Ajustar por medición
          </button>
        </div>
      </header>

      <AppAlert v-if="!tank.is_active" variant="warning" class="mb-4">
        Este tanque está desactivado: no recibe entradas, ajustes ni despachos.
      </AppAlert>

      <div class="row g-4">
        <div class="col-lg-6">
          <section class="panel h-100" aria-labelledby="tank-stock-title">
            <header class="panel-header">
              <h2 id="tank-stock-title" class="panel-title">Existencia</h2>
            </header>
            <div class="panel-body">
              <p class="stock-figure">
                <span class="text-data" data-testid="tank-stock">{{ formatGallons(tank.stock) }}</span>
                <span class="stock-unit">de {{ formatGallons(tank.capacity) }} gal</span>
              </p>
              <FuelTankGauge :tank="tank" />
              <p class="stock-free mb-0">
                Le caben <span class="text-data">{{ formatGallons(tank.free_capacity) }} gal</span>
              </p>
            </div>
          </section>
        </div>

        <div class="col-lg-6">
          <section class="panel h-100" aria-labelledby="tank-data-title">
            <header class="panel-header">
              <h2 id="tank-data-title" class="panel-title">Datos del tanque</h2>
              <button
                v-if="can('fuel.manage')"
                type="button"
                class="btn btn-sm btn-outline-secondary"
                @click="open('edit')"
              >
                <AppIcon name="edit" :size="16" />
                Editar
              </button>
            </header>
            <dl class="data-list panel-body">
              <div>
                <dt>Capacidad</dt>
                <dd class="text-data">{{ formatGallons(tank.capacity) }} gal</dd>
              </div>
              <div>
                <dt>Mínimo</dt>
                <dd class="text-data">{{ formatGallons(tank.min_stock) }} gal</dd>
              </div>
              <div v-if="tank.average_cost !== null">
                <dt>Costo promedio por galón</dt>
                <dd class="text-data" data-testid="average-cost">{{ formatFuelMoney(tank.average_cost) }}</dd>
              </div>
              <div v-if="tank.stock_value !== null">
                <dt>Valor de la existencia</dt>
                <dd class="text-data">{{ formatFuelMoney(tank.stock_value) }}</dd>
              </div>
            </dl>
          </section>
        </div>

        <div class="col-12">
          <FuelTankMovements ref="movements" :tank-id="tank.id" />
        </div>
      </div>

      <AppModal :open="dialog === 'entry'" title="Registrar entrada" @close="dialog = null">
        <FuelEntryForm form-id="fuel-entry-form" :tank="tank" :error="saveError" @submit="saveEntry" />
        <template #footer>
          <button type="button" class="btn btn-outline-secondary" @click="dialog = null">Cancelar</button>
          <button type="submit" form="fuel-entry-form" class="btn btn-primary" :disabled="saving">
            {{ saving ? 'Guardando…' : 'Registrar' }}
          </button>
        </template>
      </AppModal>

      <AppModal :open="dialog === 'adjustment'" title="Ajustar por medición" @close="dialog = null">
        <FuelAdjustmentForm
          form-id="fuel-adjustment-form"
          :tank="tank"
          :error="saveError"
          @submit="saveAdjustment"
        />
        <template #footer>
          <button type="button" class="btn btn-outline-secondary" @click="dialog = null">Cancelar</button>
          <button type="submit" form="fuel-adjustment-form" class="btn btn-primary" :disabled="saving">
            {{ saving ? 'Guardando…' : 'Ajustar' }}
          </button>
        </template>
      </AppModal>

      <AppModal :open="dialog === 'edit'" title="Editar tanque" @close="dialog = null">
        <FuelTankForm form-id="tank-edit-form" :tank="tank" :error="saveError" @submit="saveTank" />
        <template #footer>
          <button type="button" class="btn btn-outline-secondary" @click="dialog = null">Cancelar</button>
          <button type="submit" form="tank-edit-form" class="btn btn-primary" :disabled="saving">
            {{ saving ? 'Guardando…' : 'Guardar' }}
          </button>
        </template>
      </AppModal>
    </template>
  </section>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.tank-title {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: $space-3;
}

.stock-figure {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 0 $space-3;
  margin-bottom: $space-3;
  font-size: 2rem;
  font-weight: 600;
  line-height: 1.2;
}

.stock-unit {
  color: $color-steel;
  font-size: 1rem;
  font-weight: 400;
}

.stock-free {
  margin-top: $space-3;
  color: $color-steel;
}
</style>
