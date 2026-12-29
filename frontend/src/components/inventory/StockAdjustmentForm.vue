<script setup lang="ts">
import { computed, reactive } from 'vue'
import FormErrorAlert from '@/components/ui/FormErrorAlert.vue'
import FormField from '@/components/ui/FormField.vue'
import MaskedInput from '@/components/ui/MaskedInput.vue'
import type { ApiError } from '@/services/apiError'
import type { Product, StockAdjustmentPayload } from '@/types/product'
import { subtractDecimals, toCents } from '@/utils/decimal'
import { formatQuantity } from '@/utils/format'
import { twoDecimalsMask } from '@/utils/inputMasks'

/**
 * Conteo físico: lo contado y el motivo. Antes de guardar dice qué diferencia
 * se va a registrar; la API la calcula de nuevo con la existencia del momento.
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
  submit: [payload: StockAdjustmentPayload]
}>()

const FIELDS = ['counted_stock', 'reason'] as const

const values = reactive({
  countedStock: '',
  reason: '',
})

const fieldErrors = computed(() => props.error?.fieldErrors() ?? {})

/** Texto de la diferencia, o null mientras lo escrito no sea una cantidad válida. */
const difference = computed(() => {
  const counted = values.countedStock.trim()
  const cents = toCents(counted)
  if (cents === null || cents < 0n) return null

  const diff = subtractDecimals(counted, props.product.stock)
  if (diff === null) return null

  const quantity = formatQuantity(diff.replace('-', ''))
  if (diff === '0.00') return 'Coincide con la existencia: no se registrará ningún ajuste.'
  return diff.startsWith('-')
    ? `Se registrará una salida de ${quantity} ${props.product.unit}.`
    : `Se registrará una entrada de ${quantity} ${props.product.unit}.`
})

function onSubmit(): void {
  emit('submit', {
    counted_stock: values.countedStock.trim(),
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
        <strong class="text-data" data-testid="current-stock">
          {{ formatQuantity(product.stock) }} {{ product.unit }}
        </strong>
      </p>
    </div>

    <FormField
      v-slot="field"
      class="col-sm-6"
      :label="`Existencia contada (${product.unit})`"
      required
      :error="fieldErrors.counted_stock"
    >
      <MaskedInput
        :id="field.id"
        v-model="values.countedStock"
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
      class="col-12"
      label="Motivo"
      required
      hint="Conteo de fin de mes, pieza dañada…"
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
      <p v-if="difference" class="mb-0 adjustment-difference" data-testid="difference">
        {{ difference }}
      </p>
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
