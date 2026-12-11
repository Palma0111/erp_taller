<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink, RouterView, useRoute } from 'vue-router'
import { usePermissions } from '@/composables/usePermissions'
import type { Permission } from '@/types/auth'

/** Configuración: una pestaña por sección, cada una con su ruta y su permiso. */
const route = useRoute()
const { can } = usePermissions()

const TABS: { name: string; label: string; permission: Permission }[] = [
  { name: 'settings-workshop', label: 'Datos del taller', permission: 'settings.manage' },
  { name: 'settings-users', label: 'Usuarios', permission: 'users.manage' },
]

const tabs = computed(() => TABS.filter((tab) => can(tab.permission)))
</script>

<template>
  <section aria-labelledby="settings-title">
    <header class="page-header">
      <div>
        <h1 id="settings-title" class="page-title">Configuración</h1>
        <p class="page-subtitle">Datos del taller y usuarios del sistema.</p>
      </div>
    </header>

    <nav class="settings-tabs" aria-label="Secciones de configuración">
      <RouterLink
        v-for="tab in tabs"
        :key="tab.name"
        :to="{ name: tab.name }"
        class="settings-tab"
        :class="{ 'is-active': route.name === tab.name }"
        :aria-current="route.name === tab.name ? 'page' : undefined"
      >
        {{ tab.label }}
      </RouterLink>
    </nav>

    <RouterView />
  </section>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.settings-tabs {
  display: flex;
  gap: $space-1;
  margin-bottom: $space-4;
  border-bottom: 1px solid $color-line;
}

.settings-tab {
  margin-bottom: -1px;
  padding: $space-2 $space-3;
  border-bottom: 2px solid transparent;
  color: $color-steel;
  font-weight: 600;
  text-decoration: none;
  white-space: nowrap;

  &:hover {
    color: $color-asphalt;
  }

  &.is-active {
    border-bottom-color: $color-action;
    color: $color-asphalt;
  }
}
</style>
