<script setup lang="ts">
import { computed, onMounted, reactive, ref, shallowRef, useId, useTemplateRef, watch } from 'vue'
import FuelTankLastMovement from '@/components/fuel/FuelTankLastMovement.vue'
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
 * Despacho junto a la bomba: placa, conductor, tanque, galones y kilometraje.
 * Al elegir el vehículo propone su conductor y un tanque de su combustible, y
 * muestra el último movimiento del tanque. Las reglas las revisa la API.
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

// Sin permiso para ver costos, el del tanque llega en null y no hay estimado.
const unitCost = computed(() => selectedTank.value?.average_cost ?? null)
const estimate = computed(() =>
  unitCost.value === null ? null : fuelTotal(values.gallons, unitCost.value),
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

// Un kilometraje que sube demasiado se confirma aparte. La confirmación vale
// solo para ese vehículo y ese kilometraje: si cambian, se quita.
const confirmId = useId()
const needsConfirmation = ref(false)
const odometerConfirmed = ref(false)
let sentReading = ''

function currentReading(): string {
  return `${vehicle.value?.id ?? ''}|${values.odometer.trim()}`
}

watch(currentReading, () => {
  needsConfirmation.value = false
  odometerConfirmed.value = false
})
watch(
  () => props.error,
  (error) => {
    if (error?.code === 'MILEAGE_JUMP' && sentReading === currentReading()) needsConfirmation.value = true
  },
)

function onSubmit(): void {
  sentReading = currentReading()
  emit('submit', {
    fleet_vehicle_id: vehicle.value?.id ?? null,
    driver_id: driver.value?.id ?? null,
    fuel_tank_id: selectedTank.value?.id ?? null,
    gallons: values.gallons.trim(),
    odometer: values.odometer.trim(),
    ...(odometerConfirmed.value ? { odometer_confirmed: true as const } : {}),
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

    <div v-if="selectedTank" class="col-12">
      <FuelTankLastMovement :tank="selectedTank" />
    </div>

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

    <div v-if="needsConfirmation" class="col-12">
      <div class="form-check">
        <input :id="confirmId" v-model="odometerConfirmed" type="checkbox" class="form-check-input" />
        <label class="form-check-label" :for="confirmId">
          El kilometraje <strong class="text-data">{{ integerMask.format(values.odometer) }}</strong> es correcto
        </label>
      </div>
    </div>

    <div class="col-12 dispatch-footer">
      <!-- La región existe siempre, para que el lector de pantalla anuncie cada cambio. -->
      <p class="dispatch-estimate" role="status" data-testid="estimate">
        <template v-if="estimate !== null && unitCost !== null">
          Costo estimado: <strong class="text-data">{{ formatFuelMoney(estimate) }}</strong>{{ ' ' }}
          <span class="dispatch-unit-cost">a {{ formatFuelMoney(unitCost) }} por galón</span>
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
