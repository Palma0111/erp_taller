<script setup lang="ts">
import { nextTick, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import AppIcon from '@/components/ui/AppIcon.vue'
import { navigationItems } from '@/config/navigation'

const props = defineProps<{
  /** Solo aplica en móvil, donde la sidebar se abre sobre el contenido. */
  open: boolean
}>()

const emit = defineEmits<{
  close: []
  /** Se eligió un módulo, aunque sea la vista actual. */
  navigate: []
}>()

// El módulo activo sale de la ruta: el detalle de un cliente o el
// expediente de un vehículo siguen marcando Clientes.
const route = useRoute()
const closeButton = ref<HTMLButtonElement | null>(null)

watch(
  () => props.open,
  async (isOpen) => {
    if (!isOpen) return
    await nextTick()
    closeButton.value?.focus()
  },
)
</script>

<template>
  <aside class="sidebar" :class="{ 'is-open': open }">
    <div class="sidebar-brand">
      <AppIcon name="nut" :size="26" class="sidebar-brand-mark" />
      <span class="sidebar-brand-name">ERP Taller</span>
      <button
        ref="closeButton"
        type="button"
        class="sidebar-close"
        aria-label="Cerrar menú"
        @click="emit('close')"
      >
        <AppIcon name="close" />
      </button>
    </div>

    <nav class="sidebar-nav" aria-label="Módulos">
      <p class="sidebar-section" aria-hidden="true">Módulos</p>
      <ul class="sidebar-list">
        <li v-for="item in navigationItems" :key="item.id">
          <RouterLink
            v-if="item.status === 'available'"
            :to="{ name: item.routeName }"
            class="sidebar-link"
            :class="{ 'is-active': route.meta.module === item.id }"
            @click="emit('navigate')"
          >
            <AppIcon :name="item.icon" class="sidebar-icon" />
            <span class="sidebar-text">
              <span class="sidebar-label">{{ item.label }}</span>
            </span>
          </RouterLink>

          <span v-else class="sidebar-link is-upcoming" role="link" aria-disabled="true">
            <AppIcon :name="item.icon" class="sidebar-icon" />
            <span class="sidebar-text">
              <span class="sidebar-label">{{ item.label }}</span>
              <span class="sidebar-soon">Próximamente</span>
            </span>
          </span>
        </li>
      </ul>
    </nav>
  </aside>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.sidebar {
  position: relative;
  z-index: $z-sidebar;
  display: flex;
  flex-direction: column;
  flex-shrink: 0;
  width: $sidebar-width;
  height: 100%;
  background: $color-asphalt;
  color: $color-on-asphalt-muted;
  border-right: 1px solid $color-asphalt-line;
}

.sidebar-brand {
  display: flex;
  align-items: center;
  gap: $space-3;
  flex-shrink: 0;
  height: $topbar-height;
  padding: 0 $space-3 0 $space-5;
  border-bottom: 1px solid $color-asphalt-line;
}

.sidebar-brand-mark {
  flex-shrink: 0;
  color: $color-safety;
}

.sidebar-brand-name {
  color: $color-on-asphalt;
  font-family: $font-heading;
  font-size: 1.0625rem;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  white-space: nowrap;
}

.sidebar-close {
  display: none;
  align-items: center;
  justify-content: center;
  width: 44px;
  height: 44px;
  margin-left: auto;
  padding: 0;
  border: 0;
  border-radius: $radius-control;
  background: transparent;
  color: $color-on-asphalt-muted;

  &:hover {
    background: $color-asphalt-raised;
    color: $color-on-asphalt;
  }

  &:focus-visible {
    outline: 2px solid $color-safety;
    outline-offset: -2px;
  }
}

.sidebar-nav {
  flex: 1;
  overflow-y: auto;
  padding: $space-4 $space-3;
}

.sidebar-section {
  margin: 0 0 $space-2;
  padding: 0 $space-3;
  color: $color-on-asphalt-disabled;
  font-family: $font-heading;
  font-size: 0.6875rem;
  font-weight: 600;
  letter-spacing: 0.12em;
  text-transform: uppercase;
}

.sidebar-list {
  display: flex;
  flex-direction: column;
  gap: 2px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.sidebar-link {
  position: relative;
  display: flex;
  align-items: center;
  gap: $space-3;
  min-height: 44px;
  padding: $space-2 $space-3;
  border-radius: $radius-control;
  color: $color-on-asphalt-muted;
  font-family: $font-heading;
  font-size: 0.9375rem;
  text-decoration: none;
  transition:
    background-color $transition-fast,
    color $transition-fast;

  &:focus-visible {
    outline: 2px solid $color-safety;
    outline-offset: -2px;
  }
}

a.sidebar-link:hover {
  background: $color-asphalt-raised;
  color: $color-on-asphalt;
  text-decoration: none;
}

.sidebar-link.is-active {
  background: $color-asphalt-raised;
  color: $color-on-asphalt;

  &::before {
    content: '';
    position: absolute;
    top: $space-2;
    bottom: $space-2;
    left: 0;
    width: 3px;
    border-radius: 0 $radius-tight $radius-tight 0;
    background: $color-safety;
  }

  .sidebar-icon {
    color: $color-safety;
  }
}

.sidebar-link.is-upcoming {
  color: $color-on-asphalt-disabled;
  cursor: not-allowed;
}

.sidebar-icon {
  flex-shrink: 0;
}

.sidebar-text {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
}

.sidebar-soon {
  font-family: $font-mono;
  font-size: 0.625rem;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}

// Tablet: columna de íconos; el nombre aparece como tooltip.
@media (min-width: $breakpoint-tablet) and (max-width: $breakpoint-desktop - 0.02px) {
  .sidebar {
    width: $sidebar-rail-width;
  }

  .sidebar-brand {
    justify-content: center;
    padding: 0;
  }

  .sidebar-brand-name,
  .sidebar-section {
    display: none;
  }

  .sidebar-nav {
    overflow: visible;
    padding: $space-4 $space-2;
  }

  .sidebar-link {
    justify-content: center;
    padding: $space-3 0;
  }

  // Sigue en el árbol de accesibilidad: solo se oculta visualmente.
  .sidebar-text {
    position: absolute;
    top: 50%;
    left: calc(100% + #{$space-3});
    padding: $space-1 $space-2;
    border: 1px solid $color-asphalt-line;
    border-radius: $radius-control;
    background: $color-asphalt;
    color: $color-on-asphalt;
    white-space: nowrap;
    opacity: 0;
    pointer-events: none;
    transform: translateY(-50%);
    transition: opacity $transition-fast;
  }

  .sidebar-link:hover .sidebar-text,
  .sidebar-link:focus-visible .sidebar-text {
    opacity: 1;
  }

  .sidebar-soon {
    color: $color-on-asphalt-muted;
  }
}

// Móvil: oculta, se abre sobre el contenido.
@media (max-width: $breakpoint-tablet - 0.02px) {
  .sidebar {
    position: fixed;
    inset: 0 auto 0 0;
    z-index: $z-sidebar-overlay;
    width: min(280px, 85vw);
    visibility: hidden;
    transform: translateX(-100%);
    transition:
      transform $transition-fast,
      visibility 0s linear 0.2s;
  }

  .sidebar.is-open {
    visibility: visible;
    transform: none;
    transition: transform $transition-fast;
  }

  .sidebar-close {
    display: inline-flex;
  }
}

@media (prefers-reduced-motion: reduce) {
  .sidebar,
  .sidebar.is-open,
  .sidebar-link,
  .sidebar-text {
    transition: none;
  }
}
</style>
