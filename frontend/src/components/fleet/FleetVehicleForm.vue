<script setup lang="ts">
import { computed, reactive } from 'vue'
import FormErrorAlert from '@/components/ui/FormErrorAlert.vue'
import FormField from '@/components/ui/FormField.vue'
import MaskedInput from '@/components/ui/MaskedInput.vue'
import type { ApiError } from '@/services/apiError'
import type { FleetVehicle, FleetVehiclePayload } from '@/types/fuel'
import { gallonsMask } from '@/utils/inputMasks'

/**
 * Datos propios del ERP de un vehículo de la flota: la capacidad del tanque
 * (para cuando el proveedor no la trae) y el rendimiento esperado. Un campo
 * vacío se guarda vacío.
 */
const props = withDefaults(
  defineProps<{
    formId: string
    vehicle: FleetVehicle
    error?: ApiError | null
  }>(),
  { error: null },
)

const emit = defineEmits<{
  submit: [payload: FleetVehiclePayload]
}>()

const FIELDS = ['local_tank_capacity', 'expected_km_per_gallon'] as const

const values = reactive({
  localTankCapacity: props.vehicle.local_tank_capacity ?? '',
  expectedKmPerGallon: props.vehicle.expected_km_per_gallon ?? '',
})

const fieldErrors = computed(() => props.error?.fieldErrors() ?? {})

const capacityHint = computed(() =>
  props.vehicle.provider_tank_capacity === null
    ? 'El proveedor no la trae: esta es la que se usa en los despachos. Hasta 3 decimales.'
    : 'El proveedor ya trae la suya, que es la que se usa; esta solo vale si deja de traerla.',
)

function nullable(value: string): string | null {
  const trimmed = value.trim()
  return trimmed === '' ? null : trimmed
}

function onSubmit(): void {
  emit('submit', {
    local_tank_capacity: nullable(values.localTankCapacity),
    expected_km_per_gallon: nullable(values.expectedKmPerGallon),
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
      label="Capacidad del tanque (gal)"
      :hint="capacityHint"
      :error="fieldErrors.local_tank_capacity"
    >
      <MaskedInput
        :id="field.id"
        v-model="values.localTankCapacity"
        :mask="gallonsMask"
        inputmode="decimal"
        class="form-control text-data"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        autocomplete="off"
        autofocus
      />
    </FormField>

    <FormField
      v-slot="field"
      class="col-sm-6"
      label="Rendimiento esperado (km/gal)"
      hint="Un despacho que se aleje mucho de este valor se guarda con un aviso. Hasta 2 decimales."
      :error="fieldErrors.expected_km_per_gallon"
    >
      <input
        :id="field.id"
        v-model="values.expectedKmPerGallon"
        type="text"
        inputmode="decimal"
        class="form-control text-data"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        autocomplete="off"
      />
    </FormField>
  </form>
</template>
