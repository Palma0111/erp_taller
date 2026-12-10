<script setup lang="ts">
import { computed } from 'vue'
import type { Product } from '@/types/product'

/**
 * Aviso del estado de un producto: desactivado, o con la existencia en su
 * mínimo o por debajo. Si no hay nada que avisar, no se muestra.
 */
const props = defineProps<{
  product: Pick<Product, 'is_active' | 'low_stock'>
}>()

const badge = computed(() => {
  if (!props.product.is_active) return { tone: 'inactive', label: 'Desactivado' }
  if (props.product.low_stock) return { tone: 'low', label: 'Bajo mínimo' }
  return null
})
</script>

<template>
  <span v-if="badge" class="stock-badge" :class="`stock-badge-${badge.tone}`">
    {{ badge.label }}
  </span>
</template>

<style scoped lang="scss">
@use 'sass:color';
@use '@/styles/tokens' as *;

// Mismo estilo que la insignia de estado de las órdenes.
.stock-badge {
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

.stock-badge-low {
  background: $color-warning-subtle;
  color: $color-warning-text;
}

.stock-badge-inactive {
  background: color.mix($color-steel, $color-surface, 6%);
  color: $color-steel;
}
</style>
