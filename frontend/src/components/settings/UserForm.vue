<script setup lang="ts">
import { computed, reactive } from 'vue'
import FormErrorAlert from '@/components/ui/FormErrorAlert.vue'
import FormField from '@/components/ui/FormField.vue'
import type { ApiError } from '@/services/apiError'
import type { Role } from '@/types/auth'
import type { ManagedUser, RoleOption, UserFormValues } from '@/types/user'

/**
 * Alta o edición de un usuario: nombre, correo y rol; al crear, también la
 * contraseña. Con roleLocked (la propia cuenta del administrador), el rol se
 * ve pero no se cambia: la API no deja quitarse el acceso a uno mismo.
 */
const props = withDefaults(
  defineProps<{
    formId: string
    roles: readonly RoleOption[]
    user?: ManagedUser | null
    roleLocked?: boolean
    error?: ApiError | null
  }>(),
  { user: null, roleLocked: false, error: null },
)

const emit = defineEmits<{
  submit: [values: UserFormValues]
}>()

const creating = computed(() => props.user === null)
const FIELDS = ['name', 'email', 'role', 'password', 'password_confirmation'] as const
const PASSWORD_MIN_LENGTH = 8

const values = reactive({
  name: props.user?.name ?? '',
  email: props.user?.email ?? '',
  role: (props.user?.role ?? '') as Role | '',
  password: '',
  confirmation: '',
})

const fieldErrors = computed(() => props.error?.fieldErrors() ?? {})

function onSubmit(): void {
  const base = { name: values.name.trim(), email: values.email.trim(), role: values.role as Role }
  emit(
    'submit',
    creating.value
      ? { ...base, password: values.password, password_confirmation: values.confirmation }
      : base,
  )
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
        autocomplete="off"
        required
        autofocus
      />
    </FormField>

    <FormField
      v-slot="field"
      label="Correo electrónico"
      required
      hint="Con él entra al sistema."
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
        autocomplete="off"
        required
      />
    </FormField>

    <fieldset class="role-options" :aria-describedby="roleLocked ? 'role-locked-hint' : undefined">
      <legend class="form-label role-legend">
        Rol<span class="form-required" aria-hidden="true"> *</span>
      </legend>
      <label
        v-for="role in roles"
        :key="role.value"
        class="role-option"
        :class="{ 'is-selected': values.role === role.value, 'is-disabled': roleLocked }"
      >
        <input
          v-model="values.role"
          class="form-check-input"
          type="radio"
          name="role"
          :value="role.value"
          :disabled="roleLocked"
        />
        <span>
          <span class="role-label">{{ role.label }}</span>
          <span class="role-description">{{ role.description }}</span>
        </span>
      </label>
      <p v-if="roleLocked" id="role-locked-hint" class="form-text mb-0">
        Tu propio rol no se puede cambiar. Otro administrador puede hacerlo.
      </p>
      <p v-if="fieldErrors.role" class="invalid-feedback d-block mb-0">{{ fieldErrors.role }}</p>
    </fieldset>

    <template v-if="creating">
      <FormField
        v-slot="field"
        label="Contraseña"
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
        />
      </FormField>

      <FormField
        v-slot="field"
        label="Repite la contraseña"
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
    </template>
  </form>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.role-options {
  display: grid;
  gap: $space-2;
  margin: 0;
  padding: 0;
  border: 0;
}

.role-legend {
  // Bootstrap agranda <legend>: aquí se ve como la etiqueta de los demás campos.
  float: none;
  margin-bottom: 0;
  font-size: inherit;
}

.role-option {
  display: flex;
  align-items: flex-start;
  gap: $space-3;
  padding: $space-3;
  border: 1px solid $color-line;
  border-radius: $radius-control;
  cursor: pointer;

  .form-check-input {
    flex-shrink: 0;
    margin-top: 0.2rem;
  }

  &.is-selected {
    border-color: $color-action;
  }

  &.is-disabled {
    cursor: not-allowed;
    opacity: 0.7;
  }
}

.role-label {
  display: block;
  font-weight: 600;
}

.role-description {
  display: block;
  color: $color-steel;
  font-size: 0.875rem;
}
</style>
