<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { RouterLink, type RouteLocationRaw } from 'vue-router'
import FuelTankGauge from '@/components/fuel/FuelTankGauge.vue'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppIcon from '@/components/ui/AppIcon.vue'
import { usePermissions } from '@/composables/usePermissions'
import { useRequest } from '@/composables/useRequest'
import { workOrderStatusInfo } from '@/config/workOrderStatus'
import { getDashboard } from '@/services/dashboard'
import { FUEL_TYPE_LABELS, READING_ISSUE_LABELS } from '@/types/fuel'
import type { WorkOrderStatus } from '@/types/workOrder'
import { formatDateTime, formatGallons, formatMoney, formatTimeAgo } from '@/utils/format'

const { data: dashboard, error: loadError, run: load } = useRequest(getDashboard)

onMounted(load)

// Despachar es lo que más hace el despachador: está a mano desde el inicio.
const { can } = usePermissions()

interface LinkCard {
  id: string
  label: string
  value: number | string
  unit?: string
  hint: string
  to: RouteLocationRaw
  /** Resalta la tarjeta: algo pide atención. */
  alert?: boolean
}

function ordersIn(status: WorkOrderStatus): RouteLocationRaw {
  return { name: 'work-orders', query: { estado: workOrderStatusInfo(status).slug } }
}

const orderCards = computed<LinkCard[]>(() => {
  if (!dashboard.value?.work_orders) return []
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
  const count = dashboard.value?.low_stock_products ?? null
  if (count === null) return null

  return {
    id: 'low-stock',
    label: 'Repuestos bajo el mínimo',
    value: count,
    hint: count > 0 ? 'Hay que reponerlos.' : 'Todo el inventario está sobre su mínimo.',
    to: { name: 'products', query: { bajo_minimo: '1' } },
    alert: count > 0,
  }
})

function dispatchCount(count: number): string {
  return count === 1 ? '1 despacho' : `${count} despachos`
}

const fuelCards = computed<LinkCard[]>(() => {
  if (!dashboard.value?.fuel) return []
  const { today, this_month } = dashboard.value.fuel
  const { from, to, dispatches, gallons, out_of_range_vehicles, unusual_readings } = this_month
  const period = { desde: from, hasta: to }
  const mine = today.mine

  return [
    {
      id: 'fuel-today',
      label: 'Despachado hoy',
      value: formatGallons(today.gallons),
      unit: 'gal',
      hint:
        mine === null
          ? `En ${dispatchCount(today.dispatches)}.`
          : `En ${dispatchCount(today.dispatches)}; tuyos: ${mine.dispatches}, ${formatGallons(mine.gallons)} gal.`,
      to: { name: 'fuel-dispatches', query: { desde: today.date, hasta: today.date, anulados: '0' } },
    },
    {
      id: 'fuel-month',
      label: 'Despachado este mes',
      value: formatGallons(gallons),
      unit: 'gal',
      hint: `En ${dispatchCount(dispatches)}, sin los anulados.`,
      to: { name: 'fuel-dispatches', query: { ...period, anulados: '0' } },
    },
    {
      id: 'unusual-readings',
      label: 'Lecturas para revisar',
      value: unusual_readings,
      hint:
        unusual_readings > 0
          ? 'Medidor o kilometraje raros este mes.'
          : 'Ningún despacho con lecturas raras este mes.',
      to: { name: 'fuel-dispatches', query: { ...period, revisar: '1' } },
      alert: unusual_readings > 0,
    },
    {
      id: 'out-of-range',
      label: 'Rendimiento fuera de rango',
      value: out_of_range_vehicles,
      hint: out_of_range_vehicles > 0 ? 'Vehículos por revisar este mes.' : 'Ningún vehículo este mes.',
      to: { name: 'fuel-reports', query: { reporte: 'rendimiento', ...period, fuera_de_rango: '1' } },
      alert: out_of_range_vehicles > 0,
    },
  ]
})

const tanks = computed(() => dashboard.value?.fuel?.tanks ?? [])
const lowStockTanks = computed(() => dashboard.value?.fuel?.low_stock_tanks ?? 0)
const recentDispatches = computed(() => dashboard.value?.fuel?.recent_dispatches ?? [])

/** Las lecturas raras de un despacho, en una línea para el título del aviso. */
function issuesText(issues: (keyof typeof READING_ISSUE_LABELS)[]): string {
  return issues.map((issue) => READING_ISSUE_LABELS[issue]).join('. ')
}

