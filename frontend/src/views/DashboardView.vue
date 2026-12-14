<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { RouterLink, type RouteLocationRaw } from 'vue-router'
import AppAlert from '@/components/ui/AppAlert.vue'
import { useRequest } from '@/composables/useRequest'
import { workOrderStatusInfo } from '@/config/workOrderStatus'
import { getDashboard } from '@/services/dashboard'
import type { WorkOrderStatus } from '@/types/workOrder'
import { formatMoney } from '@/utils/format'

const { data: dashboard, error: loadError, run: load } = useRequest(getDashboard)

onMounted(load)

interface LinkCard {
  id: string
  label: string
  value: number
  hint: string
  to: RouteLocationRaw
  /** Resalta la tarjeta: algo pide atención. */
  alert?: boolean
}

function ordersIn(status: WorkOrderStatus): RouteLocationRaw {
  return { name: 'work-orders', query: { estado: workOrderStatusInfo(status).slug } }
}

const orderCards = computed<LinkCard[]>(() => {
  if (!dashboard.value) return []
  const { received, in_progress, completed, overdue } = dashboard.value.work_orders

  return [
    { id: 'received', label: 'Recibidas', value: received, hint: 'Por iniciar.', to: ordersIn('received') },
    { id: 'in-progress', label: 'En proceso', value: in_progress, hint: 'En reparación.', to: ordersIn('in_progress') },
    {
      id: 'completed',
      label: 'Terminadas',
      value: completed,
      hint: 'Listas para entregar.',
      to: ordersIn('completed'),
    },
    {
      id: 'overdue',
      label: 'Atrasadas',
      value: overdue,
      hint: overdue > 0 ? 'Pasaron su fecha prometida.' : 'Ninguna pasó su fecha prometida.',
      to: { name: 'work-orders', query: { atrasadas: '1' } },
      alert: overdue > 0,
    },
  ]
})

const lowStockCard = computed<LinkCard | null>(() => {
  if (!dashboard.value) return null
  const count = dashboard.value.low_stock_products

  return {
    id: 'low-stock',
    label: 'Repuestos bajo el mínimo',
    value: count,
    hint: count > 0 ? 'Hay que reponerlos.' : 'Todo el inventario está sobre su mínimo.',
    to: { name: 'products', query: { bajo_minimo: '1' } },
    alert: count > 0,
  }
})

/** "2026-12" → "diciembre de 2026". El día 15 evita que la zona horaria cambie el mes. */
const monthLabel = computed(() => {
  if (!dashboard.value) return ''
  const [year, month] = dashboard.value.delivered_this_month.month.split('-').map(Number)
  return new Intl.DateTimeFormat('es-SV', { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(
    new Date(Date.UTC(year!, month! - 1, 15)),
  )
})
</script>

<template>
  <section aria-labelledby="dashboard-title">
    <header class="page-header">
      <div>
        <h1 id="dashboard-title" class="page-title">Panel</h1>
        <p class="page-subtitle">Cómo va el taller hoy. Cada tarjeta lleva a su lista.</p>
      </div>
    </header>

    <AppAlert v-if="loadError">
      <p class="mb-2">{{ loadError.message }}</p>
      <button type="button" class="btn btn-sm btn-outline-danger" @click="load">Reintentar</button>
    </AppAlert>

    <p v-else-if="!dashboard" class="empty-state panel mb-0">Cargando el panel…</p>

    <template v-else>
      <h2 class="dashboard-group">Órdenes en el taller</h2>
      <ul class="dashboard-grid" role="list">
        <li v-for="card in orderCards" :key="card.id">
          <RouterLink
            :to="card.to"
            class="dashboard-card is-link"
            :class="{ 'is-alert': card.alert }"
            :data-card="card.id"
          >
            <span class="dashboard-label">{{ card.label }}</span>
            <span class="dashboard-value">{{ card.value }}</span>
            <span class="dashboard-hint">{{ card.hint }}</span>
          </RouterLink>
        </li>
      </ul>

      <div class="dashboard-columns">
        <div>
          <h2 class="dashboard-group">Este mes</h2>
          <div class="dashboard-card" data-card="delivered">
            <span class="dashboard-label">Entregadas en {{ monthLabel }}</span>
            <span class="dashboard-value">{{ dashboard.delivered_this_month.count }}</span>
            <span class="dashboard-hint">
              Suma de sus totales:
              <strong class="text-data">{{ formatMoney(dashboard.delivered_this_month.total) }}</strong>
            </span>
          </div>
        </div>

        <div v-if="lowStockCard">
          <h2 class="dashboard-group">Inventario</h2>
          <RouterLink
            :to="lowStockCard.to"
            class="dashboard-card is-link"
            :class="{ 'is-alert': lowStockCard.alert }"
            :data-card="lowStockCard.id"
          >
            <span class="dashboard-label">{{ lowStockCard.label }}</span>
            <span class="dashboard-value">{{ lowStockCard.value }}</span>
            <span class="dashboard-hint">{{ lowStockCard.hint }}</span>
          </RouterLink>
        </div>
      </div>
    </template>
  </section>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.dashboard-group {
  margin: 0 0 $space-3;
  color: $color-steel;
  font-family: $font-heading;
  font-size: 0.8125rem;
  font-weight: 600;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}

.dashboard-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: $space-4;
  margin: 0 0 $space-6;
  padding: 0;
  list-style: none;
}

.dashboard-columns {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: $space-4;
}

.dashboard-card {
  display: flex;
  flex-direction: column;
  gap: $space-1;
  height: 100%;
  padding: $space-4 $space-5;
  color: $color-asphalt;
  background: $color-surface;
  border: 1px solid $color-line;
  border-left: 4px solid $color-line;
  border-radius: $radius-panel;
  text-decoration: none;

  &.is-link {
    transition:
      border-color $transition-fast,
      box-shadow $transition-fast;

    &:hover,
    &:focus-visible {
      border-color: $color-steel;
      box-shadow: 0 2px 8px rgba($color-asphalt, 0.08);
    }
  }

  &.is-alert {
    background: $color-warning-subtle;
    border-left-color: $color-warning;

    .dashboard-value {
      color: $color-warning-text;
    }
  }
}

.dashboard-label {
  font-weight: 600;
}

.dashboard-value {
  font-family: $font-heading;
  font-size: 2.25rem;
  font-weight: 600;
  line-height: 1.1;
  font-variant-numeric: tabular-nums;
}

.dashboard-hint {
  color: $color-steel;
  font-size: 0.875rem;
}

@media (max-width: ($breakpoint-desktop - 0.02px)) {
  .dashboard-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: ($breakpoint-phone - 0.02px)) {
  // Las órdenes siguen en dos columnas: los números son cortos y caben.
  .dashboard-grid {
    gap: $space-3;
  }

  .dashboard-columns {
    grid-template-columns: minmax(0, 1fr);
  }

  .dashboard-card {
    padding: $space-3 $space-4;
  }

  .dashboard-value {
    font-size: 1.75rem;
  }
}
</style>
