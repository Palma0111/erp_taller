<script setup lang="ts">
import { computed, reactive } from 'vue'
import FormErrorAlert from '@/components/ui/FormErrorAlert.vue'
import FormField from '@/components/ui/FormField.vue'
import type { ApiError } from '@/services/apiError'
import type { WorkOrderItem, WorkOrderItemPayload, WorkOrderItemType } from '@/types/workOrder'

/**
 * Línea de una orden: tipo, descripción, cantidad y precio unitario.
 * Cantidad y precio se emiten como texto, tal como se escribieron: la API
 * valida que tengan hasta 2 decimales y calcula el subtotal.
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

const FIELDS = ['type', 'description', 'quantity', 'unit_price'] as const

const TYPES: readonly { value: WorkOrderItemType; label: string }[] = [
  { value: 'labor', label: 'Mano de obra' },
  { value: 'part', label: 'Repuesto' },
]

const values = reactive({
  type: props.item?.type ?? 'labor',
  description: props.item?.description ?? '',
  quantity: props.item?.quantity ?? '1',
  unitPrice: props.item?.unit_price ?? '',
})

const fieldErrors = computed(() => props.error?.fieldErrors() ?? {})

function onSubmit(): void {
  emit('submit', {
    type: values.type,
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

    <fieldset class="col-12">
      <legend class="form-label">Tipo <span class="form-required" aria-hidden="true">*</span></legend>
      <div class="item-types">
        <div v-for="option in TYPES" :key="option.value" class="form-check">
          <input
            :id="`${formId}-type-${option.value}`"
            v-model="values.type"
            class="form-check-input"
            type="radio"
            name="type"
            :value="option.value"
          />
          <label class="form-check-label" :for="`${formId}-type-${option.value}`">
            {{ option.label }}
          </label>
        </div>
      </div>
      <div v-if="fieldErrors.type" class="invalid-feedback d-block">{{ fieldErrors.type }}</div>
    </fieldset>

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
      hint="Horas o unidades; hasta 2 decimales."
      :error="fieldErrors.quantity"
    >
      <input
        :id="field.id"
        v-model="values.quantity"
        type="text"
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
        <input
          :id="field.id"
          v-model="values.unitPrice"
          type="text"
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

.item-types {
  display: flex;
  flex-wrap: wrap;
  gap: $space-2 $space-5;
}
</style>
