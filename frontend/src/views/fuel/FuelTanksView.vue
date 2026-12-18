<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import FuelTankForm from '@/components/fuel/FuelTankForm.vue'
import FuelTankGauge from '@/components/fuel/FuelTankGauge.vue'
import StockLevelBadge from '@/components/inventory/StockLevelBadge.vue'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppIcon from '@/components/ui/AppIcon.vue'
import AppModal from '@/components/ui/AppModal.vue'
import AppPagination from '@/components/ui/AppPagination.vue'
import { usePermissions } from '@/composables/usePermissions'
import { useRequest } from '@/composables/useRequest'
import { useSubmit } from '@/composables/useSubmit'
import { useToast } from '@/composables/useToast'
import { createFuelTank, listFuelTanks } from '@/services/fuel'
import { FUEL_TYPE_LABELS, type FuelTankPayload, type FuelType } from '@/types/fuel'
import { formatFuelMoney, formatGallons } from '@/utils/format'

const route = useRoute()
const router = useRouter()
const toast = useToast()

// Crear tanques pide fuel.manage; consultarlos, no.
const { can } = usePermissions()

// Página y filtros viven en la URL
// (?combustible=diesel&bajo_minimo=1&desactivados=1&pagina=2) para que "atrás" los conserve.
const { data: tanks, loading, error: loadError, run: load } = useRequest(listFuelTanks)

const FUEL_TYPES = Object.entries(FUEL_TYPE_LABELS) as [FuelType, string][]

const currentPage = computed(() => {
  const page = Number(route.query.pagina)
  return Number.isInteger(page) && page > 1 ? page : 1
})

const currentFuelType = computed<FuelType | null>(() => {
  const value = route.query.combustible
  return typeof value === 'string' && value in FUEL_TYPE_LABELS ? (value as FuelType) : null
})

const includeInactive = computed(() => route.query.desactivados === '1')
const onlyLowStock = computed(() => route.query.bajo_minimo === '1')

function reload(): void {
  void load({
    page: currentPage.value,
    fuelType: currentFuelType.value,
    includeInactive: includeInactive.value,
    lowStock: onlyLowStock.value,
  })
}

watch([currentPage, currentFuelType, includeInactive, onlyLowStock], reload, { immediate: true })

function goToPage(page: number): void {
  router.push({ query: { ...route.query, pagina: page > 1 ? String(page) : undefined } })
}

// Cambiar un filtro vuelve a la primera página.
function setFuelType(event: Event): void {
  const value = (event.target as HTMLSelectElement).value
  router.push({ query: { ...route.query, combustible: value || undefined, pagina: undefined } })
}

function setFlag(name: 'bajo_minimo' | 'desactivados', event: Event): void {
  const checked = (event.target as HTMLInputElement).checked
  router.push({ query: { ...route.query, [name]: checked ? '1' : undefined, pagina: undefined } })
}

// Nuevo tanque: al guardarlo se abre su detalle, donde se registra su primera entrada.
const formOpen = ref(false)
const { busy: saving, error: saveError, submit, reset } = useSubmit()

function openCreate(): void {
  reset()
  formOpen.value = true
}

async function save(payload: FuelTankPayload): Promise<void> {
  const created: { id?: number } = {}
  const saved = await submit(async () => {
    created.id = (await createFuelTank(payload)).id
  })

  if (saved && created.id !== undefined) {
    formOpen.value = false
    toast.success('Tanque registrado. Registra su primera entrada.')
    await router.push({ name: 'fuel-tank-detail', params: { id: created.id } })
  }
}
</script>

