<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import ProductForm from '@/components/inventory/ProductForm.vue'
import StockLevelBadge from '@/components/inventory/StockLevelBadge.vue'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppIcon from '@/components/ui/AppIcon.vue'
import AppModal from '@/components/ui/AppModal.vue'
import AppPagination from '@/components/ui/AppPagination.vue'
import { usePermissions } from '@/composables/usePermissions'
import { useRequest } from '@/composables/useRequest'
import { useSubmit } from '@/composables/useSubmit'
import { useToast } from '@/composables/useToast'
import { createProduct, listProducts } from '@/services/products'
import type { ProductPayload } from '@/types/product'
import { formatMoney, formatQuantity } from '@/utils/format'

const route = useRoute()
const router = useRouter()
const toast = useToast()

// Dar de alta productos pide products.manage; consultar el catálogo, no.
const { can } = usePermissions()

// Página, búsqueda y filtros viven en la URL
// (?buscar=filtro&bajo_minimo=1&desactivados=1&pagina=2) para que "atrás" los conserve.
const { data: products, loading, error: loadError, run: load } = useRequest(listProducts)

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

const lowStockOnly = computed(() => route.query.bajo_minimo === '1')
const includeInactive = computed(() => route.query.desactivados === '1')

const filtered = computed(() => Boolean(currentSearch.value) || lowStockOnly.value)

function reload(): void {
  void load({
    page: currentPage.value,
    search: currentSearch.value,
    lowStock: lowStockOnly.value,
    includeInactive: includeInactive.value,
  })
}

watch([currentPage, currentSearch, lowStockOnly, includeInactive], reload, { immediate: true })

function goToPage(page: number): void {
  router.push({ query: { ...route.query, pagina: page > 1 ? String(page) : undefined } })
}

