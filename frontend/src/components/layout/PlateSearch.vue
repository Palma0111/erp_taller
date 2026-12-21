<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import AppIcon from '@/components/ui/AppIcon.vue'
import { toApiError } from '@/services/apiError'
import { findFleetVehicleByPlate } from '@/services/fuel'

/**
 * Búsqueda rápida por placa: lleva directo a la ficha del vehículo de la
 * flota. La API normaliza la placa, así que acepta minúsculas, espacios y
 * guiones.
 */
const router = useRouter()
const plate = ref('')
const busy = ref(false)
const message = ref<string | null>(null)

async function search(): Promise<void> {
  const query = plate.value.trim()
  if (query === '') {
    message.value = 'Escribe una placa para buscar.'
    return
  }
  if (busy.value) return

  busy.value = true
  message.value = null

  try {
    const vehicle = await findFleetVehicleByPlate(query)
    plate.value = ''
    await router.push({ name: 'fleet-vehicle-detail', params: { id: vehicle.id } })
  } catch (caught) {
    const error = toApiError(caught)
    message.value = error.isNotFound
      ? `No hay ningún vehículo con la placa "${query}".`
      : (error.fieldErrors().plate ?? error.message)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <form class="plate-search" role="search" novalidate @submit.prevent="search">
    <label for="plate-search-input" class="visually-hidden">Buscar vehículo por placa</label>
    <div class="plate-search-field">
      <AppIcon name="search" :size="18" class="plate-search-icon" />
      <input
        id="plate-search-input"
        v-model="plate"
        type="search"
        class="form-control text-data text-uppercase"
        placeholder="Buscar por placa"
        maxlength="20"
        autocomplete="off"
        spellcheck="false"
        aria-describedby="plate-search-message"
        @input="message = null"
      />
    </div>
    <button type="submit" class="btn btn-primary" :disabled="busy">
      {{ busy ? 'Buscando…' : 'Buscar' }}
    </button>
    <p id="plate-search-message" class="plate-search-message" role="status">
      <template v-if="message">{{ message }}</template>
    </p>
  </form>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.plate-search {
  position: relative;
  display: flex;
  gap: $space-2;
  width: 100%;
  max-width: 420px;
}

.plate-search-field {
  position: relative;
  flex: 1;
  min-width: 0;

  .form-control {
    padding-left: 2.25rem;
    letter-spacing: 0.04em;

    &::placeholder {
      font-family: $font-body;
      letter-spacing: normal;
      text-transform: none;
    }
  }
}

.plate-search-icon {
  position: absolute;
  top: 50%;
  left: $space-3;
  color: $color-steel;
  pointer-events: none;
  transform: translateY(-50%);
}

// Mensaje flotante bajo el campo, para no mover el contenido.
.plate-search-message {
  position: absolute;
  top: calc(100% + #{$space-1});
  left: 0;
  z-index: 1;
  margin: 0;

  &:not(:empty) {
    padding: $space-2 $space-3;
    border: 1px solid $color-line;
    border-left: 3px solid $color-warning;
    border-radius: $radius-control;
    background: $color-surface;
    color: $color-asphalt;
    font-size: 0.875rem;
  }
}
</style>
