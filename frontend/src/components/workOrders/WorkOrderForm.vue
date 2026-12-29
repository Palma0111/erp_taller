<script setup lang="ts">
import { computed, reactive } from 'vue'
import FormErrorAlert from '@/components/ui/FormErrorAlert.vue'
import FormField from '@/components/ui/FormField.vue'
import MaskedInput from '@/components/ui/MaskedInput.vue'
import type { ApiError } from '@/services/apiError'
import type { WorkOrderPayload } from '@/types/workOrder'
import { fromDateTimeInput, startOfTodayInput } from '@/utils/dateTimeInput'
import { formatMileage } from '@/utils/format'
import { integerMask } from '@/utils/inputMasks'

/**
 * Formulario para abrir una orden sobre un vehículo de la flota. No llama a
 * la API: emite los datos y muestra el error que le pase la vista. Las reglas
 * (kilometraje, vehículo activo, una orden abierta por vehículo) las valida
 * la API.
 */
const props = withDefaults(
  defineProps<{
    /** Id del <form>, para enviarlo desde un botón fuera de él. */
    formId: string
    /** mileage: el último kilometraje conocido; null si no hay ninguno. */
    vehicle: { id: number; mileage: number | null }
    error?: ApiError | null
  }>(),
  { error: null },
)

const emit = defineEmits<{
  submit: [payload: WorkOrderPayload]
}>()

const FIELDS = ['mileage_in', 'reported_issue', 'promised_at'] as const
const TEXT_MAX_LENGTH = 2000

// El kilometraje empieza como número; al escribirlo es texto, o '' si está vacío.
// La fecha prometida es la de un <input type="datetime-local">: hora local, sin zona.
const values = reactive<{
  mileageIn: number | string
  reportedIssue: string
  promisedAt: string
}>({
  mileageIn: props.vehicle.mileage ?? '',
  reportedIssue: '',
  promisedAt: '',
})

const fieldErrors = computed(() => props.error?.fieldErrors() ?? {})

const minPromisedAt = startOfTodayInput()

const mileageHint = computed(() =>
  props.vehicle.mileage === null
    ? 'El vehículo todavía no tiene kilometraje registrado.'
    : `Último registrado: ${formatMileage(props.vehicle.mileage)}. No puede ser menor.`,
)

function toNumber(value: number | string): number | null {
  if (value === '') return null
  const number = Number(value)
  return Number.isFinite(number) ? number : null
}

function onSubmit(): void {
  emit('submit', {
    fleet_vehicle_id: props.vehicle.id,
    mileage_in: toNumber(values.mileageIn),
    reported_issue: values.reportedIssue.trim(),
    promised_at: fromDateTimeInput(values.promisedAt),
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
      label="Kilometraje de entrada"
      required
      :hint="mileageHint"
      :error="fieldErrors.mileage_in"
    >
      <MaskedInput
        :id="field.id"
        v-model="values.mileageIn"
        :mask="integerMask"
        class="form-control text-data"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        inputmode="numeric"
        autocomplete="off"
        required
      />
    </FormField>

    <FormField
      v-slot="field"
      class="col-sm-6"
      label="Fecha prometida"
      hint="Opcional. Cuándo se espera entregar el vehículo."
      :error="fieldErrors.promised_at"
    >
      <input
        :id="field.id"
        v-model="values.promisedAt"
        type="datetime-local"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        :min="minPromisedAt"
      />
    </FormField>

    <FormField
      v-slot="field"
      class="col-12"
      label="Falla reportada"
      required
      hint="Lo que cuenta el conductor al dejar el vehículo."
      :error="fieldErrors.reported_issue"
    >
      <textarea
        :id="field.id"
        v-model="values.reportedIssue"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        rows="4"
        :maxlength="TEXT_MAX_LENGTH"
        required
        autofocus
      ></textarea>
    </FormField>
  </form>
</template>
