<script setup lang="ts">
import { computed, reactive } from 'vue'
import FormErrorAlert from '@/components/ui/FormErrorAlert.vue'
import FormField from '@/components/ui/FormField.vue'
import { useAuth } from '@/composables/useAuth'
import { useSubmit } from '@/composables/useSubmit'
import { useToast } from '@/composables/useToast'
import { changePassword } from '@/services/auth'

/**
 * Mi cuenta: los datos de la sesión y el cambio de la propia contraseña. El
 * nombre, el correo y el rol los cambia el administrador.
 */
const { user } = useAuth()
const toast = useToast()

const FIELDS = ['current_password', 'password', 'password_confirmation'] as const
const PASSWORD_MIN_LENGTH = 8
const PASSWORD_MAX_LENGTH = 255

const values = reactive({ current: '', password: '', confirmation: '' })
const { busy, error, submit } = useSubmit()
const fieldErrors = computed(() => error.value?.fieldErrors() ?? {})

async function onSubmit(): Promise<void> {
  const saved = await submit(() =>
    changePassword({
      current_password: values.current,
      password: values.password,
      password_confirmation: values.confirmation,
    }),
  )
  if (!saved) return

  values.current = ''
  values.password = ''
  values.confirmation = ''
  toast.success('Contraseña cambiada. Se cerraron tus sesiones en otros equipos.')
}
</script>

<template>
  <section aria-labelledby="account-title">
    <header class="page-header">
      <div>
        <h1 id="account-title" class="page-title">Mi cuenta</h1>
        <p class="page-subtitle">Tus datos de acceso al sistema.</p>
      </div>
    </header>

    <div v-if="user" class="row g-4">
      <div class="col-lg-5">
        <section class="panel" aria-labelledby="account-data-title">
          <header class="panel-header">
            <h2 id="account-data-title" class="panel-title">Tus datos</h2>
          </header>
          <dl class="data-list panel-body">
            <div class="data-list-wide">
              <dt>Nombre</dt>
              <dd>{{ user.name }}</dd>
            </div>
            <div class="data-list-wide">
              <dt>Correo</dt>
              <dd>{{ user.email }}</dd>
            </div>
            <div class="data-list-wide">
              <dt>Rol</dt>
              <dd>{{ user.role_label }}</dd>
            </div>
          </dl>
          <p class="account-note panel-body">
            Para cambiar tu nombre, tu correo o tu rol, habla con el administrador.
          </p>
        </section>
      </div>

      <div class="col-lg-7">
        <section class="panel" aria-labelledby="password-title">
          <header class="panel-header">
            <h2 id="password-title" class="panel-title">Cambiar contraseña</h2>
          </header>
          <form class="row g-3 panel-body" novalidate @submit.prevent="onSubmit">
            <div v-if="error" class="col-12">
              <FormErrorAlert :error="error" :fields="FIELDS" />
            </div>

            <FormField
              v-slot="field"
              class="col-12"
              label="Contraseña actual"
              required
              :error="fieldErrors.current_password"
            >
              <input
                :id="field.id"
                v-model="values.current"
                type="password"
                class="form-control"
                :class="{ 'is-invalid': field.invalid }"
                :aria-invalid="field.invalid"
                :aria-describedby="field.describedBy"
                autocomplete="current-password"
                :maxlength="PASSWORD_MAX_LENGTH"
                required
              />
            </FormField>

            <FormField
              v-slot="field"
              class="col-sm-6"
              label="Contraseña nueva"
              :hint="`Al menos ${PASSWORD_MIN_LENGTH} caracteres.`"
              required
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
                :minlength="PASSWORD_MIN_LENGTH"
                :maxlength="PASSWORD_MAX_LENGTH"
                required
              />
            </FormField>

            <FormField
              v-slot="field"
              class="col-sm-6"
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
                :maxlength="PASSWORD_MAX_LENGTH"
                required
              />
            </FormField>

            <div class="col-12">
              <button type="submit" class="btn btn-primary" :disabled="busy">
                {{ busy ? 'Guardando…' : 'Cambiar contraseña' }}
              </button>
            </div>
          </form>
        </section>
      </div>
    </div>
  </section>
</template>

<style scoped lang="scss">
.account-note {
  margin: 0;
  padding-top: 0;
  color: var(--bs-secondary-color);
  font-size: 0.875rem;
}
</style>
