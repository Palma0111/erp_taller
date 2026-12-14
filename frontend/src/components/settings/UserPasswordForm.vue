<script setup lang="ts">
import { computed, reactive } from 'vue'
import FormErrorAlert from '@/components/ui/FormErrorAlert.vue'
import FormField from '@/components/ui/FormField.vue'
import type { ApiError } from '@/services/apiError'
import type { UserPasswordPayload } from '@/types/user'

/** Contraseña nueva para otro usuario. La API cierra sus sesiones. */
const props = withDefaults(
  defineProps<{
    formId: string
    error?: ApiError | null
  }>(),
  { error: null },
)

const emit = defineEmits<{
  submit: [payload: UserPasswordPayload]
}>()

const FIELDS = ['password', 'password_confirmation'] as const
const PASSWORD_MIN_LENGTH = 8

const values = reactive({ password: '', confirmation: '' })
const fieldErrors = computed(() => props.error?.fieldErrors() ?? {})

function onSubmit(): void {
  emit('submit', { password: values.password, password_confirmation: values.confirmation })
}
</script>

<template>
  <form :id="formId" class="d-grid gap-3" novalidate @submit.prevent="onSubmit">
    <FormErrorAlert :error="error" :fields="FIELDS" />

    <FormField
      v-slot="field"
      label="Contraseña nueva"
      required
      :hint="`Al menos ${PASSWORD_MIN_LENGTH} caracteres. Entrégasela a la persona.`"
      :error="fieldErrors.password"
    >
      <input
        :id="field.id"
        v-model="values.password"
        type="password"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        autocomplete="new-password"
        maxlength="255"
        required
        autofocus
      />
    </FormField>

    <FormField
      v-slot="field"
      label="Repite la contraseña nueva"
      required
      :error="fieldErrors.password_confirmation"
    >
      <input
        :id="field.id"
        v-model="values.confirmation"
        type="password"
        class="form-control"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        autocomplete="new-password"
        maxlength="255"
        required
      />
    </FormField>
  </form>
</template>
