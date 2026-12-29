<script setup lang="ts">
import { RouterLink } from 'vue-router'
import AppIcon from '@/components/ui/AppIcon.vue'
import { HOME_PATH } from '@/router/guards'
</script>

<template>
  <section class="not-found" aria-labelledby="not-found-title">
    <AppIcon name="search" :size="40" class="not-found-icon" />
    <h1 id="not-found-title" class="page-title">Esta página no existe</h1>
    <p class="page-subtitle">Revisa la dirección: puede estar mal escrita o haber cambiado.</p>
    <RouterLink :to="HOME_PATH" class="btn btn-primary">Ir al inicio</RouterLink>
  </section>
</template>

<style scoped lang="scss">
.not-found {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.75rem;
  max-width: 32rem;
  margin: 4rem auto;
  text-align: center;
}

.not-found-icon {
  color: var(--bs-secondary-color);
}
</style>
