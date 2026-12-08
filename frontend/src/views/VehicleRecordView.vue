<script setup lang="ts">
import { ref, watch } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppIcon from '@/components/ui/AppIcon.vue'
import AppModal from '@/components/ui/AppModal.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import VehicleForm from '@/components/vehicles/VehicleForm.vue'
import { useRequest } from '@/composables/useRequest'
import { useSubmit } from '@/composables/useSubmit'
import { useToast } from '@/composables/useToast'
import { deleteVehicle, getVehicle, updateVehicle } from '@/services/vehicles'
import type { VehiclePayload } from '@/types/vehicle'
import { formatMileage, orDash } from '@/utils/format'

const props = defineProps<{
  id: number
}>()

const router = useRouter()
const toast = useToast()

const { data: vehicle, error: loadError, run: load } = useRequest(getVehicle)

watch(
  () => props.id,
  (id) => {
    vehicle.value = null
    load(id)
  },
  { immediate: true },
)

// Editar
const editOpen = ref(false)
const { busy: saving, error: saveError, submit: submitSave, reset: resetSave } = useSubmit()

function openEdit(): void {
  resetSave()
  editOpen.value = true
}

async function save(payload: VehiclePayload): Promise<void> {
  const saved = await submitSave(async () => {
    vehicle.value = await updateVehicle(props.id, payload)
  })
  if (saved) {
    editOpen.value = false
    toast.success('Vehículo actualizado.')
  }
}

// Eliminar: se vuelve al cliente dueño.
const deleteOpen = ref(false)
const { busy: removing, error: removeError, submit: submitRemove, reset: resetRemove } = useSubmit()

function askDelete(): void {
  resetRemove()
  deleteOpen.value = true
}

async function confirmDelete(): Promise<void> {
  const target = vehicle.value
  if (!target) return

  const removed = await submitRemove(() => deleteVehicle(target.id))
  if (removed) {
    deleteOpen.value = false
    toast.success(`Vehículo ${target.plate} eliminado.`)
    await router.push({ name: 'client-detail', params: { id: target.client_id } })
  }
}
</script>

<template>
  <section aria-labelledby="vehicle-title">
    <RouterLink
      v-if="vehicle?.client"
      :to="{ name: 'client-detail', params: { id: vehicle.client.id } }"
      class="back-link"
    >
      <AppIcon name="arrow-left" :size="16" />
      {{ vehicle.client.name }}
    </RouterLink>
    <RouterLink v-else :to="{ name: 'clients' }" class="back-link">
      <AppIcon name="arrow-left" :size="16" />
      Clientes
    </RouterLink>

    <template v-if="loadError">
      <h1 id="vehicle-title" class="page-title mb-4">Expediente del vehículo</h1>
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

    <p v-else-if="!vehicle" class="empty-state">Cargando expediente…</p>

    <template v-else>
      <header class="page-header">
        <div>
          <p class="record-eyebrow">Expediente del vehículo</p>
          <h1 id="vehicle-title" class="page-title record-title">
            <span class="plate plate-lg">{{ vehicle.plate }}</span>
            <span>{{ vehicle.brand }} {{ vehicle.model }}</span>
          </h1>
        </div>
        <div class="page-actions">
          <button type="button" class="btn btn-outline-secondary" @click="openEdit">
            <AppIcon name="edit" :size="18" />
            Editar
          </button>
          <button type="button" class="btn btn-outline-danger" @click="askDelete">
            <AppIcon name="trash" :size="18" />
            Eliminar
          </button>
        </div>
      </header>

      <div class="row g-4">
        <div class="col-lg-8">
          <section class="panel" aria-labelledby="vehicle-data-title">
            <header class="panel-header">
              <h2 id="vehicle-data-title" class="panel-title">Datos del vehículo</h2>
            </header>
            <dl class="data-list panel-body">
              <div>
                <dt>Marca</dt>
                <dd>{{ vehicle.brand }}</dd>
              </div>
              <div>
                <dt>Modelo</dt>
                <dd>{{ vehicle.model }}</dd>
              </div>
              <div>
                <dt>Año</dt>
                <dd class="text-data">{{ vehicle.year }}</dd>
              </div>
              <div>
                <dt>Color</dt>
                <dd>{{ vehicle.color }}</dd>
              </div>
              <div>
                <dt>Kilometraje</dt>
                <dd class="text-data">{{ formatMileage(vehicle.mileage) }}</dd>
              </div>
              <div>
                <dt>VIN</dt>
                <dd class="text-data">{{ orDash(vehicle.vin) }}</dd>
              </div>
            </dl>
          </section>
        </div>

        <div class="col-lg-4">
          <section class="panel" aria-labelledby="owner-title">
            <header class="panel-header">
              <h2 id="owner-title" class="panel-title">Propietario</h2>
            </header>
            <dl v-if="vehicle.client" class="data-list panel-body">
              <div class="data-list-wide">
                <dt>Nombre</dt>
                <dd>
                  <RouterLink :to="{ name: 'client-detail', params: { id: vehicle.client.id } }">
                    {{ vehicle.client.name }}
                  </RouterLink>
                </dd>
              </div>
              <div class="data-list-wide">
                <dt>Teléfono</dt>
                <dd class="text-data">{{ vehicle.client.phone }}</dd>
              </div>
            </dl>
          </section>
        </div>

        <div class="col-12">
          <section class="panel" aria-labelledby="orders-title">
            <header class="panel-header">
              <h2 id="orders-title" class="panel-title">Historial de órdenes de trabajo</h2>
            </header>
            <div class="empty-state">
              <AppIcon name="clipboard" :size="32" class="mb-2" />
              <p class="mb-0">
                Aún no hay órdenes de trabajo. El registro de órdenes llegará en una próxima versión.
              </p>
            </div>
          </section>
        </div>
      </div>

      <AppModal :open="editOpen" title="Editar vehículo" @close="editOpen = false">
        <VehicleForm
          form-id="vehicle-form"
          :client-id="vehicle.client_id"
          :vehicle="vehicle"
          :error="saveError"
          @submit="save"
        />
        <template #footer>
          <button type="button" class="btn btn-outline-secondary" @click="editOpen = false">
            Cancelar
          </button>
          <button type="submit" form="vehicle-form" class="btn btn-primary" :disabled="saving">
            {{ saving ? 'Guardando…' : 'Guardar' }}
          </button>
        </template>
      </AppModal>

      <ConfirmDialog
        :open="deleteOpen"
        title="Eliminar vehículo"
        :busy="removing"
        :error="removeError?.message"
        @confirm="confirmDelete"
        @close="deleteOpen = false"
      >
        <p class="mb-0">
          ¿Eliminar el vehículo <strong class="text-data">{{ vehicle.plate }}</strong>? Esta acción no
          se puede deshacer.
        </p>
      </ConfirmDialog>
    </template>
  </section>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.record-eyebrow {
  margin: 0 0 $space-2;
  color: $color-steel;
  font-family: $font-heading;
  font-size: 0.75rem;
  font-weight: 600;
  letter-spacing: 0.08em;
  text-transform: uppercase;
}

.record-title {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: $space-3;
}

.plate-lg {
  padding: $space-2 $space-3;
  border-width: 2px;
  font-size: 1.5rem;
}
</style>
