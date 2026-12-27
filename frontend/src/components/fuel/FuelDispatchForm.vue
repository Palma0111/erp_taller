<script setup lang="ts">
import { computed, onMounted, reactive, shallowRef, useTemplateRef } from 'vue'
import FormErrorAlert from '@/components/ui/FormErrorAlert.vue'
import FormField from '@/components/ui/FormField.vue'
import MaskedInput from '@/components/ui/MaskedInput.vue'
import SearchPicker from '@/components/ui/SearchPicker.vue'
import type { ApiError } from '@/services/apiError'
import { listDrivers, listFleetVehicles } from '@/services/fuel'
import type { FleetVehicle, FuelDispatchPayload, FuelTank } from '@/types/fuel'
import { fuelTotal } from '@/utils/decimal'
import { formatFuelMoney, formatGallons } from '@/utils/format'
import { gallonsMask, integerMask } from '@/utils/inputMasks'

/**
 * Despacho junto a la bomba: placa, conductor, tanque, galones, kilometraje y
 * lecturas del medidor. Al elegir el vehículo propone su conductor y un tanque
 * de su combustible. Las reglas las revisa la API.
 */
const props = withDefaults(
  defineProps<{
    /** Tanques activos. */
    tanks: readonly FuelTank[]
    saving?: boolean
    error?: ApiError | null
  }>(),
  { saving: false, error: null },
)

const emit = defineEmits<{
  submit: [payload: FuelDispatchPayload]
}>()

const FIELDS = [
  'fleet_vehicle_id',
  'driver_id',
  'fuel_tank_id',
  'gallons',
  'odometer',
  'meter_start',
  'meter_end',
] as const

/** Lo que el formulario usa de un conductor; el del vehículo trae menos datos. */
interface DriverOption {
  id: number
  name: string
  license_number?: string | null
}

const vehicle = shallowRef<FleetVehicle | null>(null)
const driver = shallowRef<DriverOption | null>(null)
const values = reactive({
  tankId: null as number | null,
  gallons: '',
  odometer: '',
  meterStart: '',
  meterEnd: '',
})

const fieldErrors = computed(() => {
  const errors = props.error?.fieldErrors() ?? {}
  // Este error de la API no dice a qué campo corresponde.
  if (props.error?.code === 'FUEL_TANK_INACTIVE') errors.fuel_tank_id ??= props.error.message
  return errors
})

// Con un vehículo elegido, solo los tanques de su combustible.
const matchingTanks = computed(() =>
  vehicle.value ? props.tanks.filter((tank) => tank.fuel_type === vehicle.value?.fuel_type) : props.tanks,
)
const selectedTank = computed(() => matchingTanks.value.find((tank) => tank.id === values.tankId) ?? null)

const vehicleHint = computed(() => {
  const current = vehicle.value
  if (!current) return undefined
  const name = [current.brand, current.model].filter(Boolean).join(' ')
  const capacity = current.tank_capacity === null ? null : `tanque de ${formatGallons(current.tank_capacity)} gal`
  return [name, current.fuel_type_label, capacity].filter(Boolean).join(' · ')
})

const driverHint = computed(() => {
  const assigned = vehicle.value?.driver
  if (!assigned) return undefined
  if (!assigned.is_active) return `El conductor asignado, ${assigned.name}, está inactivo.`
  return driver.value?.id === assigned.id ? 'Es el asignado al vehículo.' : `El asignado es ${assigned.name}.`
})

const tankHint = computed(() => {
  if (vehicle.value && matchingTanks.value.length === 0) {
    return `No hay tanques activos de ${vehicle.value.fuel_type_label.toLowerCase()}.`
  }
  return selectedTank.value ? `Hay ${formatGallons(selectedTank.value.stock)} gal.` : undefined
})

const estimate = computed(() =>
  selectedTank.value ? fuelTotal(values.gallons, selectedTank.value.average_cost) : null,
)

function chooseVehicle(chosen: FleetVehicle | null): void {
  vehicle.value = chosen
  if (!chosen) return

  driver.value = chosen.driver?.is_active ? { id: chosen.driver.id, name: chosen.driver.name } : null
  if (!selectedTank.value) {
    const withFuel = matchingTanks.value.find((tank) => Number(tank.stock) > 0)
    values.tankId = (withFuel ?? matchingTanks.value[0])?.id ?? null
  }
}

async function searchVehicles(term: string): Promise<FleetVehicle[]> {
  return (await listFleetVehicles({ search: term })).data
}

async function searchDrivers(term: string): Promise<DriverOption[]> {
  return (await listDrivers({ search: term })).data
}

function vehicleDetail(item: FleetVehicle): string {
  return [[item.brand, item.model].filter(Boolean).join(' '), item.fuel_type_label].filter(Boolean).join(' · ')
}

function nullable(value: string): string | null {
  const trimmed = value.trim()
  return trimmed === '' ? null : trimmed
}

function onSubmit(): void {
  emit('submit', {
    fleet_vehicle_id: vehicle.value?.id ?? null,
    driver_id: driver.value?.id ?? null,
    fuel_tank_id: selectedTank.value?.id ?? null,
    gallons: values.gallons.trim(),
    odometer: values.odometer.trim(),
    meter_start: nullable(values.meterStart),
    meter_end: nullable(values.meterEnd),
  })
}

