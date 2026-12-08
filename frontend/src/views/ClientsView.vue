<script setup lang="ts">
import { computed, ref, shallowRef, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import ClientForm from '@/components/clients/ClientForm.vue'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppIcon from '@/components/ui/AppIcon.vue'
import AppModal from '@/components/ui/AppModal.vue'
import AppPagination from '@/components/ui/AppPagination.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import { useRequest } from '@/composables/useRequest'
import { useSubmit } from '@/composables/useSubmit'
import { useToast } from '@/composables/useToast'
import { createClient, deleteClient, listClients, updateClient } from '@/services/clients'
import type { Client, ClientPayload } from '@/types/client'

const route = useRoute()
const router = useRouter()
const toast = useToast()

// Listado: la página vive en la URL (?pagina=2) para que "atrás" la conserve.
const { data: clients, loading, error: loadError, run: load } = useRequest(listClients)

const currentPage = computed(() => {
  const page = Number(route.query.pagina)
  return Number.isInteger(page) && page > 1 ? page : 1
})

function goToPage(page: number): void {
  router.push({ query: { ...route.query, pagina: page > 1 ? String(page) : undefined } })
}

async function reload(): Promise<void> {
  const result = await load(currentPage.value)
  // Si se borró el último cliente de la última página, se retrocede.
  if (result && result.data.length === 0 && result.meta.current_page > 1) {
    goToPage(result.meta.last_page)
  }
}

watch(currentPage, reload, { immediate: true })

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
      <div class="page-actions">
        <button type="button" class="btn btn-primary" @click="openCreate">
          <AppIcon name="plus" :size="18" />
          Nuevo cliente
        </button>
      </div>
    </header>

    <div class="panel">
      <div v-if="loadError" class="panel-body">
        <AppAlert>
          <p class="mb-2">{{ loadError.message }}</p>
          <button type="button" class="btn btn-sm btn-outline-danger" @click="reload">
            Reintentar
          </button>
        </AppAlert>
      </div>

      <p v-else-if="!clients" class="empty-state mb-0">Cargando clientes…</p>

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
              <th scope="col" class="text-end">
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
              <td>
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

<style scoped>
.is-loading {
  opacity: 0.6;
  transition: opacity 0.2s ease;
}
</style>
