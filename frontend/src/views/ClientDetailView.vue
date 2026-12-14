<script setup lang="ts">
import { ref, watch } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import ClientForm from '@/components/clients/ClientForm.vue'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppIcon from '@/components/ui/AppIcon.vue'
import AppModal from '@/components/ui/AppModal.vue'
import AppPagination from '@/components/ui/AppPagination.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import VehicleForm from '@/components/vehicles/VehicleForm.vue'
import { usePermissions } from '@/composables/usePermissions'
import { useRequest } from '@/composables/useRequest'
import { useSubmit } from '@/composables/useSubmit'
import { useToast } from '@/composables/useToast'
import { deleteClient, getClient, updateClient } from '@/services/clients'
import { createVehicle, listVehicles } from '@/services/vehicles'
import type { ClientPayload } from '@/types/client'
import type { VehiclePayload } from '@/types/vehicle'
import { formatMileage, orDash } from '@/utils/format'

const props = defineProps<{
  id: number
}>()

const router = useRouter()
const toast = useToast()

// Ver no pide permiso; editar el cliente y registrar vehículos, sí.
const { can } = usePermissions()

const { data: client, error: clientError, run: loadClient } = useRequest(getClient)
const {
  data: vehicles,
  loading: vehiclesLoading,
  error: vehiclesError,
  run: loadVehicles,
} = useRequest((clientId: number, page: number) => listVehicles({ clientId, page }))

function reloadVehicles(page = vehicles.value?.meta.current_page ?? 1): void {
  loadVehicles(props.id, page)
}

watch(
  () => props.id,
  (id) => {
    client.value = null
    vehicles.value = null
    loadClient(id)
    loadVehicles(id, 1)
  },
  { immediate: true },
)

// Editar cliente
const editOpen = ref(false)
const { busy: saving, error: saveError, submit: submitSave, reset: resetSave } = useSubmit()

function openEdit(): void {
  resetSave()
  editOpen.value = true
}

async function saveClient(payload: ClientPayload): Promise<void> {
  const saved = await submitSave(async () => {
    client.value = await updateClient(props.id, payload)
  })
  if (saved) {
    editOpen.value = false
    toast.success('Cliente actualizado.')
  }
}

// Eliminar cliente
const deleteOpen = ref(false)
const { busy: removing, error: removeError, submit: submitRemove, reset: resetRemove } = useSubmit()

function askDelete(): void {
  resetRemove()
  deleteOpen.value = true
}

async function confirmDelete(): Promise<void> {
  const removed = await submitRemove(() => deleteClient(props.id))
  if (removed) {
    deleteOpen.value = false
    toast.success('Cliente eliminado.')
    await router.push({ name: 'clients' })
  }
}

// Registrar vehículo
const vehicleOpen = ref(false)
const {
  busy: creatingVehicle,
  error: vehicleError,
  submit: submitVehicle,
  reset: resetVehicle,
} = useSubmit()

function openVehicleForm(): void {
  resetVehicle()
  vehicleOpen.value = true
}

async function saveVehicle(payload: VehiclePayload): Promise<void> {
  const saved = await submitVehicle(async () => {
    const vehicle = await createVehicle(payload)
    toast.success(`Vehículo ${vehicle.plate} registrado.`)
  })
  if (saved) {
    vehicleOpen.value = false
    reloadVehicles()
  }
}
</script>

