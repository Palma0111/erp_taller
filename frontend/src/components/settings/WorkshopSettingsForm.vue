<script setup lang="ts">
import { computed, reactive } from 'vue'
import FormErrorAlert from '@/components/ui/FormErrorAlert.vue'
import FormField from '@/components/ui/FormField.vue'
import MaskedInput from '@/components/ui/MaskedInput.vue'
import type { ApiError } from '@/services/apiError'
import type { WorkshopSettings, WorkshopSettingsPayload } from '@/types/settings'
import { nitMask, nrcMask, phoneMask } from '@/utils/inputMasks'

/**
 * Datos del taller. Emite todos los campos, porque el PUT los reemplaza; lo
 * vacío va como null. NIT y NRC se ven con guiones y se envían solo
 * con dígitos, como los guarda la API.
 */
const props = withDefaults(
  defineProps<{
    formId: string
    settings: WorkshopSettings
    error?: ApiError | null
  }>(),
  { error: null },
)

const emit = defineEmits<{
  submit: [payload: WorkshopSettingsPayload]
}>()

const FIELDS = [
  'trade_name',
  'legal_name',
  'nit',
  'nrc',
  'economic_activity',
  'address',
  'phone',
  'email',
] as const

const values = reactive({
  tradeName: props.settings.trade_name ?? '',
  legalName: props.settings.legal_name ?? '',
  nit: props.settings.nit ?? '',
  nrc: props.settings.nrc ?? '',
  economicActivity: props.settings.economic_activity ?? '',
  address: props.settings.address ?? '',
  phone: props.settings.phone ?? '',
  email: props.settings.email ?? '',
})

const fieldErrors = computed(() => props.error?.fieldErrors() ?? {})

function optional(value: string): string | null {
  const trimmed = value.trim()
  return trimmed === '' ? null : trimmed
}

function onSubmit(): void {
  emit('submit', {
    trade_name: values.tradeName.trim(),
    legal_name: optional(values.legalName),
    nit: optional(values.nit),
    nrc: optional(values.nrc),
    economic_activity: optional(values.economicActivity),
    address: optional(values.address),
    phone: optional(values.phone),
    email: optional(values.email),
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
      class="col-md-6"
      label="Nombre comercial"
      required
      hint="El que ven los clientes."
      :error="fieldErrors.trade_name"
    >
      <input
        :id="field.id"
        v-model="values.tradeName"
        type="text"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        maxlength="150"
        autocomplete="organization"
        required
        autofocus
      />
    </FormField>

    <FormField
      v-slot="field"
      class="col-md-6"
      label="Razón social"
      hint="Como aparece en el registro de Hacienda."
      :error="fieldErrors.legal_name"
    >
      <input
        :id="field.id"
        v-model="values.legalName"
        type="text"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        maxlength="200"
      />
    </FormField>

    <FormField
      v-slot="field"
      class="col-sm-6"
      label="NIT"
      hint="14 dígitos, o los 9 del DUI. Los guiones se ponen solos."
      :error="fieldErrors.nit"
    >
      <MaskedInput
        :id="field.id"
        v-model="values.nit"
        :mask="nitMask"
        inputmode="numeric"
        class="form-control text-data"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        placeholder="0614-123456-102-3"
      />
    </FormField>

    <FormField
      v-slot="field"
      class="col-sm-6"
      label="NRC"
      hint="Número de registro de contribuyente. El guion se pone solo."
      :error="fieldErrors.nrc"
    >
      <MaskedInput
        :id="field.id"
        v-model="values.nrc"
        :mask="nrcMask"
        inputmode="numeric"
        class="form-control text-data"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        placeholder="123456-7"
      />
    </FormField>

    <FormField
      v-slot="field"
      class="col-12"
      label="Giro"
      hint="Actividad económica del taller."
      :error="fieldErrors.economic_activity"
    >
      <input
        :id="field.id"
        v-model="values.economicActivity"
        type="text"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        maxlength="150"
      />
    </FormField>

    <FormField v-slot="field" class="col-12" label="Dirección" :error="fieldErrors.address">
      <input
        :id="field.id"
        v-model="values.address"
        type="text"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        maxlength="255"
        autocomplete="street-address"
      />
    </FormField>

    <FormField
      v-slot="field"
      class="col-sm-6"
      label="Teléfono"
      hint="Solo dígitos; puede empezar con +."
      :error="fieldErrors.phone"
    >
      <MaskedInput
        :id="field.id"
        v-model="values.phone"
        :mask="phoneMask"
        type="tel"
        inputmode="tel"
        class="form-control text-data"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        autocomplete="tel"
        placeholder="+50322223333"
      />
    </FormField>

    <FormField
      v-slot="field"
      class="col-sm-6"
      label="Correo electrónico"
      :error="fieldErrors.email"
    >
      <input
        :id="field.id"
        v-model="values.email"
        type="email"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        maxlength="150"
        autocomplete="email"
      />
    </FormField>
  </form>
</template>
