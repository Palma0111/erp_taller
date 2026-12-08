<script setup lang="ts">
import { computed, useId } from 'vue'

/**
 * Etiqueta, ayuda y error de un campo. El input va en el slot y recibe
 * id, describedBy e invalid para enlazarlo de forma accesible.
 */
const props = defineProps<{
  label: string
  error?: string
  hint?: string
  required?: boolean
}>()

const id = useId()
const hintId = `${id}-hint`
const errorId = `${id}-error`

const slotProps = computed(() => ({
  id,
  invalid: Boolean(props.error),
  describedBy:
    [props.hint ? hintId : null, props.error ? errorId : null].filter(Boolean).join(' ') ||
    undefined,
}))
</script>

<template>
  <div class="form-field">
    <label :for="id" class="form-label">
      {{ label }}<span v-if="required" class="form-required" aria-hidden="true"> *</span>
    </label>
    <slot v-bind="slotProps" />
    <div v-if="hint" :id="hintId" class="form-text">{{ hint }}</div>
    <div v-if="error" :id="errorId" class="invalid-feedback d-block">{{ error }}</div>
  </div>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.form-label {
  font-weight: 600;
}

.form-required {
  color: $color-danger;
}
</style>
