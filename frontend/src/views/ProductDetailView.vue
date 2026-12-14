<script setup lang="ts">
import { ref, useTemplateRef, watch } from 'vue'
import { RouterLink } from 'vue-router'
import ProductForm from '@/components/inventory/ProductForm.vue'
import StockAdjustmentForm from '@/components/inventory/StockAdjustmentForm.vue'
import StockEntryForm from '@/components/inventory/StockEntryForm.vue'
import StockLevelBadge from '@/components/inventory/StockLevelBadge.vue'
import StockMovements from '@/components/inventory/StockMovements.vue'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppIcon from '@/components/ui/AppIcon.vue'
import AppModal from '@/components/ui/AppModal.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import { usePermissions } from '@/composables/usePermissions'
import { useRequest } from '@/composables/useRequest'
import { useSubmit } from '@/composables/useSubmit'
import { useToast } from '@/composables/useToast'
import { adjustStock, getProduct, registerStockEntry, updateProduct } from '@/services/products'
import type {
  Product,
  ProductPayload,
  StockAdjustmentPayload,
  StockEntryPayload,
} from '@/types/product'
import { formatMoney, formatQuantity, orDash } from '@/utils/format'

/**
 * Detalle de un producto: existencia, entradas, ajustes e historial. Cada
 * acción reemplaza el producto con la respuesta de la API y recarga el
 * historial.
 */
const props = defineProps<{
  id: number
}>()

const toast = useToast()

// Mover existencias pide stock.manage; cambiar los datos del producto, products.manage.
const { can } = usePermissions()

const { data: product, error: loadError, run: load } = useRequest(getProduct)
const movements = useTemplateRef<InstanceType<typeof StockMovements>>('movements')

watch(
  () => props.id,
  (id) => {
    product.value = null
    void load(id)
  },
  { immediate: true },
)

