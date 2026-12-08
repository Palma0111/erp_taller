<script setup lang="ts">
import { nextTick, onMounted, ref, useId, watch } from 'vue'
import AppIcon from './AppIcon.vue'

/**
 * Ventana modal sobre <dialog> nativo: el navegador atrapa el foco, lo
 * devuelve al cerrar y maneja Escape. El estado lo controla el padre con
 * `open`; el modal solo avisa con `close`.
 */
const props = withDefaults(
  defineProps<{
    open: boolean
    title: string
    size?: 'sm' | 'md'
  }>(),
  { size: 'md' },
)

const emit = defineEmits<{
  close: []
}>()

const dialog = ref<HTMLDialogElement | null>(null)
const titleId = useId()

function sync(open: boolean): void {
  const element = dialog.value
  if (!element) return
  if (open && !element.open) element.showModal()
  if (!open && element.open) element.close()
}

watch(() => props.open, sync, { flush: 'post' })
onMounted(() => sync(props.open))

// Escape: el padre decide si cierra.
function onCancel(event: Event): void {
  event.preventDefault()
  emit('close')
}

// El navegador puede cerrar el diálogo por su cuenta (p. ej. Escape repetido).
// Se avisa al padre y, si decide mantenerlo abierto, se vuelve a mostrar.
async function onNativeClose(): Promise<void> {
  if (!props.open) return
  emit('close')
  await nextTick()
  sync(props.open)
}
</script>

<template>
  <dialog
    ref="dialog"
    class="app-modal"
    :class="`app-modal-${size}`"
    :aria-labelledby="titleId"
    @cancel="onCancel"
    @close="onNativeClose"
  >
    <!-- El contenido se monta solo abierto: cada apertura empieza limpia. -->
    <div v-if="open" class="app-modal-content">
      <header class="app-modal-header">
        <h2 :id="titleId" class="app-modal-title">{{ title }}</h2>
        <button type="button" class="app-modal-close" aria-label="Cerrar" @click="emit('close')">
          <AppIcon name="close" />
        </button>
      </header>

      <div class="app-modal-body">
        <slot />
      </div>

      <footer v-if="$slots.footer" class="app-modal-footer">
        <slot name="footer" />
      </footer>
    </div>
  </dialog>
</template>

<style scoped lang="scss">
@use '@/styles/tokens' as *;

.app-modal {
  width: min(560px, calc(100vw - #{$space-6}));
  max-height: calc(100dvh - #{$space-6});
  padding: 0;
  border: 1px solid $color-line;
  border-radius: $radius-panel;
  background: $color-surface;
  color: $color-asphalt;
  // Las sombras se reservan para los modales.
  box-shadow: 0 16px 48px rgba($color-asphalt, 0.24);

  &::backdrop {
    background: rgba($color-asphalt, 0.55);
  }
}

.app-modal-sm {
  width: min(420px, calc(100vw - #{$space-6}));
}

.app-modal-content {
  display: flex;
  flex-direction: column;
  max-height: inherit;
}

.app-modal-header {
  display: flex;
  align-items: center;
  gap: $space-3;
  padding: $space-3 $space-3 $space-3 $space-5;
  border-bottom: 1px solid $color-line;
}

.app-modal-title {
  margin: 0;
  font-size: 1.125rem;
}

.app-modal-close {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 36px;
  height: 36px;
  margin-left: auto;
  padding: 0;
  border: 0;
  border-radius: $radius-control;
  background: transparent;
  color: $color-steel;

  &:hover {
    background: $color-paper;
    color: $color-asphalt;
  }

  &:focus-visible {
    outline: 2px solid $color-safety;
    outline-offset: -2px;
  }
}

.app-modal-body {
  overflow-y: auto;
  padding: $space-5;
}

.app-modal-footer {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: $space-2;
  padding: $space-3 $space-5;
  border-top: 1px solid $color-line;
  background: $color-paper;
  border-radius: 0 0 $radius-panel $radius-panel;
}
</style>
