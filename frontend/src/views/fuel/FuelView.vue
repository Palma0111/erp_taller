<script setup lang="ts">
import { provide, ref } from 'vue'
import { RouterLink, RouterView, useRoute } from 'vue-router'
import FleetSyncStatus from '@/components/fuel/FleetSyncStatus.vue'
import { FLEET_SYNC_VERSION } from '@/components/fuel/fleetSync'

/**
 * Combustible: una pestaña por sección, cada una con su ruta. La flota y los
 * conductores vienen del proveedor; la barra de sincronización queda arriba
 * de todas las pestañas.
 */
const route = useRoute()

const TABS = [
  { name: 'fuel-fleet', label: 'Flota' },
  { name: 'fuel-drivers', label: 'Conductores' },
  { name: 'fuel-sync-runs', label: 'Sincronizaciones' },
] as const

// Cada «Sincronizar ahora» suma uno: las pestañas lo observan para recargar.
const syncVersion = ref(0)
provide(FLEET_SYNC_VERSION, syncVersion)
</script>

<template>
  <section aria-labelledby="fuel-title">
    <header class="page-header">
      <div>
        <h1 id="fuel-title" class="page-title">Combustible</h1>
        <p class="page-subtitle">
          Flota y conductores sincronizados desde el proveedor de la flota.
        </p>
      </div>
    </header>

    <div class="panel panel-body mb-4">
      <FleetSyncStatus @synced="syncVersion++" />
    </div>

    <nav class="fuel-tabs" aria-label="Secciones de combustible">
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