// Cambiar un filtro vuelve a la primera página.
function setFilter(name: 'bajo_minimo' | 'desactivados', event: Event): void {
  const checked = (event.target as HTMLInputElement).checked
  router.push({ query: { ...route.query, [name]: checked ? '1' : undefined, pagina: undefined } })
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

// Nuevo producto: al guardarlo se abre su detalle, donde se registra su primera entrada.
const formOpen = ref(false)
const { busy: saving, error: saveError, submit: submitSave, reset: resetSave } = useSubmit()

function openCreate(): void {
  resetSave()
  formOpen.value = true
}

async function save(payload: ProductPayload): Promise<void> {
  const created: { id?: number } = {}
  const saved = await submitSave(async () => {
    created.id = (await createProduct(payload)).id
  })

  if (saved && created.id !== undefined) {
    formOpen.value = false
    toast.success('Producto registrado. Registra su primera entrada.')
    await router.push({ name: 'product-detail', params: { id: created.id } })
  }
}
</script>

<template>
  <section aria-labelledby="products-title">
    <header class="page-header">
      <div>
        <h1 id="products-title" class="page-title">Inventario</h1>
        <p class="page-subtitle">Catálogo de repuestos y sus existencias.</p>
      </div>
      <div v-if="can('products.manage')" class="page-actions">
        <button type="button" class="btn btn-primary" @click="openCreate">
          <AppIcon name="plus" :size="18" />
          Nuevo producto
        </button>
      </div>
    </header>

    <div class="panel">
      <div class="panel-header product-filters">
        <form class="product-search" role="search" @submit.prevent="applySearch">
          <label for="product-search-input" class="visually-hidden">
            Buscar producto por código o nombre
          </label>
          <AppIcon name="search" :size="18" class="product-search-icon" />
          <input
            id="product-search-input"
            v-model="searchInput"
            type="search"
            class="form-control"
            placeholder="Buscar por código o nombre"
            :maxlength="SEARCH_MAX_LENGTH"
            autocomplete="off"
            @input="onSearchInput"
          />
        </form>

        <div class="product-toggles">
          <div class="form-check">
            <input
              id="filter-low-stock"
              class="form-check-input"
              type="checkbox"
              :checked="lowStockOnly"
              @change="setFilter('bajo_minimo', $event)"
            />
            <label class="form-check-label" for="filter-low-stock">Solo bajo mínimo</label>
          </div>
          <div class="form-check">
            <input
              id="filter-inactive"
              class="form-check-input"
              type="checkbox"
              :checked="includeInactive"
              @change="setFilter('desactivados', $event)"
            />
            <label class="form-check-label" for="filter-inactive">Incluir desactivados</label>
          </div>
        </div>
      </div>

      <div v-if="loadError" class="panel-body">
        <AppAlert>
          <p class="mb-2">{{ loadError.message }}</p>
          <button type="button" class="btn btn-sm btn-outline-danger" @click="reload">
            Reintentar
          </button>
        </AppAlert>
      </div>

      <p v-else-if="!products" class="empty-state mb-0">Cargando productos…</p>

      <p v-else-if="products.data.length === 0 && filtered" class="empty-state mb-0">
        Ningún producto coincide con la búsqueda o los filtros.
      </p>

      <p v-else-if="products.data.length === 0" class="empty-state mb-0">
        Aún no hay productos activos en el catálogo.
      </p>

      <div v-else class="table-responsive" :class="{ 'is-loading': loading }">
        <table class="table">
          <thead>
            <tr>
              <th scope="col">Código</th>
              <th scope="col">Nombre</th>
              <th scope="col" class="text-end">Existencia</th>
              <th scope="col" class="d-none d-md-table-cell text-end">Mínimo</th>
              <th scope="col" class="d-none d-sm-table-cell text-end">Precio</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="product in products.data"
              :key="product.id"
              :class="{ 'product-inactive': !product.is_active }"
            >
              <td class="text-data text-nowrap">{{ product.code }}</td>
              <td>
                <RouterLink
                  :to="{ name: 'product-detail', params: { id: product.id } }"
                  class="fw-semibold"
                >
                  {{ product.name }}
                </RouterLink>
                <StockLevelBadge :product="product" class="ms-2" />
              </td>
              <td class="text-data text-end text-nowrap">
                {{ formatQuantity(product.stock) }}
                <span class="product-unit">{{ product.unit }}</span>
              </td>
              <td class="d-none d-md-table-cell text-data text-end">
                {{ formatQuantity(product.min_stock) }}
              </td>
              <td class="d-none d-sm-table-cell text-data text-end">
                {{ formatMoney(product.price) }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="products && !loadError" class="panel-footer">
        <AppPagination
          :meta="products.meta"
          items-label="productos"
          :disabled="loading"
          @change="goToPage"
        />
      </div>
    </div>

    <AppModal :open="formOpen" title="Nuevo producto" @close="formOpen = false">
      <ProductForm form-id="product-form" :error="saveError" @submit="save" />
      <template #footer>
        <button type="button" class="btn btn-outline-secondary" @click="formOpen = false">
          Cancelar
        </button>
        <button type="submit" form="product-form" class="btn btn-primary" :disabled="saving">
          {{ saving ? 'Guardando…' : 'Guardar' }}
        </button>
      </template>
    </AppModal>
  </section>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.is-loading {
  opacity: 0.6;
  transition: opacity $transition-fast;
}

.product-filters {
  flex-wrap: wrap;
  gap: $space-3 $space-5;
}

.product-search {
  position: relative;
  width: 100%;
  max-width: 360px;

  .form-control {
    padding-left: 2.25rem;
  }
}

.product-search-icon {
  position: absolute;
  top: 50%;
  left: $space-3;
  color: $color-steel;
  pointer-events: none;
  transform: translateY(-50%);
}

.product-toggles {
  display: flex;
  flex-wrap: wrap;
  gap: $space-2 $space-5;
}

.product-unit {
  color: $color-steel;
  font-family: $font-body;
  font-size: 0.875rem;
}

// Un producto desactivado sigue en la lista si se pide, pero atenuado.
.product-inactive td {
  color: $color-steel;
}
</style>
