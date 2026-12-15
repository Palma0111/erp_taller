<script setup lang="ts">
/**
 * Marca un vehículo o conductor que el proveedor dio de baja o dejó de
 * enviar. Si está activo, no se muestra.
 */
withDefaults(
  defineProps<{
    active: boolean
    label?: string
  }>(),
  { label: 'Inactivo' },
)
</script>

<template>
  <span v-if="!active" class="fleet-badge" title="Inactivo en el proveedor de la flota: no recibe despachos">
    {{ label }}
  </span>
</template>

<style scoped lang="scss">
@use 'sass:color';
@use '@/styles/tokens' as *;

// Mismo estilo que la insignia de los productos desactivados.
.fleet-badge {
  display: inline-block;
  padding: 0.125rem $space-2;
  border: 1px solid currentcolor;
  border-radius: $radius-tight;
  background: color.mix($color-steel, $color-surface, 6%);
  color: $color-steel;
  font-family: $font-heading;
  font-size: 0.75rem;
  font-weight: 600;
  letter-spacing: 0.02em;
  line-height: 1.4;
  white-space: nowrap;
}
</style>
