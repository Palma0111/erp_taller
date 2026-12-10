<script setup lang="ts">
import { computed, reactive } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppIcon from '@/components/ui/AppIcon.vue'
import FormErrorAlert from '@/components/ui/FormErrorAlert.vue'
import FormField from '@/components/ui/FormField.vue'
import { useAuth } from '@/composables/useAuth'
import { useSubmit } from '@/composables/useSubmit'
import { safeRedirect } from '@/router/guards'

const FIELDS = ['email', 'password'] as const

const route = useRoute()
const router = useRouter()
const auth = useAuth()
const { busy, error, submit } = useSubmit()

const values = reactive({ email: '', password: '' })
const fieldErrors = computed(() => error.value?.fieldErrors() ?? {})

async function onSubmit(): Promise<void> {
  const signedIn = await submit(() =>
    auth.login({ email: values.email.trim(), password: values.password }),
  )

  if (signedIn) {
    await router.replace(safeRedirect(route.query.redirect))
  } else {
    // Tras un intento fallido se vuelve a escribir la contraseña, nunca se deja a la vista.
    values.password = ''
  }
}
</script>

<template>
  <main class="login">
    <section class="login-card" aria-labelledby="login-title">
      <header class="login-brand">
        <AppIcon name="nut" :size="32" class="login-brand-mark" />
        <span class="login-brand-name">ERP Taller</span>
      </header>

      <h1 id="login-title" class="login-title">Iniciar sesión</h1>
      <p class="login-subtitle">Entra con tu correo y tu contraseña.</p>

      <AppAlert v-if="auth.sessionExpired.value && !error" variant="warning" class="mb-3">
        <p>Tu sesión expiró. Inicia sesión de nuevo para continuar.</p>
      </AppAlert>

      <form class="d-grid gap-3" novalidate @submit.prevent="onSubmit">
        <FormErrorAlert :error="error" :fields="FIELDS" />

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
            autocomplete="username"
            inputmode="email"
            required
            autofocus
          />
        </FormField>

        <FormField v-slot="field" label="Contraseña" :error="fieldErrors.password">
          <input
            :id="field.id"
            v-model="values.password"
            type="password"
            class="form-control"
            :class="{ 'is-invalid': field.invalid }"
            :aria-invalid="field.invalid"
            :aria-describedby="field.describedBy"
            maxlength="255"
            autocomplete="current-password"
            required
          />
        </FormField>

        <button type="submit" class="btn btn-primary login-submit" :disabled="busy">
          {{ busy ? 'Entrando…' : 'Entrar' }}
        </button>
      </form>
    </section>
  </main>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.login {
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 100vh;
  min-height: 100dvh;
  padding: $space-5 $space-4;
  background: $color-asphalt;
}

.login-card {
  width: 100%;
  max-width: 400px;
  padding: $space-6 $space-5;
  border-top: 4px solid $color-safety;
  border-radius: $radius-panel;
  background: $color-surface;
}

.login-brand {
  display: flex;
  align-items: center;
  gap: $space-3;
  margin-bottom: $space-5;
}

.login-brand-mark {
  color: $color-safety;
}

.login-brand-name {
  color: $color-asphalt;
  font-family: $font-heading;
  font-size: 1.125rem;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
}

.login-title {
  margin-bottom: $space-1;
  font-family: $font-heading;
  font-size: 1.5rem;
  font-weight: 700;
}

.login-subtitle {
  margin-bottom: $space-5;
  color: $color-steel;
}

.login-submit {
  justify-content: center;
  min-height: 44px;
  margin-top: $space-2;
}

@media (min-width: $breakpoint-tablet) {
  .login-card {
    padding: $space-7 $space-6;
  }
}
</style>
