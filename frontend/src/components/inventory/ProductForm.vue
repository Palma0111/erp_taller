<script setup lang="ts">
import { computed, reactive } from 'vue'
import FormErrorAlert from '@/components/ui/FormErrorAlert.vue'
import FormField from '@/components/ui/FormField.vue'
import MaskedInput from '@/components/ui/MaskedInput.vue'
import type { ApiError } from '@/services/apiError'
import type { Product, ProductPayload } from '@/types/product'
import { productCodeMask, twoDecimalsMask } from '@/utils/inputMasks'

/**
 * Producto del catálogo para crearlo o editarlo. La existencia y el costo no
 * se editan aquí: cambian con entradas y ajustes. Al editar se puede
 * desactivar. La validación es de la API.
 */
const props = withDefaults(
  defineProps<{
    formId: string
    /** Producto a editar; sin él, el formulario crea uno nuevo. */
    product?: Product | null
    error?: ApiError | null
  }>(),
  { product: null, error: null },
)

const emit = defineEmits<{
  submit: [payload: ProductPayload]
}>()

const FIELDS = ['code', 'name', 'unit', 'price', 'min_stock', 'description', 'is_active'] as const

const values = reactive({
  code: props.product?.code ?? '',
  name: props.product?.name ?? '',
  unit: props.product?.unit ?? '',
  price: props.product?.price ?? '',
  minStock: props.product?.min_stock ?? '0',
  description: props.product?.description ?? '',
  isActive: props.product?.is_active ?? true,
})

const fieldErrors = computed(() => props.error?.fieldErrors() ?? {})

function onSubmit(): void {
  const description = values.description.trim()
  emit('submit', {
    code: values.code.trim(),
    name: values.name.trim(),
    unit: values.unit.trim(),
    price: values.price.trim(),
    min_stock: values.minStock.trim(),
    description: description === '' ? null : description,
    is_active: values.isActive,
  })
}
</script>

<template>
  <form :id="formId" class="row g-3" novalidate @submit.prevent="onSubmit">
    <div v-if="error" class="col-12">
      <FormErrorAlert :error="error" :fields="FIELDS" />
    </div>

    <FormField
      v-slot="field"
      class="col-sm-5"
      label="Código"
      required
      hint="Se guarda en mayúsculas."
      :error="fieldErrors.code"
    >
      <MaskedInput
        :id="field.id"
        v-model="values.code"
        :mask="productCodeMask"
        class="form-control text-data"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        autocomplete="off"
        required
        autofocus
      />
    </FormField>

    <FormField v-slot="field" class="col-sm-7" label="Nombre" required :error="fieldErrors.name">
      <input
        :id="field.id"
        v-model="values.name"
        type="text"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        maxlength="150"
        autocomplete="off"
        required
      />
    </FormField>

    <FormField
      v-slot="field"
      class="col-sm-4"
      label="Unidad"
      required
      hint="pieza, litro, juego…"
      :error="fieldErrors.unit"
    >
      <input
        :id="field.id"
        v-model="values.unit"
        type="text"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        maxlength="20"
        autocomplete="off"
        required
      />
    </FormField>

    <FormField
      v-slot="field"
      class="col-sm-4"
      label="Precio de venta"
      required
      :error="fieldErrors.price"
    >
      <div class="input-group" :class="{ 'has-validation': field.invalid }">
        <span class="input-group-text">$</span>
        <MaskedInput
          :id="field.id"
          v-model="values.price"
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

    <FormField
      v-slot="field"
      class="col-sm-4"
      label="Existencia mínima"
      hint="Por debajo, se avisa."
      :error="fieldErrors.min_stock"
    >
      <MaskedInput
        :id="field.id"
        v-model="values.minStock"
        :mask="twoDecimalsMask"
        inputmode="decimal"
        class="form-control text-data"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        autocomplete="off"
      />
    </FormField>

    <FormField
      v-slot="field"
      class="col-12"
      label="Descripción"
      :error="fieldErrors.description"
    >
      <textarea
        :id="field.id"
        v-model="values.description"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        rows="2"
        maxlength="2000"
      />
    </FormField>

    <div v-if="product" class="col-12">
      <div class="form-check form-switch">
        <input
          :id="`${formId}-active`"
          v-model="values.isActive"
          class="form-check-input"
          type="checkbox"
          role="switch"
        />
        <label class="form-check-label" :for="`${formId}-active`">Activo</label>
      </div>
      <p class="form-text mb-0">Un producto desactivado no se puede agregar a órdenes nuevas.</p>
    </div>
  </form>
</template>
