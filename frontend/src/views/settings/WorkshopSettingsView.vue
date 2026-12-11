<script setup lang="ts">
import { ref } from 'vue'
import WorkshopSettingsForm from '@/components/settings/WorkshopSettingsForm.vue'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppIcon from '@/components/ui/AppIcon.vue'
import AppModal from '@/components/ui/AppModal.vue'
import { useRequest } from '@/composables/useRequest'
import { useSubmit } from '@/composables/useSubmit'
import { useToast } from '@/composables/useToast'
import { getWorkshopSettings, updateWorkshopSettings } from '@/services/settings'
import type { WorkshopSettingsPayload } from '@/types/settings'
import { formatDateTime, orDash } from '@/utils/format'
import { formatNit, formatNrc } from '@/utils/taxId'

/** Datos del taller: los usarán el cobro y la factura. */
const toast = useToast()

const { data: settings, error: loadError, run: load } = useRequest(getWorkshopSettings)
load()

const editOpen = ref(false)
const { busy: saving, error: saveError, submit, reset } = useSubmit()

function openEdit(): void {
  reset()
  editOpen.value = true
}

async function save(payload: WorkshopSettingsPayload): Promise<void> {
  const saved = await submit(async () => {
    settings.value = await updateWorkshopSettings(payload)
  })
  if (saved) {
    editOpen.value = false
    toast.success('Datos del taller guardados.')
  }
}
</script>

<template>
  <AppAlert v-if="loadError">
    <p class="mb-2">{{ loadError.message }}</p>
    <button type="button" class="btn btn-sm btn-outline-danger" @click="load()">Reintentar</button>
  </AppAlert>

  <p v-else-if="!settings" class="empty-state">Cargando datos del taller…</p>

  <section v-else class="panel" aria-labelledby="workshop-title">
    <header class="panel-header">
      <h2 id="workshop-title" class="panel-title">Datos del taller</h2>
      <button
        v-if="settings.configured"
        type="button"
        class="btn btn-sm btn-outline-secondary"
        @click="openEdit"
      >
        <AppIcon name="edit" :size="16" />
        Editar
      </button>
    </header>

    <div v-if="!settings.configured" class="panel-body">
      <AppAlert variant="info">
        <p class="mb-2">
          Aún no has llenado los datos del taller. El cobro y la factura los van a necesitar.
        </p>
        <button type="button" class="btn btn-sm btn-primary" @click="openEdit">
          Llenar los datos
        </button>
      </AppAlert>
    </div>

    <template v-else>
      <dl class="data-list panel-body">
        <div>
          <dt>Nombre comercial</dt>
          <dd>{{ settings.trade_name }}</dd>
        </div>
        <div>
          <dt>Razón social</dt>
          <dd>{{ orDash(settings.legal_name) }}</dd>
        </div>
        <div>
          <dt>NIT</dt>
          <dd class="text-data">{{ orDash(formatNit(settings.nit)) }}</dd>
        </div>
        <div>
          <dt>NRC</dt>
          <dd class="text-data">{{ orDash(formatNrc(settings.nrc)) }}</dd>
        </div>
        <div class="data-list-wide">
          <dt>Giro</dt>
          <dd>{{ orDash(settings.economic_activity) }}</dd>
        </div>
        <div class="data-list-wide">
          <dt>Dirección</dt>
          <dd>{{ orDash(settings.address) }}</dd>
        </div>
        <div>
          <dt>Teléfono</dt>
          <dd class="text-data">{{ orDash(settings.phone) }}</dd>
        </div>
        <div>
          <dt>Correo</dt>
          <dd>{{ orDash(settings.email) }}</dd>
        </div>
      </dl>
      <p v-if="settings.updated_by" class="workshop-edited panel-body">
        Último cambio por {{ settings.updated_by.name }}: {{ formatDateTime(settings.updated_at) }}
      </p>
    </template>
  </section>

  <AppModal :open="editOpen" title="Datos del taller" @close="editOpen = false">
    <WorkshopSettingsForm
      v-if="settings"
      form-id="workshop-settings-form"
      :settings="settings"
      :error="saveError"
      @submit="save"
    />
    <template #footer>
      <button type="button" class="btn btn-outline-secondary" @click="editOpen = false">
        Cancelar
      </button>
      <button
        type="submit"
        form="workshop-settings-form"
        class="btn btn-primary"
        :disabled="saving"
      >
        {{ saving ? 'Guardando…' : 'Guardar' }}
      </button>
    </template>
  </AppModal>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.workshop-edited {
  margin: 0;
  padding-top: 0;
  color: $color-steel;
  font-size: 0.875rem;
}
</style>
