<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/ui/AppIcon.vue'
import AppModal from '@/components/ui/AppModal.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import ModuleLink from '@/components/ui/ModuleLink.vue'
import { usePermissions } from '@/composables/usePermissions'
import { useSubmit } from '@/composables/useSubmit'
import { useToast } from '@/composables/useToast'
import { addWorkOrderItem, removeWorkOrderItem, updateWorkOrderItem } from '@/services/workOrders'
import type { WorkOrder, WorkOrderItem, WorkOrderItemPayload } from '@/types/workOrder'
import { formatMoney, formatQuantity } from '@/utils/format'
import WorkOrderItemForm from './WorkOrderItemForm.vue'

/**
 * Líneas de una orden con su total. Cada cambio devuelve la orden completa
 * con el total recalculado por la API, y se entrega a la vista con
 * `changed`: aquí no se suma nada. Si la orden ya no admite cambios (otra
 * persona la terminó), se pide recargarla con `stale`. Los demás rechazos,
 * como una existencia insuficiente, se quedan en el formulario.
 */
const props = defineProps<{
  order: WorkOrder
}>()

const emit = defineEmits<{
  changed: [order: WorkOrder]
  stale: []
}>()

const toast = useToast()
const { can } = usePermissions()

/** Se pueden tocar las líneas: el estado lo permite y el rol también. */
const editable = computed(() => props.order.items_editable && can('work_orders.items'))

/** La orden cambió de estado mientras se editaba: lo que se ve ya no es actual. */
const ITEMS_LOCKED = 'WORK_ORDER_ITEMS_LOCKED'

// Agregar o editar
const formOpen = ref(false)
const editing = ref<WorkOrderItem | null>(null)
const { busy: saving, error: saveError, submit: submitSave, reset: resetSave } = useSubmit()

function openCreate(): void {
  editing.value = null
  resetSave()
  formOpen.value = true
}

function openEdit(item: WorkOrderItem): void {
  editing.value = item
  resetSave()
  formOpen.value = true
}

async function save(payload: WorkOrderItemPayload): Promise<void> {
  const target = editing.value
  const saved = await submitSave(async () => {
    emit(
      'changed',
      target
        ? await updateWorkOrderItem(props.order.id, target.id, payload)
        : await addWorkOrderItem(props.order.id, payload),
    )
  })
  if (saved) {
    formOpen.value = false
    toast.success(target ? 'Línea actualizada.' : 'Línea agregada.')
  } else if (saveError.value?.code === ITEMS_LOCKED) {
    emit('stale')
  }
}

// Quitar
const removing = ref<WorkOrderItem | null>(null)
const { busy: deleting, error: deleteError, submit: submitDelete, reset: resetDelete } = useSubmit()

function askRemove(item: WorkOrderItem): void {
  resetDelete()
  removing.value = item
}

async function confirmRemove(): Promise<void> {
  const target = removing.value
  if (!target) return

  const removed = await submitDelete(async () => {
    emit('changed', await removeWorkOrderItem(props.order.id, target.id))
  })
  if (removed) {
    removing.value = null
    toast.success('Línea eliminada.')
  } else if (deleteError.value?.code === ITEMS_LOCKED) {
    emit('stale')
  }
}
</script>

