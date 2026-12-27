<script setup lang="ts">
import { computed, onBeforeUnmount, reactive, ref, shallowRef } from 'vue'
import FormErrorAlert from '@/components/ui/FormErrorAlert.vue'
import FormField from '@/components/ui/FormField.vue'
import MaskedInput from '@/components/ui/MaskedInput.vue'
import { useRequest } from '@/composables/useRequest'
import type { ApiError } from '@/services/apiError'
import { listProducts } from '@/services/products'
import type { Product } from '@/types/product'
import type { WorkOrderItem, WorkOrderItemPayload } from '@/types/workOrder'
import { formatMoney, formatQuantity } from '@/utils/format'
import { twoDecimalsMask } from '@/utils/inputMasks'

/**
 * Repuesto de una orden: descripción, cantidad y precio unitario.
 * Cantidad y precio se emiten como texto, tal como se escribieron: la API
 * valida que tengan hasta 2 decimales y calcula el subtotal.
 *
 * Un repuesto nuevo puede salir del inventario: al elegir el producto se
 * llenan descripción y precio, que se pueden cambiar, y la API descuenta
 * su existencia. Una línea ya guardada conserva su producto y su tipo: las
 * de mano de obra anteriores se pueden corregir, pero no se agregan más.
 */
const props = withDefaults(
  defineProps<{
    formId: string
    /** Línea a editar; sin ella, el formulario crea una nueva. */
    item?: WorkOrderItem | null
    error?: ApiError | null
  }>(),
  { item: null, error: null },
)

const emit = defineEmits<{
  submit: [payload: WorkOrderItemPayload]
}>()

const FIELDS = ['product_id', 'description', 'quantity', 'unit_price'] as const

const type = props.item?.type ?? 'part'

const values = reactive({
  description: props.item?.description ?? '',
  quantity: props.item?.quantity ?? '1',
  unitPrice: props.item?.unit_price ?? '',
})

const fieldErrors = computed(() => props.error?.fieldErrors() ?? {})

// Producto del inventario. Al editar, el de la línea, que ya no cambia.
interface SelectedProduct {
  id: number
  code: string
  unit: string
  /** Solo se conoce al elegirlo en el buscador. */
  stock?: string
}

const lockedProduct = props.item?.product ?? null
const selected = shallowRef<SelectedProduct | null>(lockedProduct)

/** El buscador solo aparece en un repuesto nuevo que aún no tiene producto. */
const canSearch = computed(() => props.item === null && !selected.value)

// Buscador: espera a que se deje de escribir y solo lista productos activos.
const SEARCH_DELAY_MS = 300
const searchInput = ref('')
const searchedTerm = ref('')
const { data: results, loading: searching, error: searchError, run: search } = useRequest(listProducts)
let searchTimer: ReturnType<typeof setTimeout> | undefined

function onSearchInput(): void {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(runSearch, SEARCH_DELAY_MS)
}

function runSearch(): void {
  clearTimeout(searchTimer)
  const term = searchInput.value.trim()
  searchedTerm.value = term
  if (term === '') {
    results.value = null
    return
  }
  void search({ search: term })
}

onBeforeUnmount(() => clearTimeout(searchTimer))

function hasStock(product: Product): boolean {
  return Number.parseFloat(product.stock) > 0
}

const searchStatus = computed(() => {
  if (!searchedTerm.value) return ''
  if (searching.value) return 'Buscando…'
  if (searchError.value) return searchError.value.message
  const count = results.value?.data.length ?? 0
  if (count === 0) return `Ningún producto activo coincide con "${searchedTerm.value}".`
  return count === 1 ? '1 producto' : `${count} productos`
})

function choose(product: Product): void {
  selected.value = { id: product.id, code: product.code, unit: product.unit, stock: product.stock }
  values.description = product.name
  values.unitPrice = product.price
  searchInput.value = ''
  searchedTerm.value = ''
  results.value = null
}

/** Vuelve a un repuesto escrito a mano; lo ya escrito se conserva. */
function clearProduct(): void {
  selected.value = null
}

function onSubmit(): void {
  emit('submit', {
    type,
    ...(selected.value ? { product_id: selected.value.id } : {}),
    description: values.description.trim(),
    quantity: values.quantity.trim(),
    unit_price: values.unitPrice.trim(),
  })
}
</script>

