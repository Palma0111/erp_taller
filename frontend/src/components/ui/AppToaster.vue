<script setup lang="ts">
import AppIcon from './AppIcon.vue'
import { useToast } from '@/composables/useToast'

const { toasts, dismiss } = useToast()
</script>

<template>
  <!-- La región existe siempre para que los lectores de pantalla anuncien cada aviso. -->
  <div class="app-toaster" role="status" aria-live="polite">
    <div v-for="toast in toasts" :key="toast.id" class="app-toast" :class="`app-toast-${toast.variant}`">
      <span class="app-toast-message">{{ toast.message }}</span>
      <button type="button" class="app-toast-close" aria-label="Cerrar aviso" @click="dismiss(toast.id)">
        <AppIcon name="close" :size="16" />
      </button>
    </div>
  </div>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.app-toaster {
  position: fixed;
  right: $space-4;
  bottom: $space-4;
  z-index: $z-toast;
  display: flex;
  flex-direction: column;
  gap: $space-2;
  width: min(360px, calc(100vw - #{$space-6}));
  pointer-events: none;
}

.app-toast {
  display: flex;
  align-items: center;
  gap: $space-3;
  padding: $space-3 $space-2 $space-3 $space-4;
  border-left: 4px solid $color-success;
  border-radius: $radius-control;
  background: $color-asphalt;
  color: $color-on-asphalt;
  pointer-events: auto;
}

.app-toast-danger {
  border-left-color: $color-danger;
}

.app-toast-message {
  flex: 1;
}

.app-toast-close {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 28px;
  height: 28px;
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
</style>
