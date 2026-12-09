<script setup lang="ts">
import AppAlert from './AppAlert.vue'
import AppModal from './AppModal.vue'

/** Confirmación de una acción destructiva. El error de la API se muestra dentro. */
withDefaults(
  defineProps<{
    open: boolean
    title: string
    confirmLabel?: string
    busyLabel?: string
    /** Texto del botón que cierra sin hacer nada. */
    cancelLabel?: string
    busy?: boolean
    error?: string | null
  }>(),
  {
    confirmLabel: 'Eliminar',
    busyLabel: 'Eliminando…',
    cancelLabel: 'Cancelar',
    busy: false,
    error: null,
  },
)

const emit = defineEmits<{
  confirm: []
  close: []
}>()
</script>

<template>
  <AppModal :open="open" :title="title" size="sm" @close="emit('close')">
    <slot />
    <AppAlert v-if="error" class="mt-4">{{ error }}</AppAlert>

    <template #footer>
      <button type="button" class="btn btn-outline-secondary" autofocus @click="emit('close')">
        {{ cancelLabel }}
      </button>
      <button type="button" class="btn btn-danger" :disabled="busy" @click="emit('confirm')">
        {{ busy ? busyLabel : confirmLabel }}
      </button>
    </template>
  </AppModal>
</template>
