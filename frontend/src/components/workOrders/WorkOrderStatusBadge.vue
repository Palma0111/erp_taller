<script setup lang="ts">
import { computed } from 'vue'
import { workOrderStatusInfo } from '@/config/workOrderStatus'
import type { WorkOrderStatus } from '@/types/workOrder'

/**
 * Insignia del estado de una orden. Fondo suave, texto oscuro y borde del
 * mismo tono: el color ayuda, pero el nombre siempre está escrito.
 */
const props = defineProps<{
  status: WorkOrderStatus
}>()

const info = computed(() => workOrderStatusInfo(props.status))
</script>

<template>
  <span class="status-badge" :class="`status-badge-${status}`">{{ info.label }}</span>
</template>

<style scoped lang="scss">
@use 'sass:color';
@use '@/styles/tokens' as *;

// Cada estado: color de texto y borde; el fondo es el mismo color muy aclarado.
// Con 6 % de mezcla, todos los textos superan 4.5:1 sobre su fondo (WCAG AA);
// el más justo es el verde, con 4.66:1.
$tones: (
  received: $color-steel,
  in_progress: $color-action,
  completed: $color-success,
  delivered: $color-asphalt,
  cancelled: $color-danger,
);

.status-badge {
  display: inline-block;
  padding: 0.125rem $space-2;
  border: 1px solid currentcolor;
  border-radius: $radius-tight;
  font-family: $font-heading;
  font-size: 0.75rem;
  font-weight: 600;
  letter-spacing: 0.02em;
  line-height: 1.4;
  white-space: nowrap;
}

@each $status, $tone in $tones {
  .status-badge-#{$status} {
    background: color.mix($tone, $color-surface, 6%);
    color: $tone;
  }
}
</style>
