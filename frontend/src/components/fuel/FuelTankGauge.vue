<script setup lang="ts">
import { computed } from 'vue'
import type { FuelTank } from '@/types/fuel'

/**
 * Barra de llenado de un tanque, con una marca en el mínimo. El porcentaje es
 * solo para dibujarla: las cantidades exactas se muestran aparte.
 */
const props = defineProps<{
  tank: Pick<FuelTank, 'name' | 'stock' | 'capacity' | 'min_stock' | 'low_stock'>
}>()

function percentOf(gallons: string): number {
  const capacity = Number(props.tank.capacity)
  return capacity > 0 ? Math.min(100, Math.max(0, (Number(gallons) / capacity) * 100)) : 0
}

const level = computed(() => percentOf(props.tank.stock))
const minimum = computed(() => percentOf(props.tank.min_stock))
</script>

<template>
  <div class="gauge">
    <div
      class="gauge-track"
      role="meter"
      :aria-label="`Llenado de ${tank.name}`"
      aria-valuemin="0"
      aria-valuemax="100"
      :aria-valuenow="Math.round(level)"
      :aria-valuetext="`${Math.round(level)} % de la capacidad`"
    >
      <div class="gauge-fill" :class="{ 'is-low': tank.low_stock }" :style="{ width: `${level}%` }" />
      <div v-if="minimum > 0" class="gauge-minimum" :style="{ left: `${minimum}%` }" title="Mínimo" />
    </div>
    <span class="gauge-percent text-data" aria-hidden="true">{{ Math.round(level) }} %</span>
  </div>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.gauge {
  display: flex;
  align-items: center;
  gap: $space-3;
}

.gauge-track {
  position: relative;
  flex: 1;
  height: 14px;
  overflow: hidden;
  border: 1px solid $color-line;
  border-radius: $radius-control;
  background: $color-paper;
}

.gauge-fill {
  height: 100%;
  background: $color-steel;
  transition: width $transition-fast;

  &.is-low {
    background: $color-warning;
  }
}

.gauge-minimum {
  position: absolute;
  top: 0;
  bottom: 0;
  width: 2px;
  margin-left: -1px;
  background: $color-asphalt;
}

.gauge-percent {
  min-width: 3.5rem;
  color: $color-steel;
  font-size: 0.875rem;
  text-align: right;
}
</style>
