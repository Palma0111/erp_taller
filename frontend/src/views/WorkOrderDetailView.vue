<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppIcon from '@/components/ui/AppIcon.vue'
import AppModal from '@/components/ui/AppModal.vue'
import WorkOrderDetailsForm from '@/components/workOrders/WorkOrderDetailsForm.vue'
import WorkOrderStatusBadge from '@/components/workOrders/WorkOrderStatusBadge.vue'
import { useRequest } from '@/composables/useRequest'
import { useSubmit } from '@/composables/useSubmit'
import { useToast } from '@/composables/useToast'
import { getWorkOrder, updateWorkOrder } from '@/services/workOrders'
import type { WorkOrderUpdatePayload } from '@/types/workOrder'
import { formatDateTime, formatMileage, orDash } from '@/utils/format'

/**
 * Detalle de una orden. Lo que se puede hacer con ella (editar, cambiar de
 * estado, tocar líneas) lo dice la API en cada respuesta; aquí solo se
 * muestra. Toda acción reemplaza la orden con la respuesta de la API.
 */
const props = defineProps<{
  id: number
}>()

const toast = useToast()

const { data: order, error: loadError, run: load } = useRequest(getWorkOrder)

watch(
  () => props.id,
  (id) => {
    order.value = null
    load(id)
  },
  { immediate: true },
)

// Fecha de cierre: la de entrega o la de cancelación, según cómo terminó.
const closing = computed(() => {
  if (order.value?.delivered_at) return { label: 'Entregada', at: order.value.delivered_at }
  if (order.value?.cancelled_at) return { label: 'Cancelada', at: order.value.cancelled_at }
  return null
})

// Editar falla, diagnóstico, notas y fecha prometida.
const editOpen = ref(false)
const { busy: saving, error: saveError, submit: submitSave, reset: resetSave } = useSubmit()

function openEdit(): void {
  resetSave()
  editOpen.value = true
}

async function save(payload: WorkOrderUpdatePayload): Promise<void> {
  const saved = await submitSave(async () => {
    order.value = await updateWorkOrder(props.id, payload)
  })
  if (saved) {
    editOpen.value = false
    toast.success('Orden actualizada.')
  }
}
</script>

<template>
  <section aria-labelledby="work-order-title">
    <RouterLink :to="{ name: 'work-orders' }" class="back-link">
      <AppIcon name="arrow-left" :size="16" />
      Órdenes de trabajo
    </RouterLink>

    <template v-if="loadError">
      <h1 id="work-order-title" class="page-title mb-4">Orden de trabajo</h1>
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

    <p v-else-if="!order" class="empty-state">Cargando orden…</p>

    <template v-else>
      <header class="page-header">
        <div>
          <p class="record-eyebrow">Orden de trabajo</p>
          <h1 id="work-order-title" class="page-title record-title">
            <span class="text-data">{{ order.folio }}</span>
            <WorkOrderStatusBadge :status="order.status" class="record-status" />
          </h1>
        </div>
      </header>

      <div class="row g-4">
        <div class="col-lg-8">
          <section class="panel" aria-labelledby="work-title">
            <header class="panel-header">
              <h2 id="work-title" class="panel-title">Trabajo</h2>
              <button
                v-if="order.editable"
                type="button"
                class="btn btn-sm btn-outline-secondary"
                @click="openEdit"
              >
                <AppIcon name="edit" :size="16" />
                Editar
              </button>
            </header>
            <dl class="data-list panel-body">
              <div class="data-list-wide">
                <dt>Falla reportada</dt>
                <dd class="text-block">{{ order.reported_issue }}</dd>
              </div>
              <div class="data-list-wide">
                <dt>Diagnóstico</dt>
                <dd class="text-block">{{ orDash(order.diagnosis) }}</dd>
              </div>
              <div class="data-list-wide">
                <dt>Notas</dt>
                <dd class="text-block">{{ orDash(order.notes) }}</dd>
              </div>
            </dl>
          </section>
        </div>

        <div class="col-lg-4">
          <section class="panel" aria-labelledby="order-data-title">
            <header class="panel-header">
              <h2 id="order-data-title" class="panel-title">Datos de la orden</h2>
            </header>
            <dl class="data-list panel-body">
              <div class="data-list-wide">
                <dt>Vehículo</dt>
                <dd>
                  <RouterLink
                    :to="{ name: 'vehicle-record', params: { id: order.vehicle.id } }"
                    class="plate"
                    :aria-label="`Expediente del vehículo ${order.vehicle.plate}`"
                  >
                    {{ order.vehicle.plate }}
                  </RouterLink>
                  <span class="ms-2">{{ order.vehicle.brand }} {{ order.vehicle.model }}</span>
                </dd>
              </div>
              <div class="data-list-wide">
                <dt>Cliente</dt>
                <dd>
                  <RouterLink :to="{ name: 'client-detail', params: { id: order.client.id } }">
                    {{ order.client.name }}
                  </RouterLink>
                  <span class="d-block text-data">{{ order.client.phone }}</span>
                </dd>
              </div>
              <div>
                <dt>Km de entrada</dt>
                <dd class="text-data">{{ formatMileage(order.mileage_in) }}</dd>
              </div>
              <div>
                <dt>Abrió</dt>
                <dd>{{ order.creator.name }}</dd>
              </div>
              <div>
                <dt>Abierta</dt>
                <dd class="text-data">{{ formatDateTime(order.created_at) }}</dd>
              </div>
              <div>
                <dt>Prometida</dt>
                <dd class="text-data">{{ formatDateTime(order.promised_at) }}</dd>
              </div>
              <div v-if="order.started_at">
                <dt>Iniciada</dt>
                <dd class="text-data">{{ formatDateTime(order.started_at) }}</dd>
              </div>
              <div v-if="order.completed_at">
                <dt>Terminada</dt>
                <dd class="text-data">{{ formatDateTime(order.completed_at) }}</dd>
              </div>
              <div v-if="closing">
                <dt>{{ closing.label }}</dt>
                <dd class="text-data">{{ formatDateTime(closing.at) }}</dd>
              </div>
            </dl>
          </section>
        </div>
      </div>

      <AppModal :open="editOpen" title="Editar orden" @close="editOpen = false">
        <WorkOrderDetailsForm
          form-id="work-order-details-form"
          :order="order"
          :error="saveError"
          @submit="save"
        />
        <template #footer>
          <button type="button" class="btn btn-outline-secondary" @click="editOpen = false">
            Cancelar
          </button>
          <button
            type="submit"
            form="work-order-details-form"
            class="btn btn-primary"
            :disabled="saving"
          >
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

.record-status {
  font-size: 0.875rem;
}

// Los textos largos conservan los saltos de línea con que se escribieron.
.text-block {
  white-space: pre-line;
}
</style>
