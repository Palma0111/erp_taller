<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink, useRouter, type RouteLocationRaw } from 'vue-router'
import { usePermissions } from '@/composables/usePermissions'

/**
 * Enlace a otro módulo. Si el rol no puede abrir esa ruta (meta.permission),
 * se muestra el mismo contenido como texto, para no llevar a «Sin acceso».
 */
const props = defineProps<{
  to: RouteLocationRaw
}>()

const router = useRouter()
const { can } = usePermissions()

const allowed = computed(() => {
  const permission = router.resolve(props.to).meta.permission
  return !permission || can(permission)
})
</script>

<template>
  <RouterLink v-if="allowed" :to="to"><slot /></RouterLink>
  <span v-else><slot /></span>
</template>