<template>
  <div class="panel">
    <div class="panel-header">
      <div class="tank-filters">
        <label for="tank-fuel-filter" class="visually-hidden">Combustible</label>
        <select
          id="tank-fuel-filter"
          class="form-select form-select-sm tank-fuel-filter"
          :value="currentFuelType ?? ''"
          @change="setFuelType"
        >
          <option value="">Todo combustible</option>
          <option v-for="[value, label] in FUEL_TYPES" :key="value" :value="value">{{ label }}</option>
        </select>
        <div class="form-check">
          <input
            id="tank-filter-low"
            class="form-check-input"
            type="checkbox"
            :checked="onlyLowStock"
            @change="setFlag('bajo_minimo', $event)"
          />
          <label class="form-check-label" for="tank-filter-low">Solo bajo mínimo</label>
        </div>
        <div class="form-check">
          <input
            id="tank-filter-inactive"
            class="form-check-input"
            type="checkbox"
            :checked="includeInactive"
            @change="setFlag('desactivados', $event)"
          />
          <label class="form-check-label" for="tank-filter-inactive">Incluir desactivados</label>
        </div>
      </div>
      <button v-if="can('fuel.manage')" type="button" class="btn btn-sm btn-primary" @click="openCreate">
        <AppIcon name="plus" :size="16" />
        Nuevo tanque
      </button>
    </div>

    <div v-if="loadError" class="panel-body">
      <AppAlert>
        <p class="mb-2">{{ loadError.message }}</p>
        <button type="button" class="btn btn-sm btn-outline-danger" @click="reload">Reintentar</button>
      </AppAlert>
    </div>

    <p v-else-if="!tanks" class="empty-state mb-0">Cargando tanques…</p>

    <p v-else-if="tanks.data.length === 0 && (currentFuelType || onlyLowStock)" class="empty-state mb-0">
      Ningún tanque coincide con los filtros.
    </p>

    <p v-else-if="tanks.data.length === 0" class="empty-state mb-0">Aún no hay tanques activos.</p>

    <ul v-else class="tank-grid panel-body" :class="{ 'is-loading': loading }">
      <li
        v-for="tank in tanks.data"
        :key="tank.id"
        class="tank-card"
        :class="{ 'tank-low': tank.is_active && tank.low_stock, 'tank-inactive': !tank.is_active }"
      >
        <div class="tank-heading">
          <div>
            <h2 class="tank-name">
              <RouterLink :to="{ name: 'fuel-tank-detail', params: { id: tank.id } }">{{ tank.name }}</RouterLink>
            </h2>
            <p class="tank-fuel mb-0">{{ tank.fuel_type_label }}</p>
          </div>
          <StockLevelBadge :product="tank" />
        </div>

        <p class="tank-stock mb-0">
          <span class="text-data">{{ formatGallons(tank.stock) }}</span> gal
        </p>
        <FuelTankGauge :tank="tank" />

        <dl class="tank-data">
          <div>
            <dt>Capacidad</dt>
            <dd class="text-data">{{ formatGallons(tank.capacity) }} gal</dd>
          </div>
          <div>
            <dt>Mínimo</dt>
            <dd class="text-data">{{ formatGallons(tank.min_stock) }} gal</dd>
          </div>
          <div v-if="tank.average_cost !== null">
            <dt>Costo promedio</dt>
            <dd class="text-data">{{ formatFuelMoney(tank.average_cost) }}</dd>
          </div>
        </dl>
      </li>
    </ul>

    <div v-if="tanks && !loadError" class="panel-footer">
      <AppPagination :meta="tanks.meta" items-label="tanques" :disabled="loading" @change="goToPage" />
    </div>

    <AppModal :open="formOpen" title="Nuevo tanque" @close="formOpen = false">
      <FuelTankForm form-id="tank-create-form" :error="saveError" @submit="save" />
      <template #footer>
        <button type="button" class="btn btn-outline-secondary" @click="formOpen = false">Cancelar</button>
        <button type="submit" form="tank-create-form" class="btn btn-primary" :disabled="saving">
          {{ saving ? 'Guardando…' : 'Guardar' }}
        </button>
      </template>
    </AppModal>
  </div>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.is-loading {
  opacity: 0.6;
  transition: opacity $transition-fast;
}

.tank-filters {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: $space-2 $space-5;
}

.tank-fuel-filter {
  width: auto;
}

.tank-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 290px), 1fr));
  gap: $space-4;
  margin: 0;
  list-style: none;
}

.tank-card {
  display: flex;
  flex-direction: column;
  gap: $space-3;
  padding: $space-4;
  border: 1px solid $color-line;
  border-radius: $radius-panel;
}

.tank-low {
  border-color: $color-warning;
  background: $color-warning-subtle;
}

.tank-inactive {
  color: $color-steel;
}

.tank-heading {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: $space-3;
}

.tank-name {
  margin: 0;
  font-size: 1.125rem;
  overflow-wrap: anywhere;
}

.tank-fuel {
  color: $color-steel;
  font-size: 0.875rem;
}

.tank-stock {
  font-size: 1.5rem;
  font-weight: 600;
}

.tank-data {
  margin: 0;

  > div {
    display: flex;
    justify-content: space-between;
    gap: $space-3;
  }

  dt {
    color: $color-steel;
    font-weight: 400;
  }

  dd {
    margin: 0;
  }
}
</style>
