<script setup lang="ts">
import { computed, reactive } from 'vue'
import FormErrorAlert from '@/components/ui/FormErrorAlert.vue'
import FormField from '@/components/ui/FormField.vue'
import MaskedInput from '@/components/ui/MaskedInput.vue'
import type { ApiError } from '@/services/apiError'
import type { Vehicle, VehiclePayload } from '@/types/vehicle'
import { integerMask, plateMask, vinMask } from '@/utils/inputMasks'

/**
 * Formulario de vehículo para registrar o editar. No llama a la API: emite
 * los datos y muestra el error que le pase la vista. La validación es de la API,
 * que también normaliza placa y VIN.
 */
const props = withDefaults(
  defineProps<{
    /** Id del <form>, para enviarlo desde un botón fuera de él. */
    formId: string
    /** Cliente dueño; no se cambia desde este formulario. */
    clientId: number
    vehicle?: Vehicle | null
    error?: ApiError | null
  }>(),
  { vehicle: null, error: null },
)

const emit = defineEmits<{
  submit: [payload: VehiclePayload]
}>()

const FIELDS = ['plate', 'brand', 'model', 'color', 'year', 'mileage', 'vin'] as const
const MIN_YEAR = 1950
const MAX_YEAR = new Date().getFullYear() + 1

// El año es número y el kilometraje, texto al escribirlo; '' si el campo está vacío.
const values = reactive<{
  plate: string
  brand: string
  model: string
  color: string
  year: number | string
  mileage: number | string
  vin: string
}>({
  plate: props.vehicle?.plate ?? '',
  brand: props.vehicle?.brand ?? '',
  model: props.vehicle?.model ?? '',
  color: props.vehicle?.color ?? '',
  year: props.vehicle?.year ?? '',
  mileage: props.vehicle?.mileage ?? '',
  vin: props.vehicle?.vin ?? '',
})

const fieldErrors = computed(() => props.error?.fieldErrors() ?? {})

function toNumber(value: number | string): number | null {
  if (value === '') return null
  const number = Number(value)
  return Number.isFinite(number) ? number : null
}

function onSubmit(): void {
  const vin = values.vin.trim()
  emit('submit', {
    client_id: props.clientId,
    plate: values.plate.trim(),
    brand: values.brand.trim(),
    model: values.model.trim(),
    color: values.color.trim(),
    year: toNumber(values.year),
    mileage: toNumber(values.mileage),
    vin: vin === '' ? null : vin,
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
      class="col-sm-6"
      label="Placa"
      required
      hint="Se guarda en mayúsculas, sin espacios ni guiones."
      :error="fieldErrors.plate"
    >
      <MaskedInput
        :id="field.id"
        v-model="values.plate"
        :mask="plateMask"
        class="form-control text-data text-uppercase"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        autocomplete="off"
        spellcheck="false"
        required
        autofocus
      />
    </FormField>

    <FormField v-slot="field" class="col-sm-6" label="Color" required :error="fieldErrors.color">
      <input
        :id="field.id"
        v-model="values.color"
        type="text"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        maxlength="30"
        required
      />
    </FormField>

    <FormField v-slot="field" class="col-sm-6" label="Marca" required :error="fieldErrors.brand">
      <input
        :id="field.id"
        v-model="values.brand"
        type="text"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        maxlength="50"
        required
      />
    </FormField>

    <FormField v-slot="field" class="col-sm-6" label="Modelo" required :error="fieldErrors.model">
      <input
        :id="field.id"
        v-model="values.model"
        type="text"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        maxlength="50"
        required
      />
    </FormField>

    <FormField v-slot="field" class="col-sm-6" label="Año" required :error="fieldErrors.year">
      <input
        :id="field.id"
        v-model="values.year"
        type="number"
        inputmode="numeric"
        class="form-control text-data"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        :min="MIN_YEAR"
        :max="MAX_YEAR"
        required
      />
    </FormField>

    <FormField
      v-slot="field"
      class="col-sm-6"
      label="Kilometraje"
      required
      :error="fieldErrors.mileage"
    >
      <MaskedInput
        :id="field.id"
        v-model="values.mileage"
        :mask="integerMask"
        inputmode="numeric"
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
      class="col-12"
      label="VIN"
      hint="Opcional. 17 caracteres, sin las letras I, O ni Q."
      :error="fieldErrors.vin"
    >
      <MaskedInput
        :id="field.id"
        v-model="values.vin"
        :mask="vinMask"
        class="form-control text-data text-uppercase"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        autocomplete="off"
        spellcheck="false"
      />
    </FormField>
  </form>
</template>
