import { createRouter, createWebHistory, type RouteLocationNormalized } from 'vue-router'
import AppLayout from '@/layouts/AppLayout.vue'
import ClientDetailView from '@/views/ClientDetailView.vue'
import ClientsView from '@/views/ClientsView.vue'
import VehicleRecordView from '@/views/VehicleRecordView.vue'

declare module 'vue-router' {
  interface RouteMeta {
    /** Título de la vista; se usa en la pestaña del navegador. */
    title?: string
    /** Módulo de la sidebar que queda marcado como activo. */
    module?: string
    /** Se ve sin sesión, como el login. Por defecto, toda ruta exige sesión. */
    public?: boolean
  }
}

const APP_NAME = 'ERP Taller'

// Los ids de ruta solo aceptan dígitos, así que la conversión es segura.
const idProp = (route: RouteLocationNormalized) => ({ id: Number(route.params.id) })

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    {
      path: '/',
      component: AppLayout,
      children: [
        { path: '', redirect: { name: 'clients' } },
        {
          path: 'clientes',
          name: 'clients',
          component: ClientsView,
          meta: { title: 'Clientes', module: 'clients' },
        },
        {
          path: 'clientes/:id(\\d+)',
          name: 'client-detail',
          component: ClientDetailView,
          props: idProp,
          meta: { title: 'Cliente', module: 'clients' },
        },
        {
          path: 'vehiculos/:id(\\d+)',
          name: 'vehicle-record',
          component: VehicleRecordView,
          props: idProp,
          meta: { title: 'Expediente del vehículo', module: 'clients' },
        },
      ],
    },
  ],
})

router.afterEach((to) => {
  document.title = to.meta.title ? `${to.meta.title} · ${APP_NAME}` : APP_NAME
})

export default router
