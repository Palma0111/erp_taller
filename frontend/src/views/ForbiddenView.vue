<script setup lang="ts">
import { RouterLink } from 'vue-router'
import AppIcon from '@/components/ui/AppIcon.vue'
import { useAuth } from '@/composables/useAuth'
import { HOME_PATH } from '@/router/guards'

const { user } = useAuth()
</script>

<template>
  <section class="forbidden" aria-labelledby="forbidden-title">
    <AppIcon name="lock" :size="40" class="forbidden-icon" />
    <h1 id="forbidden-title" class="page-title">No tienes permiso para ver esta página</h1>
    <p class="page-subtitle">
      <template v-if="user">Tu rol, {{ user.role_label }}, no incluye esta sección. </template>
      Si la necesitas, habla con el administrador.
    </p>
    <RouterLink :to="HOME_PATH" class="btn btn-primary">Ir al inicio</RouterLink>
  </section>
</template>

<style scoped lang="scss">
.forbidden {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.75rem;
  max-width: 32rem;
  margin: 4rem auto;
  text-align: center;
}

.forbidden-icon {
  color: var(--bs-secondary-color);
}
</style>
