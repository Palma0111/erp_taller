<script setup lang="ts">
import { computed, reactive } from 'vue'
import FormErrorAlert from '@/components/ui/FormErrorAlert.vue'
import FormField from '@/components/ui/FormField.vue'
import type { ApiError } from '@/services/apiError'
import type { WorkOrder, WorkOrderUpdatePayload } from '@/types/workOrder'
import { fromDateTimeInput, toDateTimeInput } from '@/utils/dateTimeInput'

/**
 * Datos editables de una orden: falla, diagnóstico, notas y fecha prometida.
 * Emite todos los campos, porque el PUT los reemplaza; lo vacío va como null.
 * Con diagnosisOnly (el mecánico), la falla y la fecha se ven pero no se
 * cambian, y se envían tal como vinieron.
 */
const props = withDefaults(
  defineProps<{
    formId: string
    order: Pick<WorkOrder, 'reported_issue' | 'diagnosis' | 'notes' | 'promised_at'>
    error?: ApiError | null
    diagnosisOnly?: boolean
  }>(),
  { error: null, diagnosisOnly: false },
)

const emit = defineEmits<{
  submit: [payload: WorkOrderUpdatePayload]
}>()

const FIELDS = ['reported_issue', 'diagnosis', 'notes', 'promised_at'] as const
const TEXT_MAX_LENGTH = 2000
const LOCKED_HINT = 'Tu rol no permite cambiarla.'

const values = reactive({
  reportedIssue: props.order.reported_issue,
  diagnosis: props.order.diagnosis ?? '',
  notes: props.order.notes ?? '',
  promisedAt: toDateTimeInput(props.order.promised_at),
})

const fieldErrors = computed(() => props.error?.fieldErrors() ?? {})

function orNull(value: string): string | null {
  const trimmed = value.trim()
  return trimmed === '' ? null : trimmed
}

function onSubmit(): void {
  emit('submit', {
    reported_issue: values.reportedIssue.trim(),
    diagnosis: orNull(values.diagnosis),
    notes: orNull(values.notes),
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
      class="col-12"
      label="Falla reportada"
      required
      :hint="diagnosisOnly ? LOCKED_HINT : undefined"
      :error="fieldErrors.reported_issue"
    >
      <textarea
        :id="field.id"
        v-model="values.reportedIssue"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        rows="3"
        :maxlength="TEXT_MAX_LENGTH"
        :readonly="diagnosisOnly"
        required
      ></textarea>
    </FormField>

    <FormField
      v-slot="field"
      class="col-12"
      label="Diagnóstico"
      hint="Lo que el taller encontró al revisar el vehículo."
      :error="fieldErrors.diagnosis"
    >
      <textarea
        :id="field.id"
        v-model="values.diagnosis"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        rows="3"
        :maxlength="TEXT_MAX_LENGTH"
        autofocus
      ></textarea>
    </FormField>

    <FormField v-slot="field" class="col-12" label="Notas" :error="fieldErrors.notes">
      <textarea
        :id="field.id"
        v-model="values.notes"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        rows="2"
        :maxlength="TEXT_MAX_LENGTH"
      ></textarea>
    </FormField>

    <FormField
      v-slot="field"
      class="col-sm-6"
      label="Fecha prometida"
      :hint="diagnosisOnly ? LOCKED_HINT : 'Opcional. Déjala vacía si no hay una.'"
      :error="fieldErrors.promised_at"
    >
      <input
        :id="field.id"
        v-model="values.promisedAt"
        type="datetime-local"
        :readonly="diagnosisOnly"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
      />
    </FormField>
  </form>
</template>
