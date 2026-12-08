<script setup lang="ts">
withDefaults(
  defineProps<{
    variant?: 'danger' | 'warning' | 'info'
  }>(),
  { variant: 'danger' },
)
</script>

<template>
  <div class="app-alert" :class="`app-alert-${variant}`" :role="variant === 'danger' ? 'alert' : 'status'">
    <slot />
  </div>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.app-alert {
  padding: $space-3 $space-4;
  border: 1px solid currentColor;
  border-left-width: 4px;
  border-radius: $radius-control;
  background: $color-surface;
  color: $color-steel;

  :deep(p:last-child) {
    margin-bottom: 0;
  }
}

.app-alert-danger {
  border-color: $color-danger;
  background: $color-danger-subtle;
  color: $color-danger;
}

.app-alert-warning {
  border-color: $color-warning;
  background: $color-warning-subtle;
  color: $color-warning-text;
}

.app-alert-info {
  border-color: $color-steel;
}
</style>
