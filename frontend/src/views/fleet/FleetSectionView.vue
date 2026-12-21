<script setup lang="ts">
import { nextTick, onMounted, provide, ref, useTemplateRef, watch } from 'vue'
import { RouterLink, RouterView, useRoute } from 'vue-router'
import FleetSyncStatus from '@/components/fleet/FleetSyncStatus.vue'
import { FLEET_SYNC_VERSION } from '@/components/fleet/fleetSync'

/**
 * Flota: los vehículos de la empresa que atiende el taller y a los que se
 * despacha combustible, con sus conductores. Todo viene de la API del
 * proveedor, así que las pestañas comparten la barra de sincronización.
 */
const route = useRoute()

const TABS = [
  { name: 'fleet', label: 'Vehículos' },
  { name: 'fleet-drivers', label: 'Conductores' },
  { name: 'fleet-sync-runs', label: 'Sincronizaciones' },
] as const

// En el teléfono las pestañas no caben: la activa se lleva a la vista.
const tabs = useTemplateRef<HTMLElement>('tabs')

async function showActiveTab(): Promise<void> {
  await nextTick()
  // jsdom no implementa scrollIntoView.
  tabs.value?.querySelector('.is-active')?.scrollIntoView?.({ block: 'nearest', inline: 'nearest' })
}

onMounted(showActiveTab)
watch(() => route.name, showActiveTab)

// Cada «Sincronizar ahora» suma uno: las pestañas lo observan para recargar.
const syncVersion = ref(0)
provide(FLEET_SYNC_VERSION, syncVersion)
</script>

<template>
  <section aria-labelledby="fleet-title">
    <header class="page-header">
      <div>
        <h1 id="fleet-title" class="page-title">Flota</h1>
        <p class="page-subtitle">
          Los vehículos de la empresa y sus conductores, tal como los manda el proveedor de la flota.
        </p>
      </div>
    </header>

    <nav ref="tabs" class="section-tabs" aria-label="Secciones de la flota">
      <RouterLink
        v-for="tab in TABS"
        :key="tab.name"
        :to="{ name: tab.name }"
        class="section-tab"
        :class="{ 'is-active': route.name === tab.name }"
        :aria-current="route.name === tab.name ? 'page' : undefined"
      >
        {{ tab.label }}
      </RouterLink>
    </nav>

    <div class="panel panel-body mb-4">
      <FleetSyncStatus @synced="syncVersion++" />
    </div>

    <RouterView />
  </section>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

// Mismo estilo que las pestañas de Combustible; en pantallas angostas se desplazan.
.section-tabs {
  display: flex;
  gap: $space-1;
  margin-bottom: $space-4;
  overflow-x: auto;
  overflow-y: hidden;
  border-bottom: 1px solid $color-line;
}

.section-tab {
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
