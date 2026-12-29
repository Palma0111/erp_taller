<script setup lang="ts">
import { computed, reactive } from 'vue'
import FormErrorAlert from '@/components/ui/FormErrorAlert.vue'
import FormField from '@/components/ui/FormField.vue'
import MaskedInput from '@/components/ui/MaskedInput.vue'
import type { ApiError } from '@/services/apiError'
import type { FuelAdjustmentPayload, FuelTank } from '@/types/fuel'
import { subtractGallons } from '@/utils/decimal'
import { formatGallons } from '@/utils/format'
import { gallonsMask } from '@/utils/inputMasks'

/**
 * Medición del tanque: lo medido y el motivo. Antes de guardar dice qué
 * diferencia se va a registrar; la API la calcula de nuevo con la existencia
 * del momento.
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
  submit: [payload: FuelAdjustmentPayload]
}>()

const FIELDS = ['measured_stock', 'reason'] as const

const values = reactive({
  measuredStock: '',
  reason: '',
})

const fieldErrors = computed(() => props.error?.fieldErrors() ?? {})

/** Texto de la diferencia, o null mientras lo escrito no sea una medición válida. */
const difference = computed(() => {
  const measured = values.measuredStock.trim()
  if (measured.startsWith('-')) return null

  const diff = subtractGallons(measured, props.tank.stock)
  if (diff === null) return null

  if (diff === '0.000') return 'Coincide con la existencia: no se registrará ningún ajuste.'
  return diff.startsWith('-')
    ? `Se registrará una salida de ${formatGallons(diff.slice(1))} gal.`
    : `Se registrará una entrada de ${formatGallons(diff)} gal.`
})

function onSubmit(): void {
  emit('submit', {
    measured_stock: values.measuredStock.trim(),
    reason: values.reason.trim(),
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
        Existencia en el sistema:
        <strong class="text-data" data-testid="current-stock">{{ formatGallons(tank.stock) }} gal</strong>
      </p>
    </div>

    <FormField
      v-slot="field"
      class="col-sm-6"
      label="Existencia medida (gal)"
      required
      hint="Hasta 3 decimales."
      :error="fieldErrors.measured_stock"
    >
      <MaskedInput
        :id="field.id"
        v-model="values.measuredStock"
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
      class="col-12"
      label="Motivo"
      required
      hint="Medición de fin de mes, evaporación…"
      :error="fieldErrors.reason"
    >
      <input
        :id="field.id"
        v-model="values.reason"
        type="text"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        maxlength="255"
        autocomplete="off"
        required
      />
    </FormField>

    <!-- La región existe siempre, para que el lector de pantalla anuncie cada cambio. -->
    <div class="col-12" role="status">
      <p v-if="difference" class="mb-0 adjustment-difference" data-testid="difference">{{ difference }}</p>
    </div>
  </form>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.adjustment-difference {
  color: $color-steel;
  font-weight: 600;
}
</style>
