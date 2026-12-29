<script setup lang="ts">
import { nextTick, shallowRef } from 'vue'
import { useRouter } from 'vue-router'
import AppIcon from '@/components/ui/AppIcon.vue'
import SearchPicker from '@/components/ui/SearchPicker.vue'
import { listFleetVehicles } from '@/services/fuel'
import type { FleetVehicle } from '@/types/fuel'

/**
 * Búsqueda rápida de la flota: sugiere mientras se escribe, como al despachar,
 * y elegir un vehículo lleva a su ficha. Acepta la placa escrita como sea y el
 * nombre del conductor. Incluye los inactivos, que también tienen ficha.
 */
const router = useRouter()
const chosen = shallowRef<FleetVehicle | null>(null)

async function searchVehicles(search: string): Promise<FleetVehicle[]> {
  return (await listFleetVehicles({ search, includeInactive: true })).data
}

function vehicleDetail(vehicle: FleetVehicle): string {
  return [
    vehicle.is_active ? null : 'Inactivo',
    [vehicle.brand, vehicle.model].filter(Boolean).join(' '),
    vehicle.driver?.is_active ? vehicle.driver.name : null,
  ]
    .filter(Boolean)
    .join(' · ')
}

async function open(vehicle: FleetVehicle | null): Promise<void> {
  chosen.value = vehicle
  if (!vehicle) return
  await router.push({ name: 'fleet-vehicle-detail', params: { id: vehicle.id } })
  // El campo queda vacío para la siguiente búsqueda.
  await nextTick()
  chosen.value = null
}
</script>

<template>
  <div class="plate-search" role="search">
    <label for="plate-search-input" class="visually-hidden">Buscar vehículo por placa o conductor</label>
    <AppIcon name="search" :size="18" class="plate-search-icon" />
    <SearchPicker
      input-id="plate-search-input"
      :model-value="chosen"
      :search="searchVehicles"
      :label="(vehicle: FleetVehicle) => vehicle.plate"
      :detail="vehicleDetail"
      placeholder="Buscar por placa o conductor"
      :choose-on-blur="false"
      @update:model-value="open"
    />
  </div>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.plate-search {
  position: relative;
  width: 100%;
  max-width: 420px;

  :deep(.form-control) {
    padding-left: 2.25rem;
  }
}

.plate-search-icon {
  position: absolute;
  top: 50%;
  left: $space-3;
  z-index: 1;
  color: $color-steel;
  pointer-events: none;
  transform: translateY(-50%);
}
</style>