/** Aviso si la copia de la flota puede estar desactualizada. */
const syncNotice = computed(() => {
  const sync = dashboard.value?.fuel?.fleet_sync
  switch (sync?.status) {
    case 'failed':
      return `La última sincronización de la flota falló (${formatTimeAgo(sync.last_run_at)}).`
    case 'stale':
      return `La flota lleva más de 3 horas sin sincronizarse: la última fue ${formatTimeAgo(sync.last_run_at)}.`
    case 'never':
      return 'La flota todavía no se ha sincronizado.'
    default:
      return null
  }
})

const delivered = computed(() => dashboard.value?.delivered_this_month ?? null)

/** "2026-12" → "diciembre de 2026". El día 15 evita que la zona horaria cambie el mes. */
const monthLabel = computed(() => {
  if (!delivered.value) return ''
  const [year, month] = delivered.value.month.split('-').map(Number)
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
      <div v-if="can('fuel.dispatch')" class="page-actions">
        <RouterLink :to="{ name: 'fuel-dispatch-create' }" class="btn btn-primary" data-testid="dispatch-button">
          <AppIcon name="fuel" :size="18" />
          Despachar
        </RouterLink>
      </div>
    </header>

    <AppAlert v-if="loadError">
      <p class="mb-2">{{ loadError.message }}</p>
      <button type="button" class="btn btn-sm btn-outline-danger" @click="load">Reintentar</button>
    </AppAlert>

    <p v-else-if="!dashboard" class="empty-state panel mb-0">Cargando el panel…</p>

    <template v-else>
      <AppAlert v-if="syncNotice" variant="warning" class="dashboard-notice" data-testid="fleet-sync-notice">
        {{ syncNotice }}
        {{ ' ' }}
        <RouterLink :to="{ name: 'fleet-sync-runs' }" class="alert-link">Ver sincronizaciones</RouterLink>
      </AppAlert>

      <h2 v-if="orderCards.length" class="dashboard-group">Órdenes en el taller</h2>
      <ul v-if="orderCards.length" class="dashboard-grid" role="list">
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

      <div v-if="delivered || lowStockCard" class="dashboard-columns">
        <div v-if="delivered">
          <h2 class="dashboard-group">Este mes</h2>
          <div class="dashboard-card" data-card="delivered">
            <span class="dashboard-label">Entregadas en {{ monthLabel }}</span>
            <span class="dashboard-value">{{ delivered.count }}</span>
            <span v-if="delivered.total !== null" class="dashboard-hint">
              Suma de sus totales:
              <strong class="text-data">{{ formatMoney(delivered.total) }}</strong>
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

      <template v-if="dashboard.fuel">
        <h2 class="dashboard-group">Combustible</h2>
        <ul class="dashboard-grid dashboard-grid-fuel" role="list">
          <li v-for="card in fuelCards" :key="card.id">
            <RouterLink
              :to="card.to"
              class="dashboard-card is-link"
              :class="{ 'is-alert': card.alert }"
              :data-card="card.id"
            >
              <span class="dashboard-label">{{ card.label }}</span>
              <span class="dashboard-value">
                {{ card.value }}
                <small v-if="card.unit" class="dashboard-unit">{{ card.unit }}</small>
              </span>
              <span class="dashboard-hint">{{ card.hint }}</span>
            </RouterLink>
          </li>
        </ul>

        <div class="dashboard-columns dashboard-columns-last">
          <div class="dashboard-card" data-card="tank-levels">
            <div class="dashboard-card-header">
              <span class="dashboard-label">Nivel de los tanques</span>
              <RouterLink
                v-if="lowStockTanks > 0"
                :to="{ name: 'fuel-tanks', query: { bajo_minimo: '1' } }"
                class="dashboard-flag"
                data-card="low-stock-tanks"
              >
                {{ lowStockTanks === 1 ? '1 bajo el mínimo' : `${lowStockTanks} bajo el mínimo` }}
              </RouterLink>
              <RouterLink v-else :to="{ name: 'fuel-tanks' }" class="dashboard-more">Ver tanques</RouterLink>
            </div>
            <p v-if="tanks.length === 0" class="dashboard-hint mb-0">No hay tanques activos.</p>
            <ul v-else class="dashboard-list" role="list">
              <li v-for="tank in tanks" :key="tank.id" :data-tank="tank.id">
                <div class="dashboard-list-line">
                  <RouterLink :to="{ name: 'fuel-tank-detail', params: { id: tank.id } }" class="dashboard-list-title">
                    {{ tank.name }}
                  </RouterLink>
                  <span class="dashboard-hint">{{ FUEL_TYPE_LABELS[tank.fuel_type] }}</span>
                </div>
                <FuelTankGauge :tank="tank" />
                <span class="dashboard-hint text-data">
                  {{ formatGallons(tank.stock) }} de {{ formatGallons(tank.capacity) }} gal
                  <template v-if="tank.low_stock">· en su mínimo o por debajo</template>
                </span>
              </li>
            </ul>
          </div>

          <div class="dashboard-card" data-card="recent-dispatches">
            <div class="dashboard-card-header">
              <span class="dashboard-label">Últimos despachos</span>
              <RouterLink :to="{ name: 'fuel-dispatches' }" class="dashboard-more">Ver todos</RouterLink>
            </div>
            <p v-if="recentDispatches.length === 0" class="dashboard-hint mb-0">Todavía no hay despachos.</p>
            <ul v-else class="dashboard-list" role="list">
              <li
                v-for="dispatch in recentDispatches"
                :key="dispatch.id"
                :data-dispatch="dispatch.id"
                :class="{ 'is-voided': dispatch.is_voided }"
              >
                <div class="dashboard-list-line">
                  <RouterLink
                    :to="{ name: 'fuel-dispatch-detail', params: { id: dispatch.id } }"
                    class="dashboard-list-title text-data"
                  >
                    {{ dispatch.fleet_vehicle.plate }}
                  </RouterLink>
                  <span class="text-data dashboard-gallons">{{ formatGallons(dispatch.gallons) }} gal</span>
                </div>
                <span class="dashboard-hint">
                  {{ formatDateTime(dispatch.dispatched_at) }} · {{ dispatch.driver.name }} · {{ dispatch.tank.name }}
                </span>
                <span v-if="dispatch.is_voided" class="dashboard-tag is-voided">Anulado</span>
                <span
                  v-else-if="dispatch.reading_issues.length"
                  class="dashboard-tag is-warning"
                  :title="issuesText(dispatch.reading_issues)"
                >
                  Revisar: {{ issuesText(dispatch.reading_issues) }}
                </span>
              </li>
            </ul>
          </div>
        </div>
      </template>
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
  margin-bottom: $space-6;

  // La tarjeta ocupa lo que deja el título, sin salirse de la columna.
  > div {
    display: flex;
    flex-direction: column;
  }

  .dashboard-card {
    flex: 1;
    height: auto;
  }
}

.dashboard-columns-last {
  margin-bottom: 0;
}

// Cuatro tarjetas con galones: el número, un poco más chico que en las órdenes.
.dashboard-grid-fuel .dashboard-value {
  font-size: 1.75rem;
}

.dashboard-card-header {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: $space-3;
  margin-bottom: $space-2;
}

.dashboard-more {
  font-size: 0.875rem;
}

.dashboard-flag {
  padding: 0 $space-2;
  color: $color-warning-text;
  font-size: 0.875rem;
  font-weight: 600;
  background: $color-warning-subtle;
  border: 1px solid $color-warning;
  border-radius: $radius-control;
}

.dashboard-list {
  display: flex;
  flex-direction: column;
  gap: $space-3;
  margin: 0;
  padding: 0;
  list-style: none;

  > li {
    display: flex;
    flex-direction: column;
    gap: $space-1;

    + li {
      padding-top: $space-3;
      border-top: 1px solid $color-line;
    }
  }
}

.dashboard-list-line {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: $space-3;
}

.dashboard-list-title {
  font-weight: 600;
}

.dashboard-gallons {
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}

.dashboard-tag {
  align-self: flex-start;
  font-size: 0.75rem;
  font-weight: 600;

  &.is-voided {
    color: $color-danger;
  }

  &.is-warning {
    color: $color-warning-text;
  }
}

.is-voided .dashboard-gallons {
  color: $color-steel;
  text-decoration: line-through;
}

.dashboard-notice {
  margin-bottom: $space-5;
}

.dashboard-unit {
  font-size: 1rem;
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

  .dashboard-columns-last {
    grid-template-columns: minmax(0, 1fr);
  }
}

@media (max-width: ($breakpoint-phone - 0.02px)) {
  // Las órdenes siguen en dos columnas: los números son cortos y caben.
  .dashboard-grid {
    gap: $space-3;
  }

  // Los galones no caben en media pantalla: una columna.
  .dashboard-columns,
  .dashboard-grid-fuel {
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
