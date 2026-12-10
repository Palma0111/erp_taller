<script setup lang="ts">
import { computed } from 'vue'
import AppAlert from './AppAlert.vue'
import type { ApiError } from '@/services/apiError'

/**
 * Mensaje general del error de un formulario. Los errores de campos que el
 * formulario no muestra (p. ej. client_id) se listan aquí para no perderlos.
 * Si el mensaje general es el mismo que ya se ve junto a un campo (un error
 * de regla que apunta a un campo), aquí solo se pide revisar los campos.
 */
const props = defineProps<{
  error: ApiError | null
  /** Campos que el formulario muestra junto a su input. */
  fields: readonly string[]
}>()

const FIELDS_HINT = 'Revisa los campos marcados.'

const summary = computed(() => {
  const error = props.error
  if (!error) return ''
  const repeatsField = error.details.some(
    (detail) => props.fields.includes(detail.field) && detail.message === error.message,
  )
  return repeatsField ? FIELDS_HINT : error.message
})

const otherErrors = computed(
  () => props.error?.details.filter((detail) => !props.fields.includes(detail.field)) ?? [],
)
</script>

<template>
  <AppAlert v-if="error">
    <p class="mb-1">{{ summary }}</p>
    <ul v-if="otherErrors.length" class="mb-0 ps-3">
      <li v-for="detail in otherErrors" :key="`${detail.field}-${detail.message}`">
        {{ detail.message }}
      </li>
    </ul>
  </AppAlert>
</template>
