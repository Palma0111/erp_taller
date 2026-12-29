<script setup lang="ts">
import { computed, inject, onBeforeUnmount, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import FleetStateBadge from '@/components/fleet/FleetStateBadge.vue'
import { FLEET_SYNC_VERSION } from '@/components/fleet/fleetSync'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppIcon from '@/components/ui/AppIcon.vue'
import AppPagination from '@/components/ui/AppPagination.vue'
import { useRequest } from '@/composables/useRequest'
import { listFleetVehicles } from '@/services/fuel'
import { FUEL_TYPE_LABELS, type FuelType } from '@/types/fuel'
import { formatGallons, orDash } from '@/utils/format'

const route = useRoute()
const router = useRouter()

// Página, búsqueda y filtros viven en la URL
// (?buscar=p512&combustible=diesel&inactivos=1&pagina=2) para que "atrás" los conserve.
const { data: vehicles, loading, error: loadError, run: load } = useRequest(listFleetVehicles)

const SEARCH_DELAY_MS = 300
const SEARCH_MAX_LENGTH = 100
const FUEL_TYPES = Object.entries(FUEL_TYPE_LABELS) as [FuelType, string][]

const currentPage = computed(() => {
  const page = Number(route.query.pagina)
  return Number.isInteger(page) && page > 1 ? page : 1
})

const currentSearch = computed(() => {
  const search = route.query.buscar
  return typeof search === 'string' ? search.trim() : ''
})

const currentFuelType = computed<FuelType | null>(() => {
  const value = route.query.combustible
  return typeof value === 'string' && value in FUEL_TYPE_LABELS ? (value as FuelType) : null
})

const includeInactive = computed(() => route.query.inactivos === '1')
const filtered = computed(() => Boolean(currentSearch.value) || currentFuelType.value !== null)

function reload(): void {
  void load({
    page: currentPage.value,
    search: currentSearch.value,
    fuelType: currentFuelType.value,
    includeInactive: includeInactive.value,
  })
}

watch([currentPage, currentSearch, currentFuelType, includeInactive], reload, { immediate: true })

// Después de «Sincronizar ahora», la lista se recarga en la página en que estaba.
watch(inject(FLEET_SYNC_VERSION, ref(0)), reload)

function goToPage(page: number): void {
  router.push({ query: { ...route.query, pagina: page > 1 ? String(page) : undefined } })
}

// Cambiar un filtro vuelve a la primera página.
function setFuelType(event: Event): void {
  const value = (event.target as HTMLSelectElement).value
  router.push({ query: { ...route.query, combustible: value || undefined, pagina: undefined } })
}

function setIncludeInactive(event: Event): void {
  const checked = (event.target as HTMLInputElement).checked
  router.push({ query: { ...route.query, inactivos: checked ? '1' : undefined, pagina: undefined } })
}

// Búsqueda: espera a que se deje de escribir y reemplaza la entrada del historial.
const searchInput = ref(currentSearch.value)
let searchTimer: ReturnType<typeof setTimeout> | undefined

function applySearch(): void {
  clearTimeout(searchTimer)
  const term = searchInput.value.trim()
  if (term === currentSearch.value) return
  router.replace({ query: { ...route.query, buscar: term || undefined, pagina: undefined } })
}

function onSearchInput(): void {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(applySearch, SEARCH_DELAY_MS)
}

watch(currentSearch, (search) => {
  if (search !== searchInput.value.trim()) searchInput.value = search
})

onBeforeUnmount(() => clearTimeout(searchTimer))

function vehicleName(vehicle: { brand: string | null; model: string | null; year: number | null }): string {
  return orDash([vehicle.brand, vehicle.model, vehicle.year].filter(Boolean).join(' '))
}
</script>

<template>
  <div class="panel">
    <div class="panel-header fleet-filters">
      <form class="fleet-search" role="search" @submit.prevent="applySearch">
        <label for="fleet-search-input" class="visually-hidden">
          Buscar vehículo por placa, marca, modelo o conductor
        </label>
        <AppIcon name="search" :size="18" class="fleet-search-icon" />
        <input
          id="fleet-search-input"
          v-model="searchInput"
          type="search"
          class="form-control"
          placeholder="Placa, marca, modelo o conductor"
          :maxlength="SEARCH_MAX_LENGTH"
          autocomplete="off"
          @input="onSearchInput"
        />
      </form>

      <div class="fleet-toggles">
        <label for="fleet-fuel-filter" class="visually-hidden">Combustible</label>
        <select
          id="fleet-fuel-filter"
          class="form-select form-select-sm fleet-fuel-filter"
          :value="currentFuelType ?? ''"
          @change="setFuelType"
        >
          <option value="">Todo combustible</option>
          <option v-for="[value, label] in FUEL_TYPES" :key="value" :value="value">{{ label }}</option>
        </select>
        <div class="form-check">
          <input
            id="fleet-filter-inactive"
            class="form-check-input"
            type="checkbox"
            :checked="includeInactive"
            @change="setIncludeInactive"
          />
          <label class="form-check-label" for="fleet-filter-inactive">Incluir inactivos</label>
        </div>
      </div>
    </div>

    <div v-if="loadError" class="panel-body">
      <AppAlert>
        <p class="mb-2">{{ loadError.message }}</p>
        <button type="button" class="btn btn-sm btn-outline-danger" @click="reload">Reintentar</button>
      </AppAlert>
    </div>

    <p v-else-if="!vehicles" class="empty-state mb-0">Cargando flota…</p>

    <p v-else-if="vehicles.data.length === 0 && filtered" class="empty-state mb-0">
      Ningún vehículo coincide con la búsqueda o los filtros.
    </p>

    <p v-else-if="vehicles.data.length === 0" class="empty-state mb-0">
      Aún no hay vehículos activos en la flota. Llegan con la sincronización.
    </p>

    <div v-else class="table-responsive" :class="{ 'is-loading': loading }">
      <table class="table">
        <thead>
          <tr>
            <th scope="col">Placa</th>
            <th scope="col" class="d-none d-sm-table-cell">Vehículo</th>
            <th scope="col">Combustible</th>
            <th scope="col" class="d-none d-md-table-cell">Conductor</th>
            <th scope="col" class="d-none d-lg-table-cell text-end">Tanque</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="vehicle in vehicles.data" :key="vehicle.id" :class="{ 'fleet-inactive': !vehicle.is_active }">
            <td class="text-nowrap">
              <RouterLink
                :to="{ name: 'fleet-vehicle-detail', params: { id: vehicle.id } }"
                class="fw-semibold text-data"
              >
                {{ vehicle.plate }}
              </RouterLink>
              <FleetStateBadge :active="vehicle.is_active" class="ms-2" />
            </td>
            <td class="d-none d-sm-table-cell">{{ vehicleName(vehicle) }}</td>
            <td>{{ vehicle.fuel_type_label }}</td>
            <td class="d-none d-md-table-cell">
              {{ orDash(vehicle.driver?.name) }}
              <FleetStateBadge v-if="vehicle.driver" :active="vehicle.driver.is_active" class="ms-1" />
            </td>
            <td class="d-none d-lg-table-cell text-data text-end text-nowrap">
              {{ vehicle.tank_capacity === null ? '—' : `${formatGallons(vehicle.tank_capacity)} gal` }}
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <p v-if="includeInactive && vehicles && vehicles.data.some((v) => !v.is_active)" class="fleet-note">
      Los vehículos inactivos ya no vienen activos del proveedor de la flota: no reciben despachos. Vuelven a
      estar activos si el proveedor los envía activos en una sincronización.
    </p>

    <div v-if="vehicles && !loadError" class="panel-footer">
      <AppPagination :meta="vehicles.meta" items-label="vehículos" :disabled="loading" @change="goToPage" />
    </div>
  </div>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.is-loading {
  opacity: 0.6;
  transition: opacity $transition-fast;
}

.fleet-filters {
  flex-wrap: wrap;
  gap: $space-3 $space-5;
}

.fleet-search {
  position: relative;
  width: 100%;
  max-width: 360px;

  .form-control {
    padding-left: 2.25rem;
  }
}

.fleet-search-icon {
  position: absolute;
  top: 50%;
  left: $space-3;
  color: $color-steel;
  pointer-events: none;
  transform: translateY(-50%);
}

.fleet-toggles {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: $space-2 $space-5;
}

.fleet-fuel-filter {
  width: auto;
}

.fleet-inactive td {
  color: $color-steel;
}

.fleet-note {
  margin: 0;
  padding: $space-3 $space-4;
  border-top: 1px solid $color-line;
  color: $color-steel;
  font-size: 0.875rem;
}
</style>
