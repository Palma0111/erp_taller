<script setup lang="ts">
import { nextTick, onMounted, useTemplateRef, watch } from 'vue'
import { RouterLink, RouterView, useRoute } from 'vue-router'
import AppIcon from '@/components/ui/AppIcon.vue'
import { usePermissions } from '@/composables/usePermissions'

/**
 * Combustible: una pestaña por sección, cada una con su ruta. Los tanques,
 * los despachos y sus reportes son de la empresa; los vehículos y conductores
 * a los que se despacha están en Flota.
 */
const route = useRoute()

const TABS = [
  { name: 'fuel-tanks', label: 'Tanques' },
  { name: 'fuel-dispatches', label: 'Despachos' },
  { name: 'fuel-reports', label: 'Reportes' },
] as const

// Despachar es la acción de todos los días: está a mano en cualquier pestaña.
const { can } = usePermissions()

// En el teléfono las pestañas no caben: la activa se lleva a la vista.
const tabs = useTemplateRef<HTMLElement>('tabs')

async function showActiveTab(): Promise<void> {
  await nextTick()
  // jsdom no implementa scrollIntoView.
  tabs.value?.querySelector('.is-active')?.scrollIntoView?.({ block: 'nearest', inline: 'nearest' })
}

onMounted(showActiveTab)
watch(() => route.name, showActiveTab)
</script>

<template>
  <section aria-labelledby="fuel-title">
    <header class="page-header">
      <div>
        <h1 id="fuel-title" class="page-title">Combustible</h1>
        <p class="page-subtitle">
          Los tanques de la empresa, los despachos a la flota y sus reportes.
        </p>
      </div>
      <div v-if="can('fuel.dispatch')" class="page-actions">
        <RouterLink :to="{ name: 'fuel-dispatch-create' }" class="btn btn-primary">
          <AppIcon name="fuel" :size="18" />
          Despachar
        </RouterLink>
      </div>
    </header>

    <nav ref="tabs" class="fuel-tabs" aria-label="Secciones de combustible">
      <RouterLink
        v-for="tab in TABS"
        :key="tab.name"
        :to="{ name: tab.name }"
        class="fuel-tab"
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

// Mismo estilo que las pestañas de Configuración; en pantallas angostas se desplazan.
.fuel-tabs {
  display: flex;
  gap: $space-1;
  margin-bottom: $space-4;
  overflow-x: auto;
  overflow-y: hidden;
  border-bottom: 1px solid $color-line;
}

.fuel-tab {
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
