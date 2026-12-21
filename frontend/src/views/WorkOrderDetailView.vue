<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppIcon from '@/components/ui/AppIcon.vue'
import AppModal from '@/components/ui/AppModal.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import WorkOrderDetailsForm from '@/components/workOrders/WorkOrderDetailsForm.vue'
import WorkOrderItems from '@/components/workOrders/WorkOrderItems.vue'
import WorkOrderStatusBadge from '@/components/workOrders/WorkOrderStatusBadge.vue'
import { usePermissions } from '@/composables/usePermissions'
import { useRequest } from '@/composables/useRequest'
import { useSubmit } from '@/composables/useSubmit'
import { useToast } from '@/composables/useToast'
import { WORK_ORDER_STATUS_ACTIONS, workOrderStatusInfo } from '@/config/workOrderStatus'
import { changeWorkOrderStatus, getWorkOrder, updateWorkOrder } from '@/services/workOrders'
import type { WorkOrderStatus, WorkOrderUpdatePayload } from '@/types/workOrder'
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

// Editar pide work_orders.diagnose. Sin work_orders.manage solo se cambian el
// diagnóstico y las notas. Los cambios de estado ya vienen filtrados por la API.
const { can } = usePermissions()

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

// Cambios de estado: un botón por cada uno que la API permite.
type TargetStatus = keyof typeof WORK_ORDER_STATUS_ACTIONS

const actions = computed(() =>
  (order.value?.allowed_transitions ?? [])
    .filter((status): status is TargetStatus => status in WORK_ORDER_STATUS_ACTIONS)
    .map((status) => ({ status, ...WORK_ORDER_STATUS_ACTIONS[status] })),
)

const { busy: changing, error: changeError, submit: submitChange, reset: resetChange } = useSubmit()
const confirming = ref<WorkOrderStatus | null>(null)

function requestStatus(status: TargetStatus): void {
  resetChange()
  if (WORK_ORDER_STATUS_ACTIONS[status].confirm) {
    confirming.value = status
  } else {
    void applyStatus(status)
  }
}

/**
 * Aplica el cambio y muestra la orden que devuelve la API. Si la API lo
 * rechaza (otra persona la cambió antes), se avisa y se recarga la orden.
 */
async function applyStatus(status: WorkOrderStatus): Promise<void> {
  const changed = await submitChange(async () => {
    order.value = await changeWorkOrderStatus(props.id, status)
  })
  if (changed) {
    confirming.value = null
    const label = workOrderStatusInfo(status).label.toLowerCase()
    toast.success(`Orden ${order.value?.folio} ${label}.`)
  } else if (changeError.value) {
    // En la confirmación el error se ve dentro del diálogo; si no, en un aviso.
    if (!confirming.value) toast.error(changeError.value.message)
    await load(props.id)
  }
}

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
        <div v-if="actions.length" class="page-actions">
          <button
            v-for="action in actions"
            :key="action.status"
            type="button"
            class="btn"
            :class="action.confirm ? 'btn-outline-danger' : 'btn-primary'"
            :disabled="changing"
            @click="requestStatus(action.status)"
          >
            {{ action.label }}
          </button>
        </div>
      </header>

      <div class="row g-4">
        <div class="col-lg-8">
          <section class="panel" aria-labelledby="work-title">
            <header class="panel-header">
              <h2 id="work-title" class="panel-title">Trabajo</h2>
              <button
                v-if="order.editable && can('work_orders.diagnose')"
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
                    :to="{ name: 'fleet-vehicle-detail', params: { id: order.vehicle.id } }"
                    class="plate"
                    :aria-label="`Ficha del vehículo ${order.vehicle.plate}`"
                  >
                    {{ order.vehicle.plate }}
                  </RouterLink>
                  <span class="ms-2">{{ [order.vehicle.brand, order.vehicle.model].filter(Boolean).join(' ') }}</span>
                </dd>
              </div>
              <div class="data-list-wide">
                <dt>Conductor al recibirlo</dt>
                <dd data-testid="order-driver">
                  <template v-if="order.driver">
                    {{ order.driver.name }}
                    <span v-if="order.driver.license_number" class="d-block text-data">
                      Licencia {{ order.driver.license_number }}
                    </span>
                  </template>
                  <template v-else>Sin conductor asignado</template>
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

        <div class="col-12">
          <WorkOrderItems :order="order" @changed="order = $event" @stale="load(id)" />
        </div>
      </div>

      <ConfirmDialog
        :open="confirming === 'cancelled'"
        title="Cancelar orden"
        confirm-label="Cancelar orden"
        busy-label="Cancelando…"
        cancel-label="Volver"
        :busy="changing"
        :error="changeError?.message"
        @confirm="applyStatus('cancelled')"
        @close="confirming = null"
      >
        <p class="mb-0">
          ¿Cancelar la orden <strong class="text-data">{{ order.folio }}</strong>? Ya no se podrá
          editar ni cambiar de estado.
        </p>
      </ConfirmDialog>

      <AppModal :open="editOpen" title="Editar orden" @close="editOpen = false">
        <WorkOrderDetailsForm
          form-id="work-order-details-form"
          :order="order"
          :diagnosis-only="!can('work_orders.manage')"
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