/** Muestra el producto que devolvió la API y el movimiento nuevo en el historial. */
function applyResult(updated: Product): void {
  product.value = updated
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

async function saveEntry(payload: StockEntryPayload): Promise<void> {
  const saved = await submit(async () => {
    applyResult(await registerStockEntry(props.id, payload))
  })
  if (saved) {
    dialog.value = null
    toast.success('Entrada registrada.')
  }
}

async function saveAdjustment(payload: StockAdjustmentPayload): Promise<void> {
  const before = product.value?.stock
  const saved = await submit(async () => {
    applyResult(await adjustStock(props.id, payload))
  })
  if (saved) {
    dialog.value = null
    toast.success(
      product.value?.stock === before
        ? 'La existencia coincidía: no se registró ningún ajuste.'
        : 'Ajuste registrado.',
    )
  }
}

async function saveProduct(payload: ProductPayload): Promise<void> {
  const saved = await submit(async () => {
    product.value = await updateProduct(props.id, payload)
  })
  if (saved) {
    dialog.value = null
    toast.success('Producto actualizado.')
  }
}

// Desactivar pide confirmación; reactivar no, porque no quita nada.
const confirmingDeactivate = ref(false)
const { busy: toggling, error: toggleError, submit: submitToggle, reset: resetToggle } = useSubmit()

function payloadOf(current: Product, isActive: boolean): ProductPayload {
  return {
    code: current.code,
    name: current.name,
    description: current.description,
    unit: current.unit,
    price: current.price,
    min_stock: current.min_stock,
    is_active: isActive,
  }
}

async function setActive(isActive: boolean): Promise<void> {
  const current = product.value
  if (!current) return

  const changed = await submitToggle(async () => {
    product.value = await updateProduct(current.id, payloadOf(current, isActive))
  })
  if (changed) {
    confirmingDeactivate.value = false
    toast.success(isActive ? 'Producto reactivado.' : 'Producto desactivado.')
  } else if (toggleError.value && !confirmingDeactivate.value) {
    toast.error(toggleError.value.message)
  }
}

function askDeactivate(): void {
  resetToggle()
  confirmingDeactivate.value = true
}
</script>

<template>
  <section aria-labelledby="product-title">
    <RouterLink :to="{ name: 'products' }" class="back-link">
      <AppIcon name="arrow-left" :size="16" />
      Inventario
    </RouterLink>

    <template v-if="loadError">
      <h1 id="product-title" class="page-title mb-4">Producto</h1>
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

    <p v-else-if="!product" class="empty-state">Cargando producto…</p>

    <template v-else>
      <header class="page-header">
        <div>
          <p class="record-eyebrow text-data">{{ product.code }}</p>
          <h1 id="product-title" class="page-title record-title">
            {{ product.name }}
            <StockLevelBadge :product="product" class="record-status" />
          </h1>
        </div>
        <div v-if="can('stock.manage')" class="page-actions">
          <button type="button" class="btn btn-primary" @click="open('entry')">
            <AppIcon name="stock-in" :size="18" />
            Registrar entrada
          </button>
          <button type="button" class="btn btn-outline-secondary" @click="open('adjustment')">
            <AppIcon name="stock-count" :size="18" />
            Ajustar por conteo
          </button>
        </div>
      </header>

      <AppAlert v-if="!product.is_active" variant="warning" class="mb-4">
        Este producto está desactivado: no se puede agregar a órdenes nuevas.
      </AppAlert>

      <div class="row g-4">
        <div class="col-lg-4">
          <section class="panel" aria-labelledby="stock-title">
            <header class="panel-header">
              <h2 id="stock-title" class="panel-title">Existencia</h2>
            </header>
            <div class="panel-body">
              <p class="stock-figure mb-1">
                <span class="text-data" data-testid="product-stock">
                  {{ formatQuantity(product.stock) }}
                </span>
                <span class="stock-unit">{{ product.unit }}</span>
              </p>
              <p class="stock-minimum mb-0">
                Mínimo: <span class="text-data">{{ formatQuantity(product.min_stock) }}</span>
              </p>
            </div>
          </section>
        </div>

        <div class="col-lg-8">
          <section class="panel" aria-labelledby="product-data-title">
            <header class="panel-header">
              <h2 id="product-data-title" class="panel-title">Datos del producto</h2>
              <div v-if="can('products.manage')" class="d-flex gap-2">
                <button
                  type="button"
                  class="btn btn-sm btn-outline-secondary"
                  @click="open('edit')"
                >
                  <AppIcon name="edit" :size="16" />
                  Editar
                </button>
                <button
                  v-if="product.is_active"
                  type="button"
                  class="btn btn-sm btn-outline-danger"
                  @click="askDeactivate"
                >
                  <AppIcon name="power" :size="16" />
                  Desactivar
                </button>
                <button
                  v-else
                  type="button"
                  class="btn btn-sm btn-outline-secondary"
                  :disabled="toggling"
                  @click="setActive(true)"
                >
                  <AppIcon name="power" :size="16" />
                  {{ toggling ? 'Reactivando…' : 'Reactivar' }}
                </button>
              </div>
            </header>
            <dl class="data-list panel-body">
              <div>
                <dt>Precio de venta</dt>
                <dd class="text-data">{{ formatMoney(product.price) }}</dd>
              </div>
              <div>
                <dt>Costo de la última entrada</dt>
                <dd class="text-data">{{ formatMoney(product.cost) }}</dd>
              </div>
              <div>
                <dt>Unidad</dt>
                <dd>{{ product.unit }}</dd>
              </div>
              <div>
                <dt>Estado</dt>
                <dd>{{ product.is_active ? 'Activo' : 'Desactivado' }}</dd>
              </div>
              <div class="data-list-wide">
                <dt>Descripción</dt>
                <dd class="text-block">{{ orDash(product.description) }}</dd>
              </div>
            </dl>
          </section>
        </div>

        <div class="col-12">
          <StockMovements ref="movements" :product-id="product.id" />
        </div>
      </div>

      <AppModal :open="dialog === 'entry'" title="Registrar entrada" @close="dialog = null">
        <StockEntryForm
          form-id="stock-entry-form"
          :product="product"
          :error="saveError"
          @submit="saveEntry"
        />
        <template #footer>
          <button type="button" class="btn btn-outline-secondary" @click="dialog = null">
            Cancelar
          </button>
          <button type="submit" form="stock-entry-form" class="btn btn-primary" :disabled="saving">
            {{ saving ? 'Guardando…' : 'Registrar' }}
          </button>
        </template>
      </AppModal>

      <AppModal :open="dialog === 'adjustment'" title="Ajustar por conteo" @close="dialog = null">
        <StockAdjustmentForm
          form-id="stock-adjustment-form"
          :product="product"
          :error="saveError"
          @submit="saveAdjustment"
        />
        <template #footer>
          <button type="button" class="btn btn-outline-secondary" @click="dialog = null">
            Cancelar
          </button>
          <button
            type="submit"
            form="stock-adjustment-form"
            class="btn btn-primary"
            :disabled="saving"
          >
            {{ saving ? 'Guardando…' : 'Ajustar' }}
          </button>
        </template>
      </AppModal>

      <AppModal :open="dialog === 'edit'" title="Editar producto" @close="dialog = null">
        <ProductForm
          form-id="product-edit-form"
          :product="product"
          :error="saveError"
          @submit="saveProduct"
        />
        <template #footer>
          <button type="button" class="btn btn-outline-secondary" @click="dialog = null">
            Cancelar
          </button>
          <button type="submit" form="product-edit-form" class="btn btn-primary" :disabled="saving">
            {{ saving ? 'Guardando…' : 'Guardar' }}
          </button>
        </template>
      </AppModal>

      <ConfirmDialog
        :open="confirmingDeactivate"
        title="Desactivar producto"
        confirm-label="Desactivar"
        busy-label="Desactivando…"
        :busy="toggling"
        :error="toggleError?.message"
        @confirm="setActive(false)"
        @close="confirmingDeactivate = false"
      >
        <p class="mb-0">
          ¿Desactivar <strong>{{ product.name }}</strong>? Ya no se podrá agregar a órdenes nuevas.
          Su historial y las órdenes que ya lo usan no cambian, y se puede reactivar después.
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

.stock-figure {
  display: flex;
  align-items: baseline;
  gap: $space-2;
  font-family: $font-heading;
  font-size: 2.5rem;
  font-weight: 600;
  line-height: 1.1;
}

.stock-unit {
  color: $color-steel;
  font-size: 1rem;
  font-weight: 400;
}

.stock-minimum {
  color: $color-steel;
}

.text-block {
  white-space: pre-line;
}
</style>
