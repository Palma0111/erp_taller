<script setup lang="ts">
import { computed, onBeforeUnmount, ref, shallowRef, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import ClientForm from '@/components/clients/ClientForm.vue'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppIcon from '@/components/ui/AppIcon.vue'
import AppModal from '@/components/ui/AppModal.vue'
import AppPagination from '@/components/ui/AppPagination.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import { usePermissions } from '@/composables/usePermissions'
import { useRequest } from '@/composables/useRequest'
import { useSubmit } from '@/composables/useSubmit'
import { useToast } from '@/composables/useToast'
import { createClient, deleteClient, listClients, updateClient } from '@/services/clients'
import type { Client, ClientPayload } from '@/types/client'

const route = useRoute()
const router = useRouter()
const toast = useToast()

// Crear, editar y eliminar clientes pide clients.manage; ver, no.
const { can } = usePermissions()

// Listado: página y búsqueda viven en la URL (?pagina=2&buscar=ana)
// para que "atrás" las conserve.
const { data: clients, loading, error: loadError, run: load } = useRequest(listClients)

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

function goToPage(page: number): void {
  router.push({ query: { ...route.query, pagina: page > 1 ? String(page) : undefined } })
}

async function reload(): Promise<void> {
  const result = await load(currentPage.value, currentSearch.value)
  // Si se borró el último cliente de la última página, se retrocede.
  if (result && result.data.length === 0 && result.meta.current_page > 1) {
    goToPage(result.meta.last_page)
  }
}

watch([currentPage, currentSearch], reload, { immediate: true })

// Búsqueda: espera a que se deje de escribir. Reemplaza la entrada del
// historial para que cada tecla no sea un paso de "atrás".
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

// Atrás y adelante también cambian la búsqueda: el campo la sigue.
watch(currentSearch, (search) => {
  if (search !== searchInput.value.trim()) searchInput.value = search
})

onBeforeUnmount(() => clearTimeout(searchTimer))

// Crear y editar
const formOpen = ref(false)
const editing = shallowRef<Client | null>(null)
const { busy: saving, error: saveError, submit: submitSave, reset: resetSave } = useSubmit()

function openCreate(): void {
  editing.value = null
  resetSave()
  formOpen.value = true
}

function openEdit(client: Client): void {
  editing.value = client
  resetSave()
  formOpen.value = true
}

async function save(payload: ClientPayload): Promise<void> {
  const target = editing.value
  const saved = await submitSave(async () => {
    if (target) {
      await updateClient(target.id, payload)
      toast.success('Cliente actualizado.')
    } else {
      await createClient(payload)
      toast.success('Cliente registrado.')
    }
  })

  if (saved) {
    formOpen.value = false
    await reload()
  }
}

// Eliminar
const deleting = shallowRef<Client | null>(null)
const { busy: removing, error: removeError, submit: submitRemove, reset: resetRemove } = useSubmit()

function askDelete(client: Client): void {
  resetRemove()
  deleting.value = client
}

async function confirmDelete(): Promise<void> {
  const target = deleting.value
  if (!target) return

  const removed = await submitRemove(() => deleteClient(target.id))
  if (removed) {
    deleting.value = null
    toast.success('Cliente eliminado.')
    await reload()
  }
}
</script>

<template>
  <section aria-labelledby="clients-title">
    <header class="page-header">
      <div>
        <h1 id="clients-title" class="page-title">Clientes</h1>
        <p class="page-subtitle">Registro de clientes y sus vehículos.</p>
      </div>
      <div v-if="can('clients.manage')" class="page-actions">
        <button type="button" class="btn btn-primary" @click="openCreate">
          <AppIcon name="plus" :size="18" />
          Nuevo cliente
        </button>
      </div>
    </header>

    <div class="panel">
      <div class="panel-header">
        <form class="client-search" role="search" @submit.prevent="applySearch">
          <label for="client-search-input" class="visually-hidden">
            Buscar cliente por nombre o teléfono
          </label>
          <AppIcon name="search" :size="18" class="client-search-icon" />
          <input
            id="client-search-input"
            v-model="searchInput"
            type="search"
            class="form-control"
            placeholder="Buscar por nombre o teléfono"
            :maxlength="SEARCH_MAX_LENGTH"
            autocomplete="off"
            @input="onSearchInput"
          />
        </form>
      </div>

      <div v-if="loadError" class="panel-body">
        <AppAlert>
          <p class="mb-2">{{ loadError.message }}</p>
          <button type="button" class="btn btn-sm btn-outline-danger" @click="reload">
            Reintentar
          </button>
        </AppAlert>
      </div>

      <p v-else-if="!clients" class="empty-state mb-0">Cargando clientes…</p>

      <p v-else-if="clients.data.length === 0 && currentSearch" class="empty-state mb-0">
        Ningún cliente coincide con "{{ currentSearch }}".
      </p>

      <p v-else-if="clients.data.length === 0" class="empty-state mb-0">
        Aún no hay clientes registrados.
      </p>

      <div v-else class="table-responsive" :class="{ 'is-loading': loading }">
        <table class="table">
          <thead>
            <tr>
              <th scope="col">Nombre</th>
              <th scope="col">Teléfono</th>
              <th scope="col" class="d-none d-md-table-cell">Correo</th>
              <th v-if="can('clients.manage')" scope="col" class="text-end">
                <span class="visually-hidden">Acciones</span>
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="client in clients.data" :key="client.id">
              <td class="fw-semibold">
                <RouterLink :to="{ name: 'client-detail', params: { id: client.id } }">
                  {{ client.name }}
                </RouterLink>
              </td>
              <td class="text-data text-nowrap">{{ client.phone }}</td>
              <td class="d-none d-md-table-cell">{{ client.email ?? '—' }}</td>
              <td v-if="can('clients.manage')">
                <div class="table-actions">
                  <button
                    type="button"
                    class="btn btn-sm btn-outline-secondary btn-icon"
                    :aria-label="`Editar a ${client.name}`"
                    title="Editar"
                    @click="openEdit(client)"
                  >
                    <AppIcon name="edit" :size="16" />
                  </button>
                  <button
                    type="button"
                    class="btn btn-sm btn-outline-danger btn-icon"
                    :aria-label="`Eliminar a ${client.name}`"
                    title="Eliminar"
                    @click="askDelete(client)"
                  >
                    <AppIcon name="trash" :size="16" />
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="clients && !loadError" class="panel-footer">
        <AppPagination
          :meta="clients.meta"
          items-label="clientes"
          :disabled="loading"
          @change="goToPage"
        />
      </div>
    </div>

    <AppModal
      :open="formOpen"
      :title="editing ? 'Editar cliente' : 'Nuevo cliente'"
      @close="formOpen = false"
    >
      <ClientForm form-id="client-form" :client="editing" :error="saveError" @submit="save" />
      <template #footer>
        <button type="button" class="btn btn-outline-secondary" @click="formOpen = false">
          Cancelar
        </button>
        <button type="submit" form="client-form" class="btn btn-primary" :disabled="saving">
          {{ saving ? 'Guardando…' : 'Guardar' }}
        </button>
      </template>
    </AppModal>

    <ConfirmDialog
      :open="deleting !== null"
      title="Eliminar cliente"
      :busy="removing"
      :error="removeError?.message"
      @confirm="confirmDelete"
      @close="deleting = null"
    >
      <p class="mb-0">
        ¿Eliminar a <strong>{{ deleting?.name }}</strong>? Esta acción no se puede deshacer.
      </p>
    </ConfirmDialog>
  </section>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.is-loading {
  opacity: 0.6;
  transition: opacity $transition-fast;
}

.client-search {
  position: relative;
  width: 100%;
  max-width: 360px;

  .form-control {
    padding-left: 2.25rem;
  }
}

.client-search-icon {
  position: absolute;
  top: 50%;
  left: $space-3;
  color: $color-steel;
  pointer-events: none;
  transform: translateY(-50%);
}
</style>
