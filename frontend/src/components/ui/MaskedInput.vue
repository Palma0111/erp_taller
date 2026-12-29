<script setup lang="ts">
import { nextTick, ref, watch } from 'vue'
import type { InputMask } from '@/utils/inputMasks'

/**
 * Campo de texto con máscara: muestra el valor con formato y entrega el valor
 * limpio en v-model. Los demás atributos (id, class, inputmode…) pasan al input.
 */
const props = defineProps<{
  modelValue: string | number
  mask: InputMask
}>()

const emit = defineEmits<{
  'update:modelValue': [value: string]
}>()

const text = ref(props.mask.format(String(props.modelValue)))

// Solo cambios hechos desde fuera: lo que se escribe aquí ya tiene su texto.
watch(
  () => String(props.modelValue),
  (value) => {
    if (value !== props.mask.clean(text.value)) text.value = props.mask.format(value)
  },
)

/** Posición en el texto con formato que deja `count` caracteres limpios a la izquierda. */
function caretAfter(formatted: string, count: number): number {
  let position = 0
  while (position < formatted.length && props.mask.clean(formatted.slice(0, position)).length < count) {
    position++
  }
  return position
}

function apply(input: HTMLInputElement, raw: string, rawCaret: number, deletingForward = false): void {
  const previous = props.mask.clean(text.value)
  const value = props.mask.clean(raw)
  const formatted = props.mask.format(value)
  let caret = caretAfter(formatted, props.mask.clean(raw.slice(0, rawCaret)).length)
  // Suprimir sobre un separador no quita nada: se salta, para no quedar atascado.
  if (deletingForward && value === previous) caret++

  text.value = formatted
  if (input.value !== formatted) input.value = formatted
  if (document.activeElement === input) input.setSelectionRange(caret, caret)
  if (value !== previous) emit('update:modelValue', value)
}

// El evento input no dice qué tecla lo causó.
let lastKey = ''

function onKeydown(event: KeyboardEvent): void {
  lastKey = event.code
}

function onInput(event: Event): void {
  const input = event.target as HTMLInputElement
  const code = lastKey
  lastKey = ''
  const { data = null, inputType = '', isComposing = false } = event as InputEvent

  // Reescribir el campo a media composición (teclados de Android) duplica letras.
  if (isComposing) {
    text.value = input.value
    emit('update:modelValue', props.mask.clean(input.value))
    return
  }

  let raw = input.value
  let caret = input.selectionStart ?? raw.length
  if (inputType === 'insertText' && data && raw.slice(0, caret).endsWith(data)) {
    const before = raw.slice(0, caret - data.length)
    const after = raw.slice(caret)
    // Un dictado o una sugerencia del teclado entra completo, como al pegar.
    const inserted =
      data.length === 1 ? props.mask.typed?.(data, before + after, code) : props.mask.pasted?.(data)
    raw = before + (inserted ?? data) + after
    caret = before.length + (inserted ?? data).length
  }
  apply(input, raw, caret, inputType === 'deleteContentForward')
}

function onCompositionEnd(event: CompositionEvent): void {
  const input = event.target as HTMLInputElement
  // Algunos navegadores emiten el último input después de este evento.
  void nextTick(() => apply(input, input.value, input.selectionStart ?? input.value.length))
}

// Se pega a mano para interpretar el texto completo y que maxlength no lo
// corte antes de quitarle los separadores.
function onPaste(event: ClipboardEvent): void {
  const input = event.target as HTMLInputElement
  if (!event.clipboardData || input.readOnly || input.disabled) return
  event.preventDefault()

  const clipboard = event.clipboardData.getData('text')
  const pasted = props.mask.pasted?.(clipboard) ?? clipboard
  const before = input.value.slice(0, input.selectionStart ?? input.value.length) + pasted
  const after = input.value.slice(input.selectionEnd ?? input.value.length)
  apply(input, before + after, before.length)
}
</script>

<template>
  <input
    type="text"
    :value="text"
    @keydown="onKeydown"
    @input="onInput"
    @compositionend="onCompositionEnd"
    @paste="onPaste"
  />
</template>