<template>
  <section class="panel" aria-labelledby="items-title">
    <header class="panel-header">
      <h2 id="items-title" class="panel-title">Repuestos</h2>
      <button
        v-if="editable"
        type="button"
        class="btn btn-sm btn-primary"
        @click="openCreate"
      >
        <AppIcon name="plus" :size="16" />
        Agregar línea
      </button>
      <span v-else class="items-locked">Solo lectura</span>
    </header>

    <p v-if="order.items.length === 0" class="empty-state mb-0">
      {{
        editable
          ? 'Aún no hay líneas. Agrega los repuestos de esta orden.'
          : 'Esta orden no tiene líneas.'
      }}
    </p>

    <div v-else class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th scope="col">Descripción</th>
            <th scope="col" class="d-none d-md-table-cell text-end">Cantidad</th>
            <th scope="col" class="d-none d-md-table-cell text-end">Precio unit.</th>
            <th scope="col" class="text-end">Subtotal</th>
            <th v-if="editable" scope="col" class="text-end">
              <span class="visually-hidden">Acciones</span>
            </th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="item in order.items" :key="item.id">
            <td>
              {{ item.description }}
              <!-- Solo en órdenes anteriores: ya no se agrega mano de obra. -->
              <span v-if="item.type === 'labor'" class="item-type">{{ item.type_label }}</span>
              <ModuleLink
                v-if="item.product"
                :to="{ name: 'product-detail', params: { id: item.product.id } }"
                class="item-product text-data"
                :aria-label="`Producto ${item.product.code} del inventario`"
              >
                {{ item.product.code }}
              </ModuleLink>
              <!-- En móvil, cantidad y precio van bajo la descripción. -->
              <div class="item-meta d-md-none">
                <span class="text-data">
                  {{ formatQuantity(item.quantity) }} × {{ formatMoney(item.unit_price) }}
                </span>
              </div>
            </td>
            <td class="d-none d-md-table-cell text-data text-end text-nowrap">
              {{ formatQuantity(item.quantity) }}
            </td>
            <td class="d-none d-md-table-cell text-data text-end text-nowrap">
              {{ formatMoney(item.unit_price) }}
            </td>
            <td class="text-data text-end text-nowrap">{{ formatMoney(item.subtotal) }}</td>
            <td v-if="editable">
              <div class="table-actions">
                <button
                  type="button"
                  class="btn btn-sm btn-outline-secondary btn-icon"
                  :aria-label="`Editar ${item.description}`"
                  title="Editar"
                  @click="openEdit(item)"
                >
                  <AppIcon name="edit" :size="16" />
                </button>
                <button
                  type="button"
                  class="btn btn-sm btn-outline-danger btn-icon"
                  :aria-label="`Eliminar ${item.description}`"
                  title="Eliminar"
                  @click="askRemove(item)"
                >
                  <AppIcon name="trash" :size="16" />
                </button>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <footer class="panel-footer items-total">
      <span>Total de la orden</span>
      <strong class="text-data" data-testid="order-total">{{ formatMoney(order.total) }}</strong>
    </footer>

    <AppModal
      :open="formOpen"
      :title="editing ? 'Editar línea' : 'Agregar línea'"
      @close="formOpen = false"
    >
      <WorkOrderItemForm
        form-id="work-order-item-form"
        :item="editing"
        :error="saveError"
        @submit="save"
      />
      <template #footer>
        <button type="button" class="btn btn-outline-secondary" @click="formOpen = false">
          Cancelar
        </button>
        <button type="submit" form="work-order-item-form" class="btn btn-primary" :disabled="saving">
          {{ saving ? 'Guardando…' : 'Guardar' }}
        </button>
      </template>
    </AppModal>

    <ConfirmDialog
      :open="removing !== null"
      title="Eliminar línea"
      :busy="deleting"
      :error="deleteError?.message"
      @confirm="confirmRemove"
      @close="removing = null"
    >
      <p class="mb-0">
        ¿Eliminar <strong>{{ removing?.description }}</strong>? Se restarán
        <span class="text-data">{{ formatMoney(removing?.subtotal ?? '0') }}</span> del total.
      </p>
    </ConfirmDialog>
  </section>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.items-locked {
  color: $color-steel;
  font-size: 0.875rem;
}

.item-product {
  display: block;
  width: fit-content;
  margin-top: $space-1;
  font-size: 0.8125rem;
}

.item-type {
  display: block;
  color: $color-steel;
  font-size: 0.8125rem;
}

.item-meta {
  margin-top: $space-1;
  color: $color-steel;
  font-size: 0.8125rem;
}

.items-total {
  display: flex;
  align-items: baseline;
  justify-content: flex-end;
  gap: $space-4;
  font-family: $font-heading;

  strong {
    font-size: 1.125rem;
  }
}
</style>
