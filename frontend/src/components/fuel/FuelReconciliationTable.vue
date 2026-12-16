<script setup lang="ts">
import { RouterLink } from 'vue-router'
import type { FuelReconciliationReport } from '@/types/fuel'
import { formatGallons } from '@/utils/format'

/** Conciliación: inicial + entradas − despachos ± ajustes = final, en galones. */
defineProps<{
  report: FuelReconciliationReport
}>()

function isZero(gallons: string): boolean {
  return !/[1-9]/.test(gallons)
}

/** Lo que puede sumar o restar lleva siempre su signo. */
function signed(gallons: string): string {
  return isZero(gallons) || gallons.startsWith('-') ? formatGallons(gallons) : `+${formatGallons(gallons)}`
}
</script>

<template>
  <table class="table reconciliation">
    <thead>
      <tr>
        <th scope="col">Tanque</th>
        <th scope="col" class="text-end">Inicial</th>
        <th scope="col" class="text-end">+ Entradas</th>
        <th scope="col" class="text-end">− Despachos</th>
        <th scope="col" class="text-end">± Ajustes</th>
        <th scope="col" class="text-end">= Final</th>
      </tr>
    </thead>
    <tbody>
      <tr v-for="row in report.rows" :key="row.tank.id">
        <td>
          <RouterLink :to="{ name: 'fuel-tank-detail', params: { id: row.tank.id } }">
            {{ row.tank.name }}
          </RouterLink>
          <span class="tank-fuel">{{ row.tank.fuel_type_label }}</span>
          <strong v-if="!isZero(row.difference)" class="tank-difference">
            No cuadra: {{ signed(row.difference) }} gal
          </strong>
        </td>
        <td class="text-data text-end" data-label="Inicial">{{ formatGallons(row.opening_stock) }}</td>
        <td class="text-data text-end" data-label="+ Entradas">{{ formatGallons(row.entries) }}</td>
        <td class="text-data text-end" data-label="− Despachos">{{ formatGallons(row.dispatches) }}</td>
        <td class="text-data text-end" data-label="± Ajustes">{{ signed(row.adjustments) }}</td>
        <td class="text-data text-end fw-semibold" data-label="= Final">{{ formatGallons(row.closing_stock) }}</td>
      </tr>
    </tbody>
  </table>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.tank-fuel,
.tank-difference {
  display: block;
  font-size: 0.8125rem;
}

.tank-fuel {
  color: $color-steel;
}

.tank-difference {
  color: $color-danger;
}

@media (max-width: $breakpoint-desktop - 0.02px) {
  .reconciliation :is(th, td) {
    padding-inline: $space-2;
  }
}

// Ninguna columna sobra en la cuenta: en el teléfono cada tanque es un bloque.
@media (max-width: $breakpoint-tablet - 0.02px) {
  .reconciliation {
    thead {
      display: none;
    }

    tbody,
    tr {
      display: block;
    }

    tr {
      padding: $space-2 0;
      border-bottom: 1px solid $color-line;
    }

    td {
      display: flex;
      justify-content: space-between;
      padding: $space-1 $space-3;
      border: 0;

      &:first-child {
        display: block;
      }

      &[data-label]::before {
        color: $color-steel;
        font-family: $font-body;
        font-weight: 400;
        content: attr(data-label);
      }
    }
  }
}
</style>