<template>
  <form :id="formId" class="row g-3" novalidate @submit.prevent="onSubmit">
    <div v-if="error" class="col-12">
      <FormErrorAlert :error="error" :fields="FIELDS" />
    </div>

    <!-- Producto elegido, o el de una línea del inventario. -->
    <div v-if="selected" class="col-12">
      <div class="selected-product" data-testid="selected-product">
        <span>
          Del inventario: <strong class="text-data">{{ selected.code }}</strong>
          <template v-if="selected.stock !== undefined">
            · hay <span class="text-data">{{ formatQuantity(selected.stock) }}</span> {{ selected.unit }}
          </template>
        </span>
        <button
          v-if="!lockedProduct"
          type="button"
          class="btn btn-sm btn-link p-0"
          @click="clearProduct"
        >
          Quitar
        </button>
      </div>
      <p v-if="lockedProduct" class="form-text mb-0">
        Una línea del inventario no cambia de producto: quítala y agrega otra.
      </p>
      <div v-if="fieldErrors.product_id" class="invalid-feedback d-block">
        {{ fieldErrors.product_id }}
      </div>
    </div>

    <!-- Buscador de productos: solo en un repuesto nuevo. -->
    <div v-else-if="canSearch" class="col-12">
      <label :for="`${formId}-product-search`" class="form-label">Buscar en el inventario</label>
      <input
        :id="`${formId}-product-search`"
        v-model="searchInput"
        type="search"
        class="form-control"
        :class="{ 'is-invalid': fieldErrors.product_id }"
        placeholder="Código o nombre del repuesto"
        maxlength="100"
        autocomplete="off"
        :aria-describedby="`${formId}-product-hint ${formId}-product-status`"
        @input="onSearchInput"
        @keydown.enter.prevent="runSearch"
      />
      <p :id="`${formId}-product-hint`" class="form-text mb-0">
        Si no está en el inventario, escribe la descripción y el precio: la línea no descuenta existencia.
      </p>
      <div v-if="fieldErrors.product_id" class="invalid-feedback d-block">
        {{ fieldErrors.product_id }}
      </div>
      <p :id="`${formId}-product-status`" class="product-search-status mb-0" role="status">
        {{ searchStatus }}
      </p>
      <ul v-if="results && results.data.length" class="product-results" data-testid="product-results">
        <li v-for="product in results.data" :key="product.id">
          <button
            type="button"
            class="product-option"
            :disabled="!hasStock(product)"
            @click="choose(product)"
          >
            <span class="product-option-name">
              <span class="text-data">{{ product.code }}</span> {{ product.name }}
            </span>
            <span class="product-option-meta">
              <template v-if="hasStock(product)">
                hay <span class="text-data">{{ formatQuantity(product.stock) }}</span> {{ product.unit }}
              </template>
              <template v-else>Sin existencia</template>
              · <span class="text-data">{{ formatMoney(product.price) }}</span>
            </span>
          </button>
        </li>
      </ul>
    </div>

    <FormField
      v-slot="field"
      class="col-12"
      label="Descripción"
      required
      :error="fieldErrors.description"
    >
      <input
        :id="field.id"
        v-model="values.description"
        type="text"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        maxlength="255"
        required
        autofocus
      />
    </FormField>

    <FormField
      v-slot="field"
      class="col-6"
      label="Cantidad"
      required
      :hint="selected ? `En ${selected.unit}; hasta 2 decimales.` : 'Hasta 2 decimales.'"
      :error="fieldErrors.quantity"
    >
      <MaskedInput
        :id="field.id"
        v-model="values.quantity"
        :mask="twoDecimalsMask"
        inputmode="decimal"
        class="form-control text-data"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        autocomplete="off"
        required
      />
    </FormField>

    <FormField
      v-slot="field"
      class="col-6"
      label="Precio unitario"
      required
      hint="En dólares; 0 si no se cobra."
      :error="fieldErrors.unit_price"
    >
      <div class="input-group" :class="{ 'has-validation': field.invalid }">
        <span class="input-group-text">$</span>
        <MaskedInput
          :id="field.id"
          v-model="values.unitPrice"
          :mask="twoDecimalsMask"
          inputmode="decimal"
          class="form-control text-data"
          :class="{ 'is-invalid': field.invalid }"
          :aria-invalid="field.invalid"
          :aria-describedby="field.describedBy"
          autocomplete="off"
          required
        />
      </div>
    </FormField>
  </form>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.selected-product {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  justify-content: space-between;
  gap: $space-2 $space-4;
  padding: $space-2 $space-3;
  border: 1px solid $color-line;
  border-radius: $radius-control;
  background: $color-paper;
}

.product-search-status {
  min-height: 1.25rem;
  margin-top: $space-1;
  color: $color-steel;
  font-size: 0.875rem;
}

.product-results {
  max-height: 14rem;
  margin: $space-1 0 0;
  padding: 0;
  overflow-y: auto;
  border: 1px solid $color-line;
  border-radius: $radius-control;
  list-style: none;

  li + li {
    border-top: 1px solid $color-line;
  }
}

.product-option {
  display: flex;
  flex-direction: column;
  width: 100%;
  padding: $space-2 $space-3;
  border: 0;
  background: $color-surface;
  color: inherit;
  text-align: left;

  &:hover:not(:disabled),
  &:focus-visible {
    background: $color-paper;
  }

  &:disabled {
    color: $color-steel;
    cursor: not-allowed;
  }
}

.product-option-meta {
  color: $color-steel;
  font-size: 0.8125rem;
}
</style>
