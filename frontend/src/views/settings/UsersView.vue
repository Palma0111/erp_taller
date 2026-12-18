<script setup lang="ts">
import { computed, onBeforeUnmount, ref, shallowRef, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import UserForm from '@/components/settings/UserForm.vue'
import UserPasswordForm from '@/components/settings/UserPasswordForm.vue'
import AppAlert from '@/components/ui/AppAlert.vue'
import AppIcon from '@/components/ui/AppIcon.vue'
import AppModal from '@/components/ui/AppModal.vue'
import AppPagination from '@/components/ui/AppPagination.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import { useAuth } from '@/composables/useAuth'
import { useRequest } from '@/composables/useRequest'
import { useSubmit } from '@/composables/useSubmit'
import { useToast } from '@/composables/useToast'
import { createUser, listRoles, listUsers, setUserPassword, updateUser } from '@/services/users'
import type { ManagedUser, UserFormValues, UserPasswordPayload } from '@/types/user'

/**
 * Usuarios del sistema. No se borran: se desactivan, y la API cierra sus
 * sesiones. La propia cuenta no se desactiva ni cambia de rol aquí, y su
 * contraseña se cambia en «Mi cuenta». La cuenta root se ve, pero nadie la
 * modifica aquí.
 */
const route = useRoute()
const router = useRouter()
const toast = useToast()
const { user: me } = useAuth()

const isMe = (user: ManagedUser) => user.id === me.value?.id

// Listado: página, búsqueda y filtro viven en la URL
// (?buscar=ana&desactivados=1&pagina=2) para que "atrás" los conserve.
const { data: users, loading, error: loadError, run: load } = useRequest(listUsers)
const { data: roles, error: rolesError, run: loadRoles } = useRequest(listRoles)
loadRoles()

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

const includeInactive = computed(() => route.query.desactivados === '1')

function reload(): void {
  void load({
    page: currentPage.value,
    search: currentSearch.value,
    includeInactive: includeInactive.value,
  })
}

watch([currentPage, currentSearch, includeInactive], reload, { immediate: true })

function goToPage(page: number): void {
  router.push({ query: { ...route.query, pagina: page > 1 ? String(page) : undefined } })
}

// Cambiar el filtro vuelve a la primera página.
function setIncludeInactive(event: Event): void {
  const checked = (event.target as HTMLInputElement).checked
  router.push({ query: { ...route.query, desactivados: checked ? '1' : undefined, pagina: undefined } })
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

// Crear y editar
const formOpen = ref(false)
const editing = shallowRef<ManagedUser | null>(null)
const { busy: saving, error: saveError, submit: submitSave, reset: resetSave } = useSubmit()

function openCreate(): void {
  editing.value = null
  resetSave()
  formOpen.value = true
}

function openEdit(user: ManagedUser): void {
  editing.value = user
  resetSave()
  formOpen.value = true
}

async function save(values: UserFormValues): Promise<void> {
  const target = editing.value
  const saved = await submitSave(async () => {
    if (target) {
      const { name, email, role } = values
      await updateUser(target.id, { name, email, role, is_active: target.is_active })
      toast.success('Usuario actualizado.')
    } else {
      const created = await createUser({
        name: values.name,
        email: values.email,
        role: values.role,
        password: values.password ?? '',
        password_confirmation: values.password_confirmation ?? '',
      })
      toast.success(`Usuario ${created.name} creado.`)
    }
  })
  if (saved) {
    formOpen.value = false
    reload()
  }
}

// Desactivar (pide confirmación) y reactivar
const deactivating = shallowRef<ManagedUser | null>(null)
const { busy: toggling, error: toggleError, submit: submitToggle, reset: resetToggle } = useSubmit()

function askDeactivate(user: ManagedUser): void {
  resetToggle()
  deactivating.value = user
}

async function setActive(user: ManagedUser, isActive: boolean): Promise<void> {
  const changed = await submitToggle(async () => {
    await updateUser(user.id, { name: user.name, email: user.email, role: user.role, is_active: isActive })
  })
  if (changed) {
    deactivating.value = null
    toast.success(isActive ? `${user.name} puede volver a entrar.` : `${user.name} quedó desactivado.`)
    reload()
  } else if (isActive && toggleError.value) {
    // Reactivar no abre ventana: el error se avisa.
    toast.error(toggleError.value.message)
  }
}

// Asignar contraseña
const passwordFor = shallowRef<ManagedUser | null>(null)
const {
  busy: settingPassword,
  error: passwordError,
  submit: submitPassword,
  reset: resetPassword,
} = useSubmit()

function openPassword(user: ManagedUser): void {
  resetPassword()
  passwordFor.value = user
}

async function savePassword(payload: UserPasswordPayload): Promise<void> {
  const target = passwordFor.value
  if (!target) return
  const saved = await submitPassword(() => setUserPassword(target.id, payload))
  if (saved) {
    passwordFor.value = null
    toast.success(`Contraseña asignada a ${target.name}. Se cerraron sus sesiones.`)
  }
}
</script>

<template>
  <div class="panel">
    <div class="panel-header user-filters">
      <form class="user-search" role="search" @submit.prevent="applySearch">
        <label for="user-search-input" class="visually-hidden">
          Buscar usuario por nombre o correo
        </label>
        <AppIcon name="search" :size="18" class="user-search-icon" />
        <input
          id="user-search-input"
          v-model="searchInput"
          type="search"
          class="form-control"
          placeholder="Buscar por nombre o correo"
          :maxlength="SEARCH_MAX_LENGTH"
          autocomplete="off"
          @input="onSearchInput"
        />
      </form>

      <div class="form-check">
        <input
          id="filter-inactive-users"
          class="form-check-input"
          type="checkbox"
          :checked="includeInactive"
          @change="setIncludeInactive"
        />
        <label class="form-check-label" for="filter-inactive-users">Incluir desactivados</label>
      </div>

      <button type="button" class="btn btn-primary user-new" :disabled="!roles" @click="openCreate">
        <AppIcon name="plus" :size="18" />
        Nuevo usuario
      </button>
    </div>

    <div v-if="loadError" class="panel-body">
      <AppAlert>
        <p class="mb-2">{{ loadError.message }}</p>
        <button type="button" class="btn btn-sm btn-outline-danger" @click="reload">
          Reintentar
        </button>
      </AppAlert>
    </div>

    <div v-else-if="rolesError" class="panel-body">
      <AppAlert>
        <p class="mb-2">{{ rolesError.message }}</p>
        <button type="button" class="btn btn-sm btn-outline-danger" @click="loadRoles()">
          Reintentar
        </button>
      </AppAlert>
    </div>

    <p v-else-if="!users" class="empty-state mb-0">Cargando usuarios…</p>

    <p v-else-if="users.data.length === 0" class="empty-state mb-0">
      Ningún usuario coincide con la búsqueda.
    </p>

    <div v-else class="table-responsive" :class="{ 'is-loading': loading }">
      <table class="table">
        <thead>
          <tr>
            <th scope="col">Nombre</th>
            <th scope="col" class="d-none d-md-table-cell">Correo</th>
            <th scope="col" class="d-none d-md-table-cell">Rol</th>
            <th scope="col">Estado</th>
            <th scope="col" class="text-end">
              <span class="visually-hidden">Acciones</span>
            </th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="user in users.data" :key="user.id" :class="{ 'user-inactive': !user.is_active }">
            <td>
              <span class="fw-semibold">{{ user.name }}</span>
              <span v-if="isMe(user)" class="user-me">Tú</span>
              <span class="d-block d-md-none user-detail">{{ user.email }}</span>
              <span class="d-block d-md-none user-detail">{{ user.role_label }}</span>
            </td>
            <td class="d-none d-md-table-cell">{{ user.email }}</td>
            <td class="d-none d-md-table-cell">{{ user.role_label }}</td>
            <td>
              <span class="user-status" :class="user.is_active ? 'is-active' : 'is-inactive'">
                {{ user.is_active ? 'Activo' : 'Desactivado' }}
              </span>
            </td>
            <td>
              <span v-if="user.is_root" class="user-locked">
                <AppIcon name="lock" :size="14" />
                Protegida
              </span>
              <div v-else class="table-actions">
                <button
                  type="button"
                  class="btn btn-sm btn-outline-secondary btn-icon"
                  :aria-label="`Editar a ${user.name}`"
                  title="Editar"
                  :disabled="!roles"
                  @click="openEdit(user)"
                >
                  <AppIcon name="edit" :size="16" />
                </button>
                <RouterLink
                  v-if="isMe(user)"
                  :to="{ name: 'account' }"
                  class="btn btn-sm btn-outline-secondary btn-icon"
                  aria-label="Cambiar tu contraseña en Mi cuenta"
                  title="Cambiar tu contraseña en Mi cuenta"
                >
                  <AppIcon name="lock" :size="16" />
                </RouterLink>
                <button
                  v-else
                  type="button"
                  class="btn btn-sm btn-outline-secondary btn-icon"
                  :aria-label="`Asignar contraseña a ${user.name}`"
                  title="Asignar contraseña"
                  @click="openPassword(user)"
                >
                  <AppIcon name="lock" :size="16" />
                </button>
                <template v-if="!isMe(user)">
                  <button
                    v-if="user.is_active"
                    type="button"
                    class="btn btn-sm btn-outline-danger btn-icon"
                    :aria-label="`Desactivar a ${user.name}`"
                    title="Desactivar"
                    @click="askDeactivate(user)"
                  >
                    <AppIcon name="power" :size="16" />
                  </button>
                  <button
                    v-else
                    type="button"
                    class="btn btn-sm btn-outline-secondary user-reactivate"
                    :aria-label="`Reactivar a ${user.name}`"
                    :disabled="toggling"
                    @click="setActive(user, true)"
                  >
                    Reactivar
                  </button>
                </template>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="users && users.meta.last_page > 1 && !loadError" class="panel-footer">
      <AppPagination
        :meta="users.meta"
        items-label="usuarios"
        :disabled="loading"
        @change="goToPage"
      />
    </div>
  </div>

  <AppModal
    :open="formOpen"
    :title="editing ? 'Editar usuario' : 'Nuevo usuario'"
    @close="formOpen = false"
  >
    <UserForm
      v-if="formOpen && roles"
      form-id="user-form"
      :roles="roles"
      :user="editing"
      :role-locked="editing !== null && isMe(editing)"
      :error="saveError"
      @submit="save"
    />
    <template #footer>
      <button type="button" class="btn btn-outline-secondary" @click="formOpen = false">
        Cancelar
      </button>
      <button type="submit" form="user-form" class="btn btn-primary" :disabled="saving">
        {{ saving ? 'Guardando…' : editing ? 'Guardar' : 'Crear usuario' }}
      </button>
    </template>
  </AppModal>

  <AppModal
    :open="passwordFor !== null"
    :title="passwordFor ? `Contraseña de ${passwordFor.name}` : ''"
    @close="passwordFor = null"
  >
    <p class="mb-3">Al guardarla se cierran las sesiones abiertas de esta persona.</p>
    <UserPasswordForm
      v-if="passwordFor"
      form-id="user-password-form"
      :error="passwordError"
      @submit="savePassword"
    />
    <template #footer>
      <button type="button" class="btn btn-outline-secondary" @click="passwordFor = null">
        Cancelar
      </button>
      <button
        type="submit"
        form="user-password-form"
        class="btn btn-primary"
        :disabled="settingPassword"
      >
        {{ settingPassword ? 'Guardando…' : 'Asignar contraseña' }}
      </button>
    </template>
  </AppModal>

  <ConfirmDialog
    :open="deactivating !== null"
    title="Desactivar usuario"
    confirm-label="Desactivar"
    busy-label="Desactivando…"
    :busy="toggling"
    :error="toggleError?.message"
    @confirm="deactivating && setActive(deactivating, false)"
    @close="deactivating = null"
  >
    <p class="mb-0">
      ¿Desactivar a <strong>{{ deactivating?.name }}</strong>? Ya no podrá entrar y se cerrarán sus
      sesiones abiertas. Puedes reactivarlo después.
    </p>
  </ConfirmDialog>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.is-loading {
  opacity: 0.6;
  transition: opacity $transition-fast;
}

.user-filters {
  flex-wrap: wrap;
  gap: $space-3 $space-5;
}

.user-search {
  position: relative;
  flex: 1 1 240px;
  max-width: 360px;

  .form-control {
    padding-left: 2.25rem;
  }
}

.user-search-icon {
  position: absolute;
  top: 50%;
  left: $space-3;
  color: $color-steel;
  pointer-events: none;
  transform: translateY(-50%);
}

.user-new {
  margin-left: auto;
}

.user-me {
  margin-left: $space-2;
  padding: 0 $space-2;
  border-radius: $radius-tight;
  background: $color-line;
  font-size: 0.75rem;
  font-weight: 600;
}

.user-detail {
  color: $color-steel;
  font-size: 0.8125rem;
}

.user-status {
  font-size: 0.875rem;
  font-weight: 600;

  &.is-active {
    color: $color-success;
  }

  &.is-inactive {
    color: $color-steel;
  }
}

.user-locked {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: $space-1;
  color: $color-steel;
  font-size: 0.8125rem;
}

// Un usuario desactivado se ve atenuado.
.user-inactive td {
  color: $color-steel;
}

.user-reactivate {
  white-space: nowrap;
}
</style>
