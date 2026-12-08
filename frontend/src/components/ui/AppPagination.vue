<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from './AppIcon.vue'
import type { PaginationMeta } from '@/types/api'

const props = defineProps<{
  meta: PaginationMeta
  /** Nombre de lo que se lista, en plural: "clientes", "vehículos". */
  itemsLabel: string
  disabled?: boolean
}>()

const emit = defineEmits<{
  change: [page: number]
}>()

const summary = computed(() => {
  const { from, to, total } = props.meta
  if (!total || from === null || to === null) return `Sin ${props.itemsLabel}`
  return `${from}–${to} de ${total} ${props.itemsLabel}`
})

const hasPrevious = computed(() => props.meta.current_page > 1)
const hasNext = computed(() => props.meta.current_page < props.meta.last_page)
</script>

<template>
  <nav class="app-pagination" :aria-label="`Paginación de ${itemsLabel}`">
    <span class="app-pagination-summary">{{ summary }}</span>

    <div v-if="meta.last_page > 1" class="app-pagination-controls">
      <button
        type="button"
        class="btn btn-sm btn-outline-secondary"
        :disabled="disabled || !hasPrevious"
        aria-label="Página anterior"
        @click="emit('change', meta.current_page - 1)"
      >
        <AppIcon name="chevron-left" :size="16" />
      </button>
      <span class="app-pagination-page">Página {{ meta.current_page }} de {{ meta.last_page }}</span>
      <button
        type="button"
        class="btn btn-sm btn-outline-secondary"
        :disabled="disabled || !hasNext"
        aria-label="Página siguiente"
        @click="emit('change', meta.current_page + 1)"
      >
        <AppIcon name="chevron-right" :size="16" />
      </button>
    </div>
  </nav>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.app-pagination {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: $space-3;
  color: $color-steel;
  font-size: 0.875rem;
}

.app-pagination-summary,
.app-pagination-page {
  font-variant-numeric: tabular-nums;
}

.app-pagination-controls {
  display: flex;
  align-items: center;
  gap: $space-2;
}
</style>
