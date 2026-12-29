<script setup lang="ts">
import { computed, reactive } from 'vue'
import FormErrorAlert from '@/components/ui/FormErrorAlert.vue'
import FormField from '@/components/ui/FormField.vue'
import MaskedInput from '@/components/ui/MaskedInput.vue'
import type { ApiError } from '@/services/apiError'
import { FUEL_TYPE_LABELS, type FuelTank, type FuelTankPayload, type FuelType } from '@/types/fuel'
import { gallonsMask } from '@/utils/inputMasks'

/**
 * Tanque para crearlo o editarlo. La existencia y el costo promedio no se
 * editan aquí: cambian con entradas, ajustes y despachos. Al editar se puede
 * desactivar. La validación es de la API.
 */
const props = withDefaults(
  defineProps<{
    formId: string
    /** Tanque a editar; sin él, el formulario crea uno nuevo. */
    tank?: FuelTank | null
    error?: ApiError | null
  }>(),
  { tank: null, error: null },
)

const emit = defineEmits<{
  submit: [payload: FuelTankPayload]
}>()

const FIELDS = ['name', 'fuel_type', 'capacity', 'min_stock'] as const
const FUEL_TYPES = Object.entries(FUEL_TYPE_LABELS) as [FuelType, string][]

const values = reactive({
  name: props.tank?.name ?? '',
  fuelType: props.tank?.fuel_type ?? ('diesel' as FuelType),
  capacity: props.tank?.capacity ?? '',
  minStock: props.tank?.min_stock ?? '0',
  isActive: props.tank?.is_active ?? true,
})

const fieldErrors = computed(() => props.error?.fieldErrors() ?? {})

function onSubmit(): void {
  emit('submit', {
    name: values.name.trim(),
    fuel_type: values.fuelType,
    capacity: values.capacity.trim(),
    min_stock: values.minStock.trim() || '0',
    is_active: values.isActive,
  })
}
</script>

<template>
  <form :id="formId" class="row g-3" novalidate @submit.prevent="onSubmit">
    <div v-if="error" class="col-12">
      <FormErrorAlert :error="error" :fields="FIELDS" />
    </div>

    <FormField v-slot="field" class="col-sm-7" label="Nombre" required :error="fieldErrors.name">
      <input
        :id="field.id"
        v-model="values.name"
        type="text"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        maxlength="100"
        autocomplete="off"
        required
        autofocus
      />
    </FormField>

    <FormField
      v-slot="field"
      class="col-sm-5"
      label="Combustible"
      required
      :hint="tank?.fuel_type_locked ? 'Ya tiene movimientos: no se puede cambiar.' : undefined"
      :error="fieldErrors.fuel_type"
    >
      <select
        :id="field.id"
        v-model="values.fuelType"
        class="form-select"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        :disabled="tank?.fuel_type_locked"
        required
      >
        <option v-for="[value, label] in FUEL_TYPES" :key="value" :value="value">{{ label }}</option>
      </select>
    </FormField>

    <FormField
      v-slot="field"
      class="col-sm-6"
      label="Capacidad (gal)"
      required
      hint="Hasta 3 decimales."
      :error="fieldErrors.capacity"
    >
      <MaskedInput
        :id="field.id"
        v-model="values.capacity"
        :mask="gallonsMask"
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
      class="col-sm-6"
      label="Existencia mínima (gal)"
      hint="Al llegar a ella, se avisa."
      :error="fieldErrors.min_stock"
    >
      <MaskedInput
        :id="field.id"
        v-model="values.minStock"
        :mask="gallonsMask"
        inputmode="decimal"
        class="form-control text-data"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        autocomplete="off"
      />
    </FormField>

    <div v-if="tank" class="col-12">
      <div class="form-check form-switch">
        <input
          :id="`${formId}-active`"
          v-model="values.isActive"
          class="form-check-input"
          type="checkbox"
          role="switch"
        />
        <label class="form-check-label" :for="`${formId}-active`">Activo</label>
      </div>
      <p class="form-text mb-0">Un tanque desactivado no recibe entradas, ajustes ni despachos.</p>
    </div>
  </form>
</template>
