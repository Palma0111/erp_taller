<script setup lang="ts">
import { computed, nextTick, onMounted, provide, ref, useTemplateRef, watch } from 'vue'
import { RouterLink, RouterView, useRoute } from 'vue-router'
import FleetSyncStatus from '@/components/fuel/FleetSyncStatus.vue'
import { FLEET_SYNC_VERSION } from '@/components/fuel/fleetSync'
import AppIcon from '@/components/ui/AppIcon.vue'
import { usePermissions } from '@/composables/usePermissions'

/**
 * Combustible: una pestaña por sección, cada una con su ruta. La flota y los
 * conductores vienen del proveedor, así que sus pestañas muestran la barra de
 * sincronización; los tanques, los despachos y sus reportes son de la empresa
 * y no la necesitan.
 */
const route = useRoute()

const TABS = [
  { name: 'fuel-fleet', label: 'Flota' },
  { name: 'fuel-drivers', label: 'Conductores' },
  { name: 'fuel-tanks', label: 'Tanques' },
  { name: 'fuel-dispatches', label: 'Despachos' },
  { name: 'fuel-reports', label: 'Reportes' },
  { name: 'fuel-sync-runs', label: 'Sincronizaciones' },
] as const

const OWN_TABS = ['fuel-tanks', 'fuel-dispatches', 'fuel-reports']
const showsSync = computed(() => !OWN_TABS.includes(String(route.name)))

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
          Flota y conductores del proveedor, y los tanques y despachos de la empresa.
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

    <div v-if="showsSync" class="panel panel-body mb-4">
      <FleetSyncStatus @synced="syncVersion++" />
    </div>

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
