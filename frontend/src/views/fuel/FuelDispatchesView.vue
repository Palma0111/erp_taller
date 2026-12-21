<script setup lang="ts">
import { computed, shallowRef, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppPagination from '@/components/ui/AppPagination.vue'
import SearchPicker from '@/components/ui/SearchPicker.vue'
import { useRequest } from '@/composables/useRequest'
import { listDrivers, listFleetVehicles, listFuelDispatches, listFuelTanks } from '@/services/fuel'
import { READING_ISSUE_LABELS, type FuelReadingIssue } from '@/types/fuel'
import { formatDateTime, formatFuelMoney, formatGallons, formatQuantity } from '@/utils/format'

/**
 * Despachos con sus filtros en la URL
 * (?desde=2026-12-01&hasta=2026-12-15&vehiculo=3&conductor=2&tanque=1&anulados=0&revisar=1&pagina=2).
 * revisar=1: solo los vigentes con lecturas para revisar.
 */
const route = useRoute()
const router = useRouter()

const { data: dispatches, loading, error: loadError, run: load } = useRequest(listFuelDispatches)
// Sin permiso para ver costos, la API los manda en null.
const showCosts = computed(() => dispatches.value?.data.some((dispatch) => dispatch.total !== null) ?? false)
const { data: tanks, run: loadTanks } = useRequest(listFuelTanks)

// Para el filtro: también los desactivados, que pueden tener despachos.
void loadTanks({ includeInactive: true, perPage: 100 })

const DATE_PATTERN = /^\d{4}-\d{2}-\d{2}$/

function queryId(name: string): number | null {
  const id = Number(route.query[name])
  return Number.isInteger(id) && id > 0 ? id : null
}

function queryDate(name: string): string | null {
  const value = route.query[name]
  return typeof value === 'string' && DATE_PATTERN.test(value) ? value : null
}

const filters = computed(() => ({
  page: queryId('pagina') ?? 1,
  from: queryDate('desde'),
  to: queryDate('hasta'),
  fleetVehicleId: queryId('vehiculo'),
  driverId: queryId('conductor'),
  tankId: queryId('tanque'),
  voided: route.query.anulados === '1' ? true : route.query.anulados === '0' ? false : null,
  unusualReadings: route.query.revisar === '1',
}))

const filtered = computed(() => {
  // voided en false también filtra: son solo los vigentes.
  const { page: _page, unusualReadings, ...rest } = filters.value
  return unusualReadings || Object.values(rest).some((value) => value !== null)
})

function reload(): void {
  void load(filters.value)
}

watch(() => JSON.stringify(filters.value), reload, { immediate: true })

const loadMessage = computed(() => {
  const errors = loadError.value?.fieldErrors() ?? {}
  return errors.to ?? errors.from ?? loadError.value?.message
})

// Cambiar un filtro vuelve a la primera página.
type Filter = 'desde' | 'hasta' | 'vehiculo' | 'conductor' | 'tanque' | 'anulados' | 'revisar'

function setFilter(name: Filter, value: string | number | null | undefined): void {
  router.push({ query: { ...route.query, [name]: value ? String(value) : undefined, pagina: undefined } })
}

function onFilterChange(name: Filter, event: Event): void {
  setFilter(name, (event.target as HTMLInputElement | HTMLSelectElement).value)
}

function goToPage(page: number): void {
  router.push({ query: { ...route.query, pagina: page > 1 ? String(page) : undefined } })
}

/**
 * La URL solo trae el id. El nombre sale de lo que se eligió en el buscador o,
 * al abrir un enlace, de los despachos que llegaron.
 */
interface Option {
  id: number
  name: string
}
const pickedVehicle = shallowRef<Option | null>(null)
const pickedDriver = shallowRef<Option | null>(null)

const vehicleFilter = computed<Option | null>(() => {
  const id = filters.value.fleetVehicleId
  if (id === null) return null
  if (pickedVehicle.value?.id === id) return pickedVehicle.value
  const match = dispatches.value?.data.find((dispatch) => dispatch.fleet_vehicle.id === id)
  return { id, name: match?.fleet_vehicle.plate ?? `Vehículo n.º ${id}` }
})

const driverFilter = computed<Option | null>(() => {
  const id = filters.value.driverId
  if (id === null) return null
  if (pickedDriver.value?.id === id) return pickedDriver.value
  const match = dispatches.value?.data.find((dispatch) => dispatch.driver.id === id)
  return { id, name: match?.driver.name ?? `Conductor n.º ${id}` }
})

function chooseVehicle(option: Option | null): void {
  pickedVehicle.value = option
  setFilter('vehiculo', option?.id)
}

function chooseDriver(option: Option | null): void {
  pickedDriver.value = option
  setFilter('conductor', option?.id)
}

async function searchVehicles(search: string): Promise<Option[]> {
  const { data } = await listFleetVehicles({ search, includeInactive: true })
  return data.map(({ id, plate }) => ({ id, name: plate }))
}

async function searchDrivers(search: string): Promise<Option[]> {
  const { data } = await listDrivers({ search, includeInactive: true })
  return data.map(({ id, name }) => ({ id, name }))
}

const optionName = (option: Option) => option.name

function issuesText(issues: FuelReadingIssue[]): string {
  return issues.map((issue) => READING_ISSUE_LABELS[issue]).join('. ')
}
</script>

<template>
  <div class="panel">
    <div class="panel-header dispatch-filters">
      <div>
        <label for="dispatch-from" class="filter-label">Desde</label>
        <input
          id="dispatch-from"
          type="date"
          class="form-control form-control-sm"
          :value="filters.from ?? ''"
          @change="onFilterChange('desde', $event)"
        />
      </div>
      <div>
        <label for="dispatch-to" class="filter-label">Hasta</label>
        <input
          id="dispatch-to"
          type="date"
          class="form-control form-control-sm"
          :value="filters.to ?? ''"
          @change="onFilterChange('hasta', $event)"
        />
      </div>
      <div>
        <label for="dispatch-vehicle" class="filter-label">Vehículo</label>
        <SearchPicker
          input-id="dispatch-vehicle"
          :model-value="vehicleFilter"
          :search="searchVehicles"
          :label="optionName"
          placeholder="Todos"
          @update:model-value="chooseVehicle"
        />
      </div>
      <div>
        <label for="dispatch-driver" class="filter-label">Conductor</label>
        <SearchPicker
          input-id="dispatch-driver"
          :model-value="driverFilter"
          :search="searchDrivers"
          :label="optionName"
          placeholder="Todos"
          @update:model-value="chooseDriver"
        />
      </div>
      <div>
        <label for="dispatch-tank" class="filter-label">Tanque</label>
        <select
          id="dispatch-tank"
          class="form-select form-select-sm"
          :value="filters.tankId ?? ''"
          @change="onFilterChange('tanque', $event)"
        >
          <option value="">Todos</option>
          <option v-for="tank in tanks?.data ?? []" :key="tank.id" :value="tank.id">{{ tank.name }}</option>
        </select>
      </div>
      <div>
        <label for="dispatch-voided" class="filter-label">Anulados</label>
        <select
          id="dispatch-voided"
          class="form-select form-select-sm"
          :value="filters.voided === null ? '' : filters.voided ? '1' : '0'"
          @change="onFilterChange('anulados', $event)"
        >
          <option value="">Incluidos</option>
          <option value="0">Sin anulados</option>
          <option value="1">Solo anulados</option>
        </select>
      </div>
      <div>
        <label for="dispatch-readings" class="filter-label">Lecturas</label>
        <select
          id="dispatch-readings"
          class="form-select form-select-sm"
          :value="filters.unusualReadings ? '1' : ''"
          @change="onFilterChange('revisar', $event)"
        >
          <option value="">Todas</option>
          <option value="1">Para revisar</option>
        </select>
      </div>
    </div>

    <div v-if="loadError" class="panel-body">
      <AppAlert>
        <p class="mb-2">{{ loadMessage }}</p>
        <button type="button" class="btn btn-sm btn-outline-danger" @click="reload">Reintentar</button>
      </AppAlert>
    </div>

    <p v-else-if="!dispatches" class="empty-state mb-0">Cargando despachos…</p>

    <p v-else-if="dispatches.data.length === 0" class="empty-state mb-0">
      {{ filtered ? 'Ningún despacho coincide con los filtros.' : 'Todavía no hay despachos.' }}
    </p>

    <div v-else class="table-responsive" :class="{ 'is-loading': loading }">
      <table class="table">
        <thead>
          <tr>
            <th scope="col">Fecha</th>
            <th scope="col">Vehículo</th>
            <th scope="col" class="d-none d-lg-table-cell">Conductor</th>
            <th scope="col" class="d-none d-xl-table-cell">Tanque</th>
            <th scope="col" class="text-end">Galones</th>
            <th v-if="showCosts" scope="col" class="d-none d-sm-table-cell text-end">Total</th>
            <th scope="col" class="d-none d-xl-table-cell text-end">km/gal</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="dispatch in dispatches.data"
            :key="dispatch.id"
            :class="{ 'dispatch-voided': dispatch.is_voided }"
          >
            <td>
              <RouterLink
                :to="{ name: 'fuel-dispatch-detail', params: { id: dispatch.id } }"
                class="text-data dispatch-value"
              >
                {{ formatDateTime(dispatch.dispatched_at) }}
              </RouterLink>
              <span v-if="dispatch.is_voided" class="dispatch-voided-label">Anulado</span>
              <span
                v-else-if="dispatch.reading_issues.length"
                class="dispatch-issues-label"
                :title="issuesText(dispatch.reading_issues)"
                data-testid="reading-issues"
              >
                Revisar: {{ issuesText(dispatch.reading_issues) }}
              </span>
            </td>
            <td class="text-data text-nowrap">{{ dispatch.fleet_vehicle.plate }}</td>
            <td class="d-none d-lg-table-cell">{{ dispatch.driver.name }}</td>
            <td class="d-none d-xl-table-cell">{{ dispatch.tank.name }}</td>
            <td class="text-data text-end text-nowrap dispatch-value">{{ formatGallons(dispatch.gallons) }}</td>
            <td
              v-if="dispatch.total !== null"
              class="d-none d-sm-table-cell text-data text-end text-nowrap dispatch-value"
            >
              {{ formatFuelMoney(dispatch.total) }}
            </td>
            <td class="d-none d-xl-table-cell text-data text-end">
              {{ dispatch.km_per_gallon === null ? '—' : formatQuantity(dispatch.km_per_gallon) }}
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="dispatches && !loadError" class="panel-footer">
      <AppPagination :meta="dispatches.meta" items-label="despachos" :disabled="loading" @change="goToPage" />
    </div>
  </div>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.is-loading {
  opacity: 0.6;
  transition: opacity $transition-fast;
}

.dispatch-filters {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(135px, 1fr));
  align-items: end;

  // Los buscadores, del mismo alto que los demás filtros.
  :deep(.picker .form-control) {
    min-height: 0;
    padding: 0.25rem 0.5rem;
    font-size: 0.875rem;
  }
}

.filter-label {
  margin-bottom: $space-1;
  color: $color-steel;
  font-size: 0.8125rem;
}

.dispatch-voided {
  td {
    color: $color-steel;
  }

  .dispatch-value {
    text-decoration: line-through;
  }
}

.dispatch-issues-label {
  display: block;
  color: $color-warning-text;
  font-size: 0.75rem;
  font-weight: 600;
}

.dispatch-voided-label {
  display: block;
  color: $color-danger;
  font-size: 0.75rem;
  font-weight: 600;
}
</style>
