<script setup lang="ts">
import { computed, reactive } from 'vue'
import FormErrorAlert from '@/components/ui/FormErrorAlert.vue'
import FormField from '@/components/ui/FormField.vue'
import MaskedInput from '@/components/ui/MaskedInput.vue'
import type { ApiError } from '@/services/apiError'
import type { FuelEntryPayload, FuelTank } from '@/types/fuel'
import { formatGallons } from '@/utils/format'
import { fuelMoneyMask, gallonsMask } from '@/utils/inputMasks'

/**
 * Llegada de combustible: galones, costo por galón y, opcionales, el
 * proveedor y la factura. Dice cuánto cabe; la API lo revisa de nuevo.
 */
const props = withDefaults(
  defineProps<{
    formId: string
    tank: FuelTank
    error?: ApiError | null
  }>(),
  { error: null },
)

const emit = defineEmits<{
  submit: [payload: FuelEntryPayload]
}>()

const FIELDS = ['gallons', 'unit_cost', 'supplier', 'invoice_number'] as const

const values = reactive({
  gallons: '',
  unitCost: '',
  supplier: '',
  invoiceNumber: '',
})

const fieldErrors = computed(() => props.error?.fieldErrors() ?? {})

function nullable(value: string): string | null {
  const trimmed = value.trim()
  return trimmed === '' ? null : trimmed
}

function onSubmit(): void {
  emit('submit', {
    gallons: values.gallons.trim(),
    unit_cost: values.unitCost.trim(),
    supplier: nullable(values.supplier),
    invoice_number: nullable(values.invoiceNumber),
  })
}
</script>

<template>
  <form :id="formId" class="row g-3" novalidate @submit.prevent="onSubmit">
    <div v-if="error" class="col-12">
      <FormErrorAlert :error="error" :fields="FIELDS" />
    </div>

    <div class="col-12">
      <p class="mb-0">
        Le caben
        <strong class="text-data" data-testid="free-capacity">{{ formatGallons(tank.free_capacity) }} gal</strong>
      </p>
    </div>

    <FormField
      v-slot="field"
      class="col-sm-6"
      label="Galones"
      required
      hint="Hasta 3 decimales."
      :error="fieldErrors.gallons"
    >
      <MaskedInput
        :id="field.id"
        v-model="values.gallons"
        :mask="gallonsMask"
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
      class="col-sm-6"
      label="Costo por galón"
      required
      hint="Hasta 4 decimales."
      :error="fieldErrors.unit_cost"
    >
      <div class="input-group" :class="{ 'has-validation': field.invalid }">
        <span class="input-group-text">$</span>
        <MaskedInput
          :id="field.id"
          v-model="values.unitCost"
          :mask="fuelMoneyMask"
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

    <FormField v-slot="field" class="col-sm-7" label="Proveedor" :error="fieldErrors.supplier">
      <input
        :id="field.id"
        v-model="values.supplier"
        type="text"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        maxlength="150"
        autocomplete="off"
      />
    </FormField>

    <FormField v-slot="field" class="col-sm-5" label="Número de factura" :error="fieldErrors.invoice_number">
      <input
        :id="field.id"
        v-model="values.invoiceNumber"
        type="text"
        class="form-control text-data"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        maxlength="50"
        autocomplete="off"
      />
    </FormField>
  </form>
</template>
