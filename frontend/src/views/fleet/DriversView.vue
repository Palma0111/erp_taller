<script setup lang="ts">
import { computed, inject, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import FleetStateBadge from '@/components/fleet/FleetStateBadge.vue'
import { FLEET_SYNC_VERSION } from '@/components/fleet/fleetSync'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppIcon from '@/components/ui/AppIcon.vue'
import AppPagination from '@/components/ui/AppPagination.vue'
import { useRequest } from '@/composables/useRequest'
import { listDrivers } from '@/services/fuel'
import { orDash } from '@/utils/format'

const route = useRoute()
const router = useRouter()

// Página, búsqueda y filtro viven en la URL (?buscar=maria&inactivos=1&pagina=2).
const { data: drivers, loading, error: loadError, run: load } = useRequest(listDrivers)

const SEARCH_DELAY_MS = 300
const SEARCH_MAX_LENGTH = 100

const currentPage = computed(() => {
  const page = Number(route.query.pagina)
  return Number.isInteger(page) && page > 1 ? page : 1
})

const currentSearch = computed(() => {
  const search = route.query.buscar
  return typeof search === 'string' ? search.trim() : ''
})

const includeInactive = computed(() => route.query.inactivos === '1')

function reload(): void {
  void load({ page: currentPage.value, search: currentSearch.value, includeInactive: includeInactive.value })
}

watch([currentPage, currentSearch, includeInactive], reload, { immediate: true })
watch(inject(FLEET_SYNC_VERSION, ref(0)), reload)

function goToPage(page: number): void {
  router.push({ query: { ...route.query, pagina: page > 1 ? String(page) : undefined } })
}

function setIncludeInactive(event: Event): void {
  const checked = (event.target as HTMLInputElement).checked
  router.push({ query: { ...route.query, inactivos: checked ? '1' : undefined, pagina: undefined } })
}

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
</script>

<template>
  <div class="panel">
    <div class="panel-header driver-filters">
      <form class="driver-search" role="search" @submit.prevent="applySearch">
        <label for="driver-search-input" class="visually-hidden">Buscar conductor por nombre o licencia</label>
        <AppIcon name="search" :size="18" class="driver-search-icon" />
        <input
          id="driver-search-input"
          v-model="searchInput"
          type="search"
          class="form-control"
          placeholder="Buscar por nombre o licencia"
          :maxlength="SEARCH_MAX_LENGTH"
          autocomplete="off"
          @input="onSearchInput"
        />
      </form>

      <div class="form-check">
        <input
          id="driver-filter-inactive"
          class="form-check-input"
          type="checkbox"
          :checked="includeInactive"
          @change="setIncludeInactive"
        />
        <label class="form-check-label" for="driver-filter-inactive">Incluir inactivos</label>
      </div>
    </div>

    <div v-if="loadError" class="panel-body">
      <AppAlert>
        <p class="mb-2">{{ loadError.message }}</p>
        <button type="button" class="btn btn-sm btn-outline-danger" @click="reload">Reintentar</button>
      </AppAlert>
    </div>

    <p v-else-if="!drivers" class="empty-state mb-0">Cargando conductores…</p>

    <p v-else-if="drivers.data.length === 0 && currentSearch" class="empty-state mb-0">
      Ningún conductor coincide con la búsqueda.
    </p>

    <p v-else-if="drivers.data.length === 0" class="empty-state mb-0">
      Aún no hay conductores activos. Llegan con la sincronización.
    </p>

    <div v-else class="table-responsive" :class="{ 'is-loading': loading }">
      <table class="table">
        <thead>
          <tr>
            <th scope="col">Nombre</th>
            <th scope="col">Licencia</th>
            <th scope="col" class="d-none d-md-table-cell">Identificador del proveedor</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="driver in drivers.data" :key="driver.id" :class="{ 'driver-inactive': !driver.is_active }">
            <td>
              <span class="fw-semibold">{{ driver.name }}</span>
              <FleetStateBadge :active="driver.is_active" class="ms-2" />
            </td>
            <td class="text-data text-nowrap">{{ orDash(driver.license_number) }}</td>
            <td class="d-none d-md-table-cell text-data">{{ driver.external_id }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <p v-if="includeInactive && drivers && drivers.data.some((d) => !d.is_active)" class="driver-note">
      Los conductores inactivos ya no vienen activos del proveedor de la flota: no se les puede asignar un
      despacho. Vuelven a estar activos si el proveedor los envía activos en una sincronización.
    </p>

    <div v-if="drivers && !loadError" class="panel-footer">
      <AppPagination :meta="drivers.meta" items-label="conductores" :disabled="loading" @change="goToPage" />
    </div>
  </div>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.is-loading {
  opacity: 0.6;
  transition: opacity $transition-fast;
}

.driver-filters {
  flex-wrap: wrap;
  gap: $space-3 $space-5;
}

.driver-search {
  position: relative;
  width: 100%;
  max-width: 360px;

  .form-control {
    padding-left: 2.25rem;
  }
}

.driver-search-icon {
  position: absolute;
  top: 50%;
  left: $space-3;
  color: $color-steel;
  pointer-events: none;
  transform: translateY(-50%);
}

.driver-inactive td {
  color: $color-steel;
}

.driver-note {
  margin: 0;
  padding: $space-3 $space-4;
  border-top: 1px solid $color-line;
  color: $color-steel;
  font-size: 0.875rem;
}
</style>
