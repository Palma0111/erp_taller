<script setup lang="ts">
import { computed, reactive } from 'vue'
import FormErrorAlert from '@/components/ui/FormErrorAlert.vue'
import FormField from '@/components/ui/FormField.vue'
import type { ApiError } from '@/services/apiError'
import type { WorkOrderPayload } from '@/types/workOrder'
import { formatMileage } from '@/utils/format'

/**
 * Formulario para abrir una orden sobre un vehículo. No llama a la API:
 * emite los datos y muestra el error que le pase la vista. Las reglas
 * (kilometraje, una orden abierta por vehículo) las valida la API.
 */
const props = withDefaults(
  defineProps<{
    /** Id del <form>, para enviarlo desde un botón fuera de él. */
    formId: string
    vehicle: { id: number; mileage: number }
    error?: ApiError | null
  }>(),
  { error: null },
)

const emit = defineEmits<{
  submit: [payload: WorkOrderPayload]
}>()

const FIELDS = ['mileage_in', 'reported_issue', 'promised_at'] as const
const TEXT_MAX_LENGTH = 2000

// v-model en un input numérico entrega número, o '' si está vacío.
// La fecha prometida es la de un <input type="datetime-local">: hora local, sin zona.
const values = reactive<{
  mileageIn: number | string
  reportedIssue: string
  promisedAt: string
}>({
  mileageIn: props.vehicle.mileage,
  reportedIssue: '',
  promisedAt: '',
})

const fieldErrors = computed(() => props.error?.fieldErrors() ?? {})

/** Hoy a las 00:00 en la hora local, en el formato de datetime-local. */
function startOfToday(): string {
  const now = new Date()
  const pad = (value: number) => String(value).padStart(2, '0')
  return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}T00:00`
}

const minPromisedAt = startOfToday()

function toNumber(value: number | string): number | null {
  if (value === '') return null
  const number = Number(value)
  return Number.isFinite(number) ? number : null
}

/**
 * La hora local del formulario se envía en ISO (UTC), para que la API la
 * guarde como el mismo instante sin importar su zona horaria.
 */
function toIso(localDateTime: string): string | null {
  if (localDateTime === '') return null
  const date = new Date(localDateTime)
  return Number.isNaN(date.getTime()) ? null : date.toISOString()
}

function onSubmit(): void {
  emit('submit', {
    vehicle_id: props.vehicle.id,
    mileage_in: toNumber(values.mileageIn),
    reported_issue: values.reportedIssue.trim(),
    promised_at: toIso(values.promisedAt),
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
      :hint="`Registrado en el vehículo: ${formatMileage(vehicle.mileage)}. No puede ser menor.`"
      :error="fieldErrors.mileage_in"
    >
      <input
        :id="field.id"
        v-model="values.mileageIn"
        type="number"
        class="form-control text-data"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        :min="vehicle.mileage"
        step="1"
        inputmode="numeric"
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
      hint="Lo que el cliente cuenta al dejar el vehículo."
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