// Cada despacho empieza en la placa.
const platePicker = useTemplateRef<{ focus: () => void }>('platePicker')
onMounted(() => platePicker.value?.focus())
</script>

<template>
  <form class="row g-3" novalidate @submit.prevent="onSubmit">
    <div v-if="error" class="col-12">
      <FormErrorAlert :error="error" :fields="FIELDS" />
    </div>

    <FormField
      v-slot="field"
      class="col-12"
      label="Placa"
      required
      :hint="vehicleHint"
      :error="fieldErrors.fleet_vehicle_id"
    >
      <SearchPicker
        ref="platePicker"
        :input-id="field.id"
        :model-value="vehicle"
        :search="searchVehicles"
        :label="(item: FleetVehicle) => item.plate"
        :detail="vehicleDetail"
        placeholder="Escribe la placa"
        :invalid="field.invalid"
        :described-by="field.describedBy"
        @update:model-value="chooseVehicle"
      />
    </FormField>

    <FormField
      v-slot="field"
      class="col-sm-6"
      label="Conductor"
      required
      :hint="driverHint"
      :error="fieldErrors.driver_id"
    >
      <SearchPicker
        v-model="driver"
        :input-id="field.id"
        :search="searchDrivers"
        :label="(item: DriverOption) => item.name"
        :detail="(item: DriverOption) => item.license_number ?? 'Sin licencia registrada'"
        placeholder="Nombre o licencia"
        :invalid="field.invalid"
        :described-by="field.describedBy"
      />
    </FormField>

    <FormField
      v-slot="field"
      class="col-sm-6"
      label="Tanque"
      required
      :hint="tankHint"
      :error="fieldErrors.fuel_tank_id"
    >
      <select
        :id="field.id"
        v-model="values.tankId"
        class="form-select"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        required
      >
        <option :value="null" disabled>Elige un tanque</option>
        <option v-for="tank in matchingTanks" :key="tank.id" :value="tank.id">
          {{ tank.name }} · {{ tank.fuel_type_label }}
        </option>
      </select>
    </FormField>

    <FormField
      v-slot="field"
      class="col-6"
      label="Galones"
      required
      hint="Hasta 3 decimales."
      :error="fieldErrors.gallons"
    >
      <MaskedInput
        :id="field.id"
        v-model="values.gallons"
        :mask="gallonsMask"
        inputmode="decimal"
        class="form-control text-data"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        autocomplete="off"
        required
      />
    </FormField>

    <FormField
      v-slot="field"
      class="col-6"
      label="Kilometraje"
      required
      :error="fieldErrors.odometer"
    >
      <MaskedInput
        :id="field.id"
        v-model="values.odometer"
        :mask="integerMask"
        inputmode="numeric"
        class="form-control text-data"
        :class="{ 'is-invalid': field.invalid }"
        :aria-invalid="field.invalid"
        :aria-describedby="field.describedBy"
        autocomplete="off"
        required
      />
    </FormField>

    <fieldset class="col-12">
      <legend class="meter-legend">Lecturas del medidor (opcional: las dos o ninguna)</legend>
      <div class="row g-3">
        <FormField v-slot="field" class="col-6" label="Inicial" :error="fieldErrors.meter_start">
          <input
            :id="field.id"
            v-model="values.meterStart"
            type="text"
            inputmode="decimal"
            class="form-control text-data"
            :class="{ 'is-invalid': field.invalid }"
            :aria-invalid="field.invalid"
            :aria-describedby="field.describedBy"
            autocomplete="off"
          />
        </FormField>
        <FormField v-slot="field" class="col-6" label="Final" :error="fieldErrors.meter_end">
          <input
            :id="field.id"
            v-model="values.meterEnd"
            type="text"
            inputmode="decimal"
            class="form-control text-data"
            :class="{ 'is-invalid': field.invalid }"
            :aria-invalid="field.invalid"
            :aria-describedby="field.describedBy"
            autocomplete="off"
          />
        </FormField>
      </div>
    </fieldset>

    <div class="col-12 dispatch-footer">
      <!-- La región existe siempre, para que el lector de pantalla anuncie cada cambio. -->
      <p class="dispatch-estimate" role="status" data-testid="estimate">
        <template v-if="estimate !== null && selectedTank">
          Costo estimado: <strong class="text-data">{{ formatFuelMoney(estimate) }}</strong>{{ ' ' }}
          <span class="dispatch-unit-cost">a {{ formatFuelMoney(selectedTank.average_cost) }} por galón</span>
        </template>
      </p>
      <button type="submit" class="btn btn-primary btn-lg dispatch-submit" :disabled="saving">
        {{ saving ? 'Guardando…' : 'Despachar' }}
      </button>
    </div>
  </form>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.meter-legend {
  margin-bottom: $space-2;
  color: $color-steel;
  font-size: 0.875rem;
}

.dispatch-footer {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: $space-3;
}

.dispatch-estimate {
  min-height: 1.5rem;
  margin: 0;
}

.dispatch-unit-cost {
  color: $color-steel;
  font-size: 0.875rem;
}

@media (max-width: $breakpoint-phone - 0.02px) {
  .dispatch-submit {
    width: 100%;
  }
}
</style>
