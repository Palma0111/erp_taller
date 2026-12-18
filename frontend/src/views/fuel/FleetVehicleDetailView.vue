<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import FleetStateBadge from '@/components/fuel/FleetStateBadge.vue'
import FleetVehicleDispatches from '@/components/fuel/FleetVehicleDispatches.vue'
import FleetVehicleForm from '@/components/fuel/FleetVehicleForm.vue'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppIcon from '@/components/ui/AppIcon.vue'
import AppModal from '@/components/ui/AppModal.vue'
import { usePermissions } from '@/composables/usePermissions'
import { useRequest } from '@/composables/useRequest'
import { useSubmit } from '@/composables/useSubmit'
import { useToast } from '@/composables/useToast'
import { getFleetVehicle, updateFleetVehicle } from '@/services/fuel'
import type { FleetVehiclePayload } from '@/types/fuel'
import { formatDateTime, formatGallons, formatMileage, formatQuantity, orDash } from '@/utils/format'

/**
 * Detalle de un vehículo de la flota. Los datos del proveedor son de solo
 * lectura; los propios del ERP se editan con fuel.manage.
 */
const props = defineProps<{
  id: number
}>()

const toast = useToast()
const { can } = usePermissions()

const { data: vehicle, error: loadError, run: load } = useRequest(getFleetVehicle)

watch(
  () => props.id,
  (id) => {
    vehicle.value = null
    void load(id)
  },
  { immediate: true },
)

const title = computed(() => {
  const current = vehicle.value
  return current ? [current.brand, current.model, current.year].filter(Boolean).join(' ') : ''
})

function gallons(value: string | null): string {
  return value === null ? '—' : `${formatGallons(value)} gal`
}

const CAPACITY_SOURCES = { provider: 'del proveedor', local: 'propia del ERP' } as const

const editing = ref(false)
const { busy: saving, error: saveError, submit, reset } = useSubmit()

function openEdit(): void {
  reset()
  editing.value = true
}

async function save(payload: FleetVehiclePayload): Promise<void> {
  const saved = await submit(async () => {
    vehicle.value = await updateFleetVehicle(props.id, payload)
  })
  if (saved) {
    editing.value = false
    toast.success('Datos del vehículo actualizados.')
  }
}
</script>

