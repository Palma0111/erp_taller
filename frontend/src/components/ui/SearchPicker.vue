<script setup lang="ts" generic="T extends { id: number }">
import { computed, onBeforeUnmount, ref, useTemplateRef, watch } from 'vue'
import { useRequest } from '@/composables/useRequest'

/**
 * Campo que busca en la API mientras se escribe y deja elegir un resultado.
 * Con teclado: flechas para moverse, Enter para elegir y Escape para cerrar.
 * Al salir del campo, si lo escrito tiene un solo resultado, se elige solo:
 * así basta con escribir la placa y pasar al campo siguiente. Donde elegir hace
 * algo más que llenar el campo, chooseOnBlur en false lo evita.
 */
const props = withDefaults(
  defineProps<{
    inputId: string
    modelValue: T | null
    search: (term: string) => Promise<T[]>
    /** Texto del elemento elegido. */
    label: (item: T) => string
    /** Segunda línea de cada resultado. */
    detail?: (item: T) => string
    placeholder?: string
    invalid?: boolean
    describedBy?: string
    chooseOnBlur?: boolean
  }>(),
  { detail: undefined, placeholder: undefined, invalid: false, describedBy: undefined, chooseOnBlur: true },
)

const emit = defineEmits<{
  'update:modelValue': [item: T | null]
}>()

const SEARCH_DELAY_MS = 300

const input = useTemplateRef<HTMLInputElement>('input')
const text = ref(props.modelValue ? props.label(props.modelValue) : '')
const open = ref(false)
const active = ref(0)
const { data: answer, loading, error, run } = useRequest(async (term: string) => ({
  term,
  items: await props.search(term),
}))
// Una respuesta vale solo para el texto que se buscó: si llega tarde, cuando ya
// se escribió otro, elegirla sería elegir algo distinto de lo que dice el campo.
const results = computed(() => (answer.value?.term === text.value.trim() ? answer.value.items : null))
let timer: ReturnType<typeof setTimeout> | undefined

// Escribir quita lo elegido, pero no debe borrar lo que se está escribiendo.
let typing = false

watch(
  () => (props.modelValue ? props.label(props.modelValue) : null),
  (label) => {
    if (label !== null) text.value = label
    else if (!typing) text.value = ''
    typing = false
  },
)

const listId = computed(() => `${props.inputId}-results`)
const activeId = computed(() =>
  open.value && results.value?.length ? `${props.inputId}-option-${active.value}` : undefined,
)

const status = computed(() => {
  if (!open.value) return ''
  if (error.value) return error.value.message
  if (loading.value || !results.value) return 'Buscando…'
  return results.value.length === 0 ? 'Sin resultados.' : ''
})

async function searchNow(): Promise<T[] | null> {
  clearTimeout(timer)
  open.value = true
  active.value = 0
  return (await run(text.value.trim()))?.items ?? null
}

function onInput(): void {
  clearTimeout(timer)
  if (props.modelValue) {
    typing = true
    emit('update:modelValue', null)
  }
  answer.value = null
  if (text.value.trim() === '') {
    close()
    return
  }
  open.value = true
  timer = setTimeout(() => void searchNow(), SEARCH_DELAY_MS)
}

function close(): void {
  clearTimeout(timer)
  open.value = false
}

function choose(item: T): void {
  close()
  typing = false
  text.value = props.label(item)
  answer.value = null
  emit('update:modelValue', item)
}

function move(step: 1 | -1): void {
  const count = results.value?.length ?? 0
  if (!open.value || count === 0) {
    // Con el campo vacío, la flecha muestra los primeros.
    if (!open.value && !props.modelValue) void searchNow()
    return
  }
  active.value = (active.value + step + count) % count
}

/** Elige lo escrito si tiene un solo resultado. */
async function chooseOnlyResult(): Promise<void> {
  const term = text.value.trim()
  if (term === '' || props.modelValue) return
  const found = loading.value || !results.value ? await searchNow() : results.value
  if (found?.length === 1 && text.value.trim() === term && !props.modelValue) choose(found[0]!)
}

function onEnter(): void {
  const current = open.value ? results.value?.[active.value] : undefined
  if (current && !loading.value) choose(current)
  else void chooseOnlyResult()
}

async function onBlur(): Promise<void> {
  if (props.chooseOnBlur) await chooseOnlyResult()
  if (document.activeElement !== input.value) close()
}

onBeforeUnmount(() => clearTimeout(timer))

defineExpose({ focus: () => input.value?.focus() })
</script>

<template>
  <div class="picker">
    <input
      :id="inputId"
      ref="input"
      v-model="text"
      type="text"
      class="form-control"
      :class="{ 'is-invalid': invalid }"
      role="combobox"
      aria-autocomplete="list"
      :aria-expanded="open"
      :aria-controls="listId"
      :aria-activedescendant="activeId"
      :aria-invalid="invalid"
      :aria-describedby="describedBy"
      :placeholder="placeholder"
      maxlength="100"
      autocomplete="off"
      spellcheck="false"
      @input="onInput"
      @focus="input?.select()"
      @blur="onBlur"
      @keydown.down.prevent="move(1)"
      @keydown.up.prevent="move(-1)"
      @keydown.enter.prevent="onEnter"
      @keydown.esc="close"
    />
    <div v-show="open" class="picker-panel">
      <p class="picker-status" role="status">{{ status }}</p>
      <ul :id="listId" class="picker-list" role="listbox">
        <!-- mousedown.prevent: el campo no pierde el foco antes del clic. -->
        <li
          v-for="(item, index) in results ?? []"
          :id="`${inputId}-option-${index}`"
          :key="item.id"
          class="picker-option"
          :class="{ 'is-active': index === active }"
          role="option"
          :aria-selected="index === active"
          @mousedown.prevent
          @click="choose(item)"
        >
          <span class="fw-semibold">{{ label(item) }}</span>
          <span v-if="detail" class="picker-detail">{{ detail(item) }}</span>
        </li>
      </ul>
    </div>
  </div>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.picker {
  position: relative;
}

.picker-panel {
  position: absolute;
  top: calc(100% + #{$space-1});
  right: 0;
  left: 0;
  z-index: 5;
  max-height: 16rem;
  overflow-y: auto;
  border: 1px solid $color-line;
  border-radius: $radius-control;
  background: $color-surface;
}

.picker-status {
  margin: 0;
  color: $color-steel;
  font-size: 0.875rem;

  &:not(:empty) {
    padding: $space-2 $space-3;
  }
}

.picker-list {
  margin: 0;
  padding: 0;
  list-style: none;
}

// Alto cómodo para tocarlo con el dedo.
.picker-option {
  display: flex;
  flex-direction: column;
  justify-content: center;
  min-height: 44px;
  padding: $space-2 $space-3;
  cursor: pointer;

  &:hover,
  &.is-active {
    background: $color-paper;
  }
}

.picker-detail {
  color: $color-steel;
  font-size: 0.875rem;
}
</style>
