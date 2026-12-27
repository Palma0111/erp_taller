<script setup lang="ts">
import { computed, reactive } from 'vue'
import FormErrorAlert from '@/components/ui/FormErrorAlert.vue'
import FormField from '@/components/ui/FormField.vue'
import MaskedInput from '@/components/ui/MaskedInput.vue'
import type { ApiError } from '@/services/apiError'
import type { Product, StockEntryPayload } from '@/types/product'
import { twoDecimalsMask } from '@/utils/inputMasks'

/**
 * Llegada de piezas: cantidad, costo unitario y una nota opcional. El costo
 * empieza con el de la última entrada; el que se registre pasa a ser el del
 * producto.
 */
const props = withDefaults(
  defineProps<{
    formId: string
    product: Product
    error?: ApiError | null
  }>(),
  { error: null },
)

const emit = defineEmits<{
  submit: [payload: StockEntryPayload]
}>()

const FIELDS = ['quantity', 'unit_cost', 'note'] as const

const values = reactive({
  quantity: '',
  unitCost: props.product.cost,
  note: '',
})

const fieldErrors = computed(() => props.error?.fieldErrors() ?? {})

function onSubmit(): void {
  const note = values.note.trim()
  emit('submit', {
    quantity: values.quantity.trim(),
    unit_cost: values.unitCost.trim(),
    note: note === '' ? null : note,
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
      class="col-6"
      :label="`Cantidad (${product.unit})`"
      required
      hint="Hasta 2 decimales."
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
        autofocus
      />
    </FormField>

    <FormField
      v-slot="field"
      class="col-6"
      label="Costo unitario"
      required
      hint="Lo que costó cada una."
      :error="fieldErrors.unit_cost"
    >
      <div class="input-group" :class="{ 'has-validation': field.invalid }">
        <span class="input-group-text">$</span>
        <MaskedInput
          :id="field.id"
          v-model="values.unitCost"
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
      class="col-12"
      label="Nota"
      hint="Proveedor, número de factura…"
      :error="fieldErrors.note"
    >
      <input
        :id="field.id"
        v-model="values.note"
        type="text"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        maxlength="255"
        autocomplete="off"
      />
    </FormField>
  </form>
</template>