<template>
  <section aria-labelledby="client-title">
    <RouterLink :to="{ name: 'clients' }" class="back-link">
      <AppIcon name="arrow-left" :size="16" />
      Clientes
    </RouterLink>

    <template v-if="clientError">
      <h1 id="client-title" class="page-title mb-4">Cliente</h1>
      <AppAlert>
        <p class="mb-2">{{ clientError.message }}</p>
        <button
          v-if="!clientError.isNotFound"
          type="button"
          class="btn btn-sm btn-outline-danger"
          @click="loadClient(id)"
        >
          Reintentar
        </button>
      </AppAlert>
    </template>

    <p v-else-if="!client" class="empty-state">Cargando cliente…</p>

    <template v-else>
      <header class="page-header">
        <div>
          <h1 id="client-title" class="page-title">{{ client.name }}</h1>
          <p class="page-subtitle text-data">{{ client.phone }}</p>
        </div>
        <div v-if="can('clients.manage')" class="page-actions">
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
        <div class="col-lg-4">
          <section class="panel" aria-labelledby="contact-title">
            <header class="panel-header">
              <h2 id="contact-title" class="panel-title">Datos de contacto</h2>
            </header>
            <dl class="data-list panel-body">
              <div>
                <dt>Teléfono</dt>
                <dd class="text-data">{{ client.phone }}</dd>
              </div>
              <div>
                <dt>Correo</dt>
                <dd>{{ orDash(client.email) }}</dd>
              </div>
              <div class="data-list-wide">
                <dt>Dirección</dt>
                <dd>{{ orDash(client.address) }}</dd>
              </div>
              <div class="data-list-wide">
                <dt>Notas</dt>
                <dd class="text-pre-line">{{ orDash(client.notes) }}</dd>
              </div>
            </dl>
          </section>
        </div>

        <div class="col-lg-8">
          <section class="panel" aria-labelledby="vehicles-title">
            <header class="panel-header">
              <h2 id="vehicles-title" class="panel-title">Vehículos</h2>
              <button
                v-if="can('vehicles.manage')"
                type="button"
                class="btn btn-sm btn-primary"
                @click="openVehicleForm"
              >
                <AppIcon name="plus" :size="16" />
                Registrar vehículo
              </button>
            </header>

            <div v-if="vehiclesError" class="panel-body">
              <AppAlert>
                <p class="mb-2">{{ vehiclesError.message }}</p>
                <button
                  type="button"
                  class="btn btn-sm btn-outline-danger"
                  @click="reloadVehicles()"
                >
                  Reintentar
                </button>
              </AppAlert>
            </div>

            <p v-else-if="!vehicles" class="empty-state mb-0">Cargando vehículos…</p>

            <p v-else-if="vehicles.data.length === 0" class="empty-state mb-0">
              Este cliente aún no tiene vehículos registrados.
            </p>

            <div v-else class="table-responsive" :class="{ 'is-loading': vehiclesLoading }">
              <table class="table">
                <thead>
                  <tr>
                    <th scope="col">Placa</th>
                    <th scope="col">Vehículo</th>
                    <th scope="col">Año</th>
                    <th scope="col" class="d-none d-sm-table-cell">Color</th>
                    <th scope="col" class="d-none d-md-table-cell text-end">Kilometraje</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="vehicle in vehicles.data" :key="vehicle.id">
                    <td>
                      <RouterLink
                        :to="{ name: 'vehicle-record', params: { id: vehicle.id } }"
                        class="plate plate-link"
                        :aria-label="`Expediente del vehículo ${vehicle.plate}`"
                      >
                        {{ vehicle.plate }}
                      </RouterLink>
                    </td>
                    <td>{{ vehicle.brand }} {{ vehicle.model }}</td>
                    <td class="text-data">{{ vehicle.year }}</td>
                    <td class="d-none d-sm-table-cell">{{ vehicle.color }}</td>
                    <td class="d-none d-md-table-cell text-data text-end text-nowrap">
                      {{ formatMileage(vehicle.mileage) }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div v-if="vehicles && vehicles.meta.last_page > 1" class="panel-footer">
              <AppPagination
                :meta="vehicles.meta"
                items-label="vehículos"
                :disabled="vehiclesLoading"
                @change="reloadVehicles"
              />
            </div>
          </section>
        </div>
      </div>

      <AppModal :open="editOpen" title="Editar cliente" @close="editOpen = false">
        <ClientForm form-id="client-form" :client="client" :error="saveError" @submit="saveClient" />
        <template #footer>
          <button type="button" class="btn btn-outline-secondary" @click="editOpen = false">
            Cancelar
          </button>
          <button type="submit" form="client-form" class="btn btn-primary" :disabled="saving">
            {{ saving ? 'Guardando…' : 'Guardar' }}
          </button>
        </template>
      </AppModal>

      <AppModal :open="vehicleOpen" title="Registrar vehículo" @close="vehicleOpen = false">
        <VehicleForm
          form-id="vehicle-form"
          :client-id="client.id"
          :error="vehicleError"
          @submit="saveVehicle"
        />
        <template #footer>
          <button type="button" class="btn btn-outline-secondary" @click="vehicleOpen = false">
            Cancelar
          </button>
          <button
            type="submit"
            form="vehicle-form"
            class="btn btn-primary"
            :disabled="creatingVehicle"
          >
            {{ creatingVehicle ? 'Guardando…' : 'Registrar' }}
          </button>
        </template>
      </AppModal>

      <ConfirmDialog
        :open="deleteOpen"
        title="Eliminar cliente"
        :busy="removing"
        :error="removeError?.message"
        @confirm="confirmDelete"
        @close="deleteOpen = false"
      >
        <p class="mb-0">
          ¿Eliminar a <strong>{{ client.name }}</strong>? Esta acción no se puede deshacer.
        </p>
      </ConfirmDialog>
    </template>
  </section>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.is-loading {
  opacity: 0.6;
  transition: opacity $transition-fast;
}

.text-pre-line {
  white-space: pre-line;
}

.plate-link {
  color: $color-asphalt;
  text-decoration: none;

  &:hover {
    border-color: $color-action;
    color: $color-action;
    text-decoration: none;
  }
}
</style>