<template>
  <section aria-labelledby="fleet-vehicle-title">
    <RouterLink :to="{ name: 'fuel-fleet' }" class="back-link">
      <AppIcon name="arrow-left" :size="16" />
      Flota
    </RouterLink>

    <template v-if="loadError">
      <h1 id="fleet-vehicle-title" class="page-title mb-4">Vehículo de la flota</h1>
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

    <p v-else-if="!vehicle" class="empty-state">Cargando vehículo…</p>

    <template v-else>
      <header class="page-header">
        <div>
          <p class="record-eyebrow text-data">{{ vehicle.external_id }}</p>
          <h1 id="fleet-vehicle-title" class="page-title record-title">
            <span class="text-data">{{ vehicle.plate }}</span>
            <FleetStateBadge :active="vehicle.is_active" class="record-status" />
          </h1>
          <p v-if="title" class="page-subtitle">{{ title }}</p>
        </div>
      </header>

      <AppAlert v-if="!vehicle.is_active" variant="warning" class="mb-4">
        Este vehículo está inactivo: el proveedor de la flota lo dio de baja o dejó de enviarlo, así que no
        recibe despachos. Vuelve a estar activo si el proveedor lo envía activo en una sincronización.
      </AppAlert>

      <div class="row g-4">
        <div class="col-lg-7">
          <section class="panel h-100" aria-labelledby="provider-data-title">
            <header class="panel-header">
              <h2 id="provider-data-title" class="panel-title">Datos del proveedor</h2>
            </header>
            <div class="panel-body">
              <p class="panel-note">
                Llegan con la sincronización y no se editan aquí.
                <template v-if="vehicle.synced_at">
                  Última actualización: {{ formatDateTime(vehicle.synced_at) }}.
                </template>
              </p>
              <dl class="data-list mb-0">
                <div>
                  <dt>Marca</dt>
                  <dd>{{ orDash(vehicle.brand) }}</dd>
                </div>
                <div>
                  <dt>Modelo</dt>
                  <dd>{{ orDash(vehicle.model) }}</dd>
                </div>
                <div>
                  <dt>Año</dt>
                  <dd class="text-data">{{ orDash(vehicle.year) }}</dd>
                </div>
                <div>
                  <dt>Combustible</dt>
                  <dd>{{ vehicle.fuel_type_label }}</dd>
                </div>
                <div>
                  <dt>Kilometraje</dt>
                  <dd class="text-data">{{ vehicle.odometer === null ? '—' : formatMileage(vehicle.odometer) }}</dd>
                </div>
                <div>
                  <dt>Capacidad del tanque</dt>
                  <dd class="text-data">{{ gallons(vehicle.provider_tank_capacity) }}</dd>
                </div>
                <div class="data-list-wide">
                  <dt>Conductor</dt>
                  <dd>
                    {{ orDash(vehicle.driver?.name) }}
                    <FleetStateBadge v-if="vehicle.driver" :active="vehicle.driver.is_active" class="ms-1" />
                    <span v-if="!vehicle.driver && vehicle.driver_external_id" class="panel-note d-block">
                      El proveedor asigna el conductor {{ vehicle.driver_external_id }}, que todavía no ha llegado.
                    </span>
                  </dd>
                </div>
              </dl>
            </div>
          </section>
        </div>

        <div class="col-lg-5">
          <section class="panel" aria-labelledby="own-data-title">
            <header class="panel-header">
              <h2 id="own-data-title" class="panel-title">Datos del ERP</h2>
              <button
                v-if="can('fuel.manage')"
                type="button"
                class="btn btn-sm btn-outline-secondary"
                @click="openEdit"
              >
                <AppIcon name="edit" :size="16" />
                Editar
              </button>
            </header>
            <dl class="data-list panel-body mb-0">
              <div>
                <dt>Capacidad propia</dt>
                <dd class="text-data">{{ gallons(vehicle.local_tank_capacity) }}</dd>
              </div>
              <div>
                <dt>Rendimiento esperado</dt>
                <dd class="text-data">
                  {{
                    vehicle.expected_km_per_gallon === null
                      ? '—'
                      : `${formatQuantity(vehicle.expected_km_per_gallon)} km/gal`
                  }}
                </dd>
              </div>
              <div class="data-list-wide">
                <dt>Capacidad que se usa en los despachos</dt>
                <dd data-testid="effective-capacity">
                  <template v-if="vehicle.tank_capacity_source">
                    <span class="text-data">{{ gallons(vehicle.tank_capacity) }}</span>,
                    {{ CAPACITY_SOURCES[vehicle.tank_capacity_source] }}
                  </template>
                  <template v-else>Ninguna: no se revisa si el despacho cabe en el tanque.</template>
                </dd>
              </div>
            </dl>
          </section>

          <section class="panel mt-4" aria-labelledby="workshop-record-title">
            <header class="panel-header">
              <h2 id="workshop-record-title" class="panel-title">Expediente del taller</h2>
            </header>
            <div class="panel-body">
              <RouterLink
                v-if="vehicle.workshop_vehicle && can('vehicles.view')"
                :to="{ name: 'vehicle-record', params: { id: vehicle.workshop_vehicle.id } }"
              >
                Ver el expediente de {{ vehicle.workshop_vehicle.plate }}
              </RouterLink>
              <p v-else-if="vehicle.workshop_vehicle" class="mb-0">
                Está en el taller con la placa {{ vehicle.workshop_vehicle.plate }}.
              </p>
              <p v-else class="panel-note mb-0">
                No hay un vehículo en el taller con esta placa. Si se registra, se enlaza en la siguiente
                sincronización.
              </p>
            </div>
          </section>
        </div>

        <div class="col-12">
          <FleetVehicleDispatches :vehicle-id="vehicle.id" />
        </div>
      </div>

      <AppModal :open="editing" title="Datos del ERP" @close="editing = false">
        <FleetVehicleForm form-id="fleet-vehicle-form" :vehicle="vehicle" :error="saveError" @submit="save" />
        <template #footer>
          <button type="button" class="btn btn-outline-secondary" @click="editing = false">Cancelar</button>
          <button type="submit" form="fleet-vehicle-form" class="btn btn-primary" :disabled="saving">
            {{ saving ? 'Guardando…' : 'Guardar' }}
          </button>
        </template>
      </AppModal>
    </template>
  </section>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.record-eyebrow {
  margin: 0 0 $space-2;
  color: $color-steel;
  font-size: 0.875rem;
  font-weight: 600;
  letter-spacing: 0.04em;
}

.record-title {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: $space-3;
}

.record-status {
  font-size: 0.875rem;
}

.panel-note {
  margin-bottom: $space-3;
  color: $color-steel;
  font-size: 0.875rem;
}
</style>
