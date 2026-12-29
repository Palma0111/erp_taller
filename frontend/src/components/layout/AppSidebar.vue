<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/ui/AppIcon.vue'
import { useAuth } from '@/composables/useAuth'
import { usePermissions } from '@/composables/usePermissions'
import { useToast } from '@/composables/useToast'
import { navigationItems } from '@/config/navigation'
import { toApiError } from '@/services/apiError'

const props = defineProps<{
  /** Solo aplica en móvil, donde la sidebar se abre sobre el contenido. */
  open: boolean
}>()

const emit = defineEmits<{
  close: []
  /** Se eligió un módulo, aunque sea la vista actual. */
  navigate: []
}>()

// El módulo activo sale de la ruta: la ficha de un vehículo sigue marcando
// Flota, y despachar sigue marcando Combustible.
const route = useRoute()
const { can } = usePermissions()

// Cada rol ve solo los módulos que puede abrir.
const visibleItems = computed(() =>
  navigationItems.filter((item) => !item.permission || can(item.permission)),
)

// El logo vive en public/. Escrito como src fijo, Vitest lo trata como un
// módulo que importar y la prueba no carga.
const logoSrc = `${import.meta.env.BASE_URL}logo.png`

const closeButton = ref<HTMLButtonElement | null>(null)

watch(
  () => props.open,
  async (isOpen) => {
    if (!isOpen) return
    await nextTick()
    closeButton.value?.focus()
  },
)

// Usuario de la sesión y cierre de sesión.
const auth = useAuth()
const router = useRouter()
const toast = useToast()
const loggingOut = ref(false)
const initial = computed(() => auth.user.value?.name.trim().charAt(0).toUpperCase() ?? '')

async function onLogout(): Promise<void> {
  if (loggingOut.value) return
  loggingOut.value = true
  try {
    await auth.logout()
    emit('navigate')
    // replace: la vista actual sale del historial; la guardia cuida el resto de "atrás".
    await router.replace({ name: 'login' })
  } catch (error) {
    // La sesión sigue abierta en el servidor: la persona se queda donde estaba.
    toast.error(toApiError(error).message)
  } finally {
    loggingOut.value = false
  }
}
</script>

<template>
  <aside class="sidebar" :class="{ 'is-open': open }">
    <div class="sidebar-brand">
      <RouterLink
        :to="{ name: 'dashboard' }"
        class="sidebar-brand-link"
        aria-label="Ir al Panel"
        @click="emit('navigate')"
      >
        <img :src="logoSrc" alt="Grupo Remor" class="sidebar-brand-logo" />
      </RouterLink>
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
        <li v-for="item in visibleItems" :key="item.id">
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

    <div v-if="auth.user.value" class="sidebar-account">
      <div class="sidebar-user">
        <span class="sidebar-avatar" aria-hidden="true">{{ initial }}</span>
        <span class="sidebar-user-text">
          <span class="sidebar-user-name">{{ auth.user.value.name }}</span>
          <span class="sidebar-user-role">{{ auth.user.value.role_label }}</span>
        </span>
      </div>
      <RouterLink
        :to="{ name: 'account' }"
        class="sidebar-link"
        :class="{ 'is-active': route.meta.module === 'account' }"
        @click="emit('navigate')"
      >
        <AppIcon name="user" class="sidebar-icon" />
        <span class="sidebar-text">
          <span class="sidebar-label">Mi cuenta</span>
        </span>
      </RouterLink>
      <button
        type="button"
        class="sidebar-link sidebar-logout"
        :disabled="loggingOut"
        @click="onLogout"
      >
        <AppIcon name="logout" class="sidebar-icon" />
        <span class="sidebar-text">
          <span class="sidebar-label">{{ loggingOut ? 'Cerrando sesión…' : 'Cerrar sesión' }}</span>
        </span>
      </button>
    </div>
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
  position: relative;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  padding: $space-4 $space-5 $space-2;
}

.sidebar-brand-link {
  display: block;
  border-radius: $radius-control;

  &:focus-visible {
    outline: 2px solid $color-safety;
    outline-offset: 4px;
  }
}

.sidebar-brand-logo {
  display: block;
  width: 180px;
  max-width: 100%;
  height: auto;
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

.sidebar-account {
  display: flex;
  flex-direction: column;
  gap: $space-1;
  flex-shrink: 0;
  padding: $space-3;
  border-top: 1px solid $color-asphalt-line;
}

.sidebar-user {
  display: flex;
  align-items: center;
  gap: $space-3;
  min-width: 0;
  padding: $space-2 $space-3;
}

.sidebar-avatar {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  width: 32px;
  height: 32px;
  border-radius: 50%;
  background: $color-asphalt-raised;
  color: $color-on-asphalt;
  font-family: $font-heading;
  font-weight: 700;
}

.sidebar-user-text {
  display: flex;
  flex-direction: column;
  min-width: 0;
}

.sidebar-user-name,
.sidebar-user-role {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.sidebar-user-name {
  color: $color-on-asphalt;
  font-size: 0.875rem;
}

.sidebar-user-role {
  font-size: 0.75rem;
}

.sidebar-logout {
  width: 100%;
  border: 0;
  background: transparent;
  text-align: left;

  &:hover:not(:disabled) {
    background: $color-asphalt-raised;
    color: $color-on-asphalt;
  }

  &:disabled {
    opacity: 0.6;
    cursor: progress;
  }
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
    padding: $space-3 $space-2;
  }

  .sidebar-brand-logo {
    width: 52px;
  }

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

  .sidebar-account {
    padding: $space-3 $space-2;
  }

  .sidebar-user {
    justify-content: center;
    padding: $space-2 0;
  }

  // Nombre y correo no caben en la columna: quedan para lectores de pantalla.
  .sidebar-user-text {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip-path: inset(50%);
    white-space: nowrap;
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
    position: absolute;
    top: $space-2;
    right: $space-2;
    display: inline-flex;
  }

  .sidebar-brand-logo {
    width: 150px;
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
