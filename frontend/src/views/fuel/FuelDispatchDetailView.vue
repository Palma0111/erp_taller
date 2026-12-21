<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppIcon from '@/components/ui/AppIcon.vue'
import AppModal from '@/components/ui/AppModal.vue'
import FormField from '@/components/ui/FormField.vue'
import { usePermissions } from '@/composables/usePermissions'
import { useRequest } from '@/composables/useRequest'
import { useSubmit } from '@/composables/useSubmit'
import { useToast } from '@/composables/useToast'
import { getFuelDispatch, voidFuelDispatch } from '@/services/fuel'
import { formatDateTime, formatFuelMoney, formatGallons, formatMileage, formatQuantity } from '@/utils/format'

/**
 * Detalle de un despacho. No se edita: si está mal, se anula el mismo día
 * (fuel.manage) y se registra otro.
 */
const props = defineProps<{
  id: number
}>()

const toast = useToast()
const { can } = usePermissions()

const { data: dispatch, error: loadError, run: load } = useRequest(getFuelDispatch)

watch(
  () => props.id,
  (id) => {
    dispatch.value = null
    void load(id)
  },
  { immediate: true },
)

const voiding = ref(false)
const reason = ref('')
const { busy: saving, error: voidError, submit, reset } = useSubmit()
const reasonError = computed(() => voidError.value?.fieldErrors().reason)

function openVoid(): void {
  reset()
  reason.value = ''
  voiding.value = true
}

async function confirmVoid(): Promise<void> {
  const done = await submit(async () => {
    dispatch.value = await voidFuelDispatch(props.id, reason.value.trim())
  })
  if (done) {
    voiding.value = false
    toast.success('Despacho anulado. Los galones volvieron al tanque.')
  }
}
</script>

<template>
  <section aria-labelledby="dispatch-title">
    <RouterLink :to="{ name: 'fuel-dispatches' }" class="back-link">
      <AppIcon name="arrow-left" :size="16" />
      Despachos
    </RouterLink>

    <template v-if="loadError">
      <h1 id="dispatch-title" class="page-title mb-4">Despacho</h1>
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

    <p v-else-if="!dispatch" class="empty-state">Cargando despacho…</p>

    <template v-else>
      <header class="page-header">
        <div>
          <h1 id="dispatch-title" class="page-title">Despacho n.º {{ dispatch.id }}</h1>
          <p class="page-subtitle">{{ formatDateTime(dispatch.dispatched_at) }}</p>
        </div>
        <div v-if="can('fuel.manage') && dispatch.voidable" class="page-actions">
          <button type="button" class="btn btn-outline-danger" @click="openVoid">Anular despacho</button>
        </div>
      </header>

      <AppAlert v-if="dispatch.is_voided" variant="warning" class="mb-4">
        <p class="mb-1">
          <strong>Anulado</strong> el {{ formatDateTime(dispatch.voided_at) }}
          <template v-if="dispatch.voided_by">por {{ dispatch.voided_by.name }}</template
          >. Sus galones volvieron al tanque.
        </p>
        <p>Motivo: {{ dispatch.void_reason }}</p>
      </AppAlert>

      <section class="panel" aria-labelledby="dispatch-data-title">
        <header class="panel-header">
          <h2 id="dispatch-data-title" class="panel-title">Datos del despacho</h2>
        </header>
        <dl class="data-list dispatch-data panel-body">
          <div>
            <dt>Vehículo</dt>
            <dd>
              <RouterLink
                :to="{ name: 'fleet-vehicle-detail', params: { id: dispatch.fleet_vehicle.id } }"
                class="text-data"
              >
                {{ dispatch.fleet_vehicle.plate }}
              </RouterLink>
              {{ [dispatch.fleet_vehicle.brand, dispatch.fleet_vehicle.model].filter(Boolean).join(' ') }}
            </dd>
          </div>
          <div>
            <dt>Conductor</dt>
            <dd>{{ dispatch.driver.name }}</dd>
          </div>
          <div>
            <dt>Tanque</dt>
            <dd>
              <RouterLink :to="{ name: 'fuel-tank-detail', params: { id: dispatch.tank.id } }">
                {{ dispatch.tank.name }}
              </RouterLink>
            </dd>
          </div>
          <div>
            <dt>Galones</dt>
            <dd class="text-data">{{ formatGallons(dispatch.gallons) }}</dd>
          </div>
          <div v-if="dispatch.unit_cost !== null">
            <dt>Costo por galón</dt>
            <dd class="text-data">{{ formatFuelMoney(dispatch.unit_cost) }}</dd>
          </div>
          <div v-if="dispatch.total !== null">
            <dt>Total</dt>
            <dd class="text-data" data-testid="total">{{ formatFuelMoney(dispatch.total) }}</dd>
          </div>
          <div>
            <dt>Kilometraje</dt>
            <dd class="text-data">{{ formatMileage(dispatch.odometer) }}</dd>
          </div>
          <div>
            <dt>Desde el anterior</dt>
            <dd class="text-data">{{ dispatch.distance === null ? '—' : formatMileage(dispatch.distance) }}</dd>
          </div>
          <div>
            <dt>Rendimiento</dt>
            <dd class="text-data">
              {{ dispatch.km_per_gallon === null ? '—' : `${formatQuantity(dispatch.km_per_gallon)} km/gal` }}
            </dd>
          </div>
          <div>
            <dt>Medidor inicial</dt>
            <dd class="text-data">{{ dispatch.meter_start === null ? '—' : formatGallons(dispatch.meter_start) }}</dd>
          </div>
          <div>
            <dt>Medidor final</dt>
            <dd class="text-data">{{ dispatch.meter_end === null ? '—' : formatGallons(dispatch.meter_end) }}</dd>
          </div>
          <div>
            <dt>Despachó</dt>
            <dd>{{ dispatch.dispatched_by.name }}</dd>
          </div>
        </dl>
      </section>

      <AppModal :open="voiding" title="Anular despacho" size="sm" @close="voiding = false">
        <form id="fuel-void-form" novalidate @submit.prevent="confirmVoid">
          <p>
            ¿Anular el despacho de <strong>{{ formatGallons(dispatch.gallons) }} gal</strong> a
            <strong>{{ dispatch.fleet_vehicle.plate }}</strong
            >? Los galones vuelven al tanque y no se puede deshacer.
          </p>
          <AppAlert v-if="voidError && !reasonError" class="mb-3">{{ voidError.message }}</AppAlert>
          <FormField v-slot="field" label="Motivo" required :error="reasonError">
            <input
              :id="field.id"
              v-model="reason"
              type="text"
              class="form-control"
              :class="{ 'is-invalid': field.invalid }"
              :aria-invalid="field.invalid"
              :aria-describedby="field.describedBy"
              maxlength="255"
              autocomplete="off"
              required
              autofocus
            />
          </FormField>
        </form>
        <template #footer>
          <button type="button" class="btn btn-outline-secondary" @click="voiding = false">Cancelar</button>
          <button type="submit" form="fuel-void-form" class="btn btn-danger" :disabled="saving">
            {{ saving ? 'Anulando…' : 'Anular' }}
          </button>
        </template>
      </AppModal>
    </template>
  </section>
</template>

<style scoped lang="scss">
// Cuatro columnas en escritorio, para que cada grupo de datos quede junto.
.dispatch-data {
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 200px), 1fr));
}
</style>
