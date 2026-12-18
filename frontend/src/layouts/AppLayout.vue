<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterView, useRoute } from 'vue-router'
import AppSidebar from '@/components/layout/AppSidebar.vue'
import PlateSearch from '@/components/layout/PlateSearch.vue'
import RoleSimulator from '@/components/layout/RoleSimulator.vue'
import AppIcon from '@/components/ui/AppIcon.vue'
import AppToaster from '@/components/ui/AppToaster.vue'
import { usePermissions } from '@/composables/usePermissions'

const route = useRoute()
const { can } = usePermissions()
const sidebarOpen = ref(false)
const menuButton = ref<HTMLButtonElement | null>(null)
// Al simular otro rol, la vista se monta de nuevo con los datos de ese rol.
const viewKey = ref(0)

function openSidebar(): void {
  sidebarOpen.value = true
}

function closeSidebar({ restoreFocus = true } = {}): void {
  if (!sidebarOpen.value) return
  sidebarOpen.value = false
  if (restoreFocus) menuButton.value?.focus()
}

function onKeydown(event: KeyboardEvent): void {
  if (event.key === 'Escape') closeSidebar()
}

// También se cierra con navegación que no pasa por la sidebar (atrás, adelante).
watch(
  () => route.fullPath,
  () => closeSidebar({ restoreFocus: false }),
)

onMounted(() => document.addEventListener('keydown', onKeydown))
onBeforeUnmount(() => document.removeEventListener('keydown', onKeydown))
</script>

<template>
  <div class="app-shell">
    <AppSidebar
      id="app-sidebar"
      :open="sidebarOpen"
      @close="closeSidebar()"
      @navigate="closeSidebar({ restoreFocus: false })"
    />
    <div v-if="sidebarOpen" class="app-backdrop" aria-hidden="true" @click="closeSidebar()" />

    <div class="app-main">
      <header class="app-topbar">
        <button
          ref="menuButton"
          type="button"
          class="app-menu-button"
          aria-label="Abrir menú"
          aria-controls="app-sidebar"
          :aria-expanded="sidebarOpen"
          @click="openSidebar"
        >
          <AppIcon name="menu" :size="22" />
        </button>
        <AppIcon name="nut" :size="22" class="app-topbar-mark" />
        <span class="app-topbar-title">ERP Taller</span>
      </header>

      <RoleSimulator @changed="viewKey++" />

      <div v-if="can('vehicles.view')" class="app-toolbar">
        <PlateSearch />
      </div>

      <main class="app-content">
        <RouterView :key="viewKey" />
      </main>
    </div>

    <AppToaster />
  </div>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.app-shell {
  display: flex;
  height: 100vh;
  height: 100dvh;
}

.app-main {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-width: 0;
}

// Solo el contenido hace scroll; la sidebar queda fija.
.app-content {
  flex: 1;
  overflow-y: auto;
  overscroll-behavior: contain;
  padding: $space-4;
}

// Barra fija sobre el contenido con la búsqueda rápida por placa.
.app-toolbar {
  position: relative;
  z-index: 1;
  display: flex;
  align-items: center;
  flex-shrink: 0;
  min-height: $topbar-height;
  padding: $space-2 $space-4;
  border-bottom: 1px solid $color-line;
  background: $color-surface;
}

.app-topbar {
  display: flex;
  align-items: center;
  gap: $space-2;
  flex-shrink: 0;
  height: $topbar-height;
  padding: 0 $space-2;
  border-bottom: 2px solid $color-safety;
  background: $color-asphalt;
  color: $color-on-asphalt;
}

.app-topbar-mark {
  color: $color-safety;
}

.app-topbar-title {
  font-family: $font-heading;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
}

.app-menu-button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 44px;
  height: 44px;
  padding: 0;
  border: 0;
  border-radius: $radius-control;
  background: transparent;
  color: inherit;

  &:hover {
    background: $color-asphalt-raised;
  }

  &:focus-visible {
    outline: 2px solid $color-safety;
    outline-offset: -2px;
  }
}

.app-backdrop {
  position: fixed;
  inset: 0;
  z-index: $z-backdrop;
  background: rgba($color-asphalt, 0.55);
}

@media (min-width: $breakpoint-tablet) {
  .app-topbar,
  .app-backdrop {
    display: none;
  }

  .app-content {
    padding: $space-5;
  }

  .app-toolbar {
    padding: $space-2 $space-5;
  }
}

@media (min-width: $breakpoint-desktop) {
  .app-content {
    padding: $space-6;
  }

  .app-toolbar {
    padding: $space-2 $space-6;
  }
}
</style>
