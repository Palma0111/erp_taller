<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuth } from '@/composables/useAuth'
import { usePermissions } from '@/composables/usePermissions'
import { useToast } from '@/composables/useToast'
import { FORBIDDEN_ROUTE } from '@/router/guards'
import { toApiError } from '@/services/apiError'
import type { Role } from '@/types/auth'

/**
 * Simular un rol para probarlo sin cambiar de usuario. Solo aparece si la API
 * manda `simulation` en la sesión (cuenta root), también mientras se simula.
 */
const emit = defineEmits<{
  /** Cambió el rol y se sigue en la misma vista: hay que volver a cargarla. */
  changed: []
}>()

const { user, simulateRole } = useAuth()
const { can } = usePermissions()
const route = useRoute()
const router = useRouter()
const toast = useToast()

const simulation = computed(() => user.value?.simulation ?? null)
// Vacío: el rol propio.
const selected = computed(() => (simulation.value?.active ? (user.value?.role ?? '') : ''))
const busy = ref(false)

async function change(role: Role | null): Promise<void> {
  if (busy.value) return
  busy.value = true
  try {
    await simulateRole(role)
    const permission = route.meta.permission
    if (permission && !can(permission)) {
      await router.replace({ name: FORBIDDEN_ROUTE })
    } else if (route.name === FORBIDDEN_ROUTE) {
      await router.replace({ name: 'dashboard' })
    } else {
      emit('changed')
    }
  } catch (error) {
    toast.error(toApiError(error).message)
  } finally {
    busy.value = false
  }
}

async function onSelect(event: Event): Promise<void> {
  const select = event.target as HTMLSelectElement
  await change((select.value || null) as Role | null)
  // Si falló, la lista vuelve a mostrar el rol que sigue activo.
  select.value = selected.value
}
</script>

<template>
  <div v-if="simulation" class="role-simulator" :class="{ 'is-active': simulation.active }">
    <label for="role-simulator-select" class="role-simulator-label">
      {{ simulation.active ? 'Simulando el rol' : 'Simular rol' }}
    </label>
    <select
      id="role-simulator-select"
      class="form-select form-select-sm role-simulator-select"
      :value="selected"
      :disabled="busy"
      @change="onSelect"
    >
      <option value="">{{ simulation.own_role_label }} (sin simular)</option>
      <option v-for="role in simulation.roles" :key="role.value" :value="role.value">
        {{ role.label }}
      </option>
    </select>
    <template v-if="simulation.active">
      <button
        type="button"
        class="btn btn-sm btn-outline-secondary"
        :disabled="busy"
        @click="change(null)"
      >
        Salir
      </button>
      <span class="role-simulator-note">Lo que guardes es real y queda a tu nombre.</span>
    </template>
    <span class="visually-hidden" role="status">
      {{ simulation.active ? `Simulando el rol ${user?.role_label}` : '' }}
    </span>
  </div>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.role-simulator {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  flex-shrink: 0;
  gap: $space-2 $space-3;
  padding: $space-2 $space-4;
  border-bottom: 1px solid $color-line;
  background: $color-surface;
  font-size: 0.875rem;

  // Que no se olvide que los permisos no son los propios.
  &.is-active {
    border-bottom: 2px solid $color-safety;
    background: $color-warning-subtle;
    color: $color-warning-text;
  }
}

.role-simulator-label {
  font-weight: 600;
}

.role-simulator-select {
  width: auto;
  max-width: 100%;
}

@media (min-width: $breakpoint-tablet) {
  .role-simulator {
    padding: $space-2 $space-5;
  }
}

@media (min-width: $breakpoint-desktop) {
  .role-simulator {
    padding: $space-2 $space-6;
  }
}
</style>
