<script setup lang="ts">
import { computed, reactive } from 'vue'
import FormErrorAlert from '@/components/ui/FormErrorAlert.vue'
import FormField from '@/components/ui/FormField.vue'
import MaskedInput from '@/components/ui/MaskedInput.vue'
import type { ApiError } from '@/services/apiError'
import type { Client, ClientPayload } from '@/types/client'
import { phoneMask } from '@/utils/inputMasks'

/**
 * Formulario de cliente para crear o editar. No llama a la API: emite los
 * datos y muestra el error que le pase la vista. La validación es de la API.
 */
const props = withDefaults(
  defineProps<{
    /** Id del <form>, para enviarlo desde un botón fuera de él. */
    formId: string
    client?: Client | null
    error?: ApiError | null
  }>(),
  { client: null, error: null },
)

const emit = defineEmits<{
  submit: [payload: ClientPayload]
}>()

const FIELDS = ['name', 'phone', 'email', 'address', 'notes'] as const

const values = reactive({
  name: props.client?.name ?? '',
  phone: props.client?.phone ?? '',
  email: props.client?.email ?? '',
  address: props.client?.address ?? '',
  notes: props.client?.notes ?? '',
})

const fieldErrors = computed(() => props.error?.fieldErrors() ?? {})

function optional(value: string): string | null {
  const trimmed = value.trim()
  return trimmed === '' ? null : trimmed
}

function onSubmit(): void {
  emit('submit', {
    name: values.name.trim(),
    phone: values.phone.trim(),
    email: optional(values.email),
    address: optional(values.address),
    notes: optional(values.notes),
  })
}
</script>

<template>
  <form :id="formId" class="d-grid gap-3" novalidate @submit.prevent="onSubmit">
    <FormErrorAlert :error="error" :fields="FIELDS" />

    <FormField v-slot="field" label="Nombre" required :error="fieldErrors.name">
      <input
        :id="field.id"
        v-model="values.name"
        type="text"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        maxlength="150"
        autocomplete="name"
        required
        autofocus
      />
    </FormField>

    <FormField
      v-slot="field"
      label="Teléfono"
      required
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
        placeholder="+50370000000"
        required
      />
    </FormField>

    <FormField v-slot="field" label="Correo electrónico" :error="fieldErrors.email">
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

    <FormField v-slot="field" label="Dirección" :error="fieldErrors.address">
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

    <FormField v-slot="field" label="Notas" :error="fieldErrors.notes">
      <textarea
        :id="field.id"
        v-model="values.notes"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        rows="3"
      />
    </FormField>
  </form>
</template>
