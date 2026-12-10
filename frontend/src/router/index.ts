import { createRouter, createWebHistory, type RouteLocationNormalized } from 'vue-router'
import { useAuth } from '@/composables/useAuth'
import AppLayout from '@/layouts/AppLayout.vue'
import ClientDetailView from '@/views/ClientDetailView.vue'
import ClientsView from '@/views/ClientsView.vue'
import LoginView from '@/views/LoginView.vue'
import ProductDetailView from '@/views/ProductDetailView.vue'
import ProductsView from '@/views/ProductsView.vue'
import VehicleRecordView from '@/views/VehicleRecordView.vue'
import WorkOrderDetailView from '@/views/WorkOrderDetailView.vue'
import WorkOrdersView from '@/views/WorkOrdersView.vue'
import { createAuthGuard } from './guards'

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
      path: '/login',
      name: 'login',
      component: LoginView,
      meta: { title: 'Iniciar sesión', public: true },
    },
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
        {
          path: 'ordenes',
          name: 'work-orders',
          component: WorkOrdersView,
          meta: { title: 'Órdenes de trabajo', module: 'orders' },
        },
        {
          path: 'ordenes/:id(\\d+)',
          name: 'work-order-detail',
          component: WorkOrderDetailView,
          props: idProp,
          meta: { title: 'Orden de trabajo', module: 'orders' },
        },
        {
          path: 'inventario',
          name: 'products',
          component: ProductsView,
          meta: { title: 'Inventario', module: 'inventory' },
        },
        {
          path: 'inventario/:id(\\d+)',
          name: 'product-detail',
          component: ProductDetailView,
          props: idProp,
          meta: { title: 'Producto', module: 'inventory' },
        },
      ],
    },
  ],
})

// Sin sesión no se ve ninguna vista del ERP; ver guards.ts.
router.beforeEach(createAuthGuard(useAuth()))

router.afterEach((to) => {
  document.title = to.meta.title ? `${to.meta.title} · ${APP_NAME}` : APP_NAME
})

export default router
