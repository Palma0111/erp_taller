import { createRouter, createWebHistory, type RouteLocationNormalized } from 'vue-router'
import { useAuth } from '@/composables/useAuth'
import AppLayout from '@/layouts/AppLayout.vue'
import AccountView from '@/views/AccountView.vue'
import DashboardView from '@/views/DashboardView.vue'
import ForbiddenView from '@/views/ForbiddenView.vue'
import NotFoundView from '@/views/NotFoundView.vue'
import DriversView from '@/views/fleet/DriversView.vue'
import FleetSectionView from '@/views/fleet/FleetSectionView.vue'
import FleetSyncRunsView from '@/views/fleet/FleetSyncRunsView.vue'
import FleetVehicleDetailView from '@/views/fleet/FleetVehicleDetailView.vue'
import FleetView from '@/views/fleet/FleetView.vue'
import FuelDispatchCreateView from '@/views/fuel/FuelDispatchCreateView.vue'
import FuelDispatchDetailView from '@/views/fuel/FuelDispatchDetailView.vue'
import FuelDispatchesView from '@/views/fuel/FuelDispatchesView.vue'
import FuelReportsView from '@/views/fuel/FuelReportsView.vue'
import FuelTankDetailView from '@/views/fuel/FuelTankDetailView.vue'
import FuelTanksView from '@/views/fuel/FuelTanksView.vue'
import FuelView from '@/views/fuel/FuelView.vue'
import LoginView from '@/views/LoginView.vue'
import ProductDetailView from '@/views/ProductDetailView.vue'
import ProductsView from '@/views/ProductsView.vue'
import SettingsView from '@/views/settings/SettingsView.vue'
import UsersView from '@/views/settings/UsersView.vue'
import WorkshopSettingsView from '@/views/settings/WorkshopSettingsView.vue'
import WorkOrderDetailView from '@/views/WorkOrderDetailView.vue'
import WorkOrdersView from '@/views/WorkOrdersView.vue'
import { createAuthGuard, FORBIDDEN_ROUTE, NOT_FOUND_ROUTE } from './guards'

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
        {
          path: '',
          name: 'dashboard',
          component: DashboardView,
          meta: { title: 'Panel', module: 'dashboard' },
        },
        {
          // Las pestañas heredan el permiso de ver; cada acción pide el suyo.
          path: 'flota',
          component: FleetSectionView,
          meta: { module: 'fleet', permission: 'fleet.view' },
          children: [
            {
              path: '',
              name: 'fleet',
              component: FleetView,
              meta: { title: 'Flota' },
            },
            {
              path: 'conductores',
              name: 'fleet-drivers',
              component: DriversView,
              meta: { title: 'Conductores' },
            },
            {
              path: 'sincronizaciones',
              name: 'fleet-sync-runs',
              component: FleetSyncRunsView,
              meta: { title: 'Sincronizaciones de la flota' },
            },
          ],
        },
        {
          path: 'flota/:id(\\d+)',
          name: 'fleet-vehicle-detail',
          component: FleetVehicleDetailView,
          props: idProp,
          meta: { title: 'Vehículo de la flota', module: 'fleet', permission: 'fleet.view' },
        },
        {
          path: 'ordenes',
          name: 'work-orders',
          component: WorkOrdersView,
          meta: { title: 'Órdenes de trabajo', module: 'orders', permission: 'work_orders.view' },
        },
        {
          path: 'ordenes/:id(\\d+)',
          name: 'work-order-detail',
          component: WorkOrderDetailView,
          props: idProp,
          meta: { title: 'Orden de trabajo', module: 'orders', permission: 'work_orders.view' },
        },
        {
          path: 'inventario',
          name: 'products',
          component: ProductsView,
          meta: { title: 'Inventario', module: 'inventory', permission: 'products.view' },
        },
        {
          path: 'inventario/:id(\\d+)',
          name: 'product-detail',
          component: ProductDetailView,
          props: idProp,
          meta: { title: 'Producto', module: 'inventory', permission: 'products.view' },
        },
        {
          // Las pestañas heredan el permiso de ver; cada acción pide el suyo.
          path: 'combustible',
          component: FuelView,
          meta: { module: 'fuel', permission: 'fuel.view' },
          children: [
            { path: '', redirect: { name: 'fuel-tanks' } },
            {
              path: 'tanques',
              name: 'fuel-tanks',
              component: FuelTanksView,
              meta: { title: 'Tanques de combustible' },
            },
            {
              path: 'despachos',
              name: 'fuel-dispatches',
              component: FuelDispatchesView,
              meta: { title: 'Despachos de combustible' },
            },
            {
              path: 'reportes',
              name: 'fuel-reports',
              component: FuelReportsView,
              meta: { title: 'Reportes de combustible' },
            },
          ],
        },
        {
          path: 'combustible/despachar',
          name: 'fuel-dispatch-create',
          component: FuelDispatchCreateView,
          meta: { title: 'Despachar combustible', module: 'fuel', permission: 'fuel.dispatch' },
        },
        {
          path: 'combustible/despachos/:id(\\d+)',
          name: 'fuel-dispatch-detail',
          component: FuelDispatchDetailView,
          props: idProp,
          meta: { title: 'Despacho de combustible', module: 'fuel', permission: 'fuel.view' },
        },
        {
          path: 'combustible/tanques/:id(\\d+)',
          name: 'fuel-tank-detail',
          component: FuelTankDetailView,
          props: idProp,
          meta: { title: 'Tanque de combustible', module: 'fuel', permission: 'fuel.view' },
        },
        {
          // Solo el administrador: cada pestaña pide su permiso.
          path: 'configuracion',
          component: SettingsView,
          meta: { module: 'settings' },
          children: [
            { path: '', redirect: { name: 'settings-workshop' } },
            {
              path: 'taller',
              name: 'settings-workshop',
              component: WorkshopSettingsView,
              meta: { title: 'Datos del taller', permission: 'settings.manage' },
            },
            {
              path: 'usuarios',
              name: 'settings-users',
              component: UsersView,
              meta: { title: 'Usuarios', permission: 'users.manage' },
            },
          ],
        },
        {
          path: 'mi-cuenta',
          name: 'account',
          component: AccountView,
          meta: { title: 'Mi cuenta', module: 'account' },
        },
        {
          path: 'sin-acceso',
          name: FORBIDDEN_ROUTE,
          component: ForbiddenView,
          meta: { title: 'Sin acceso' },
        },
        {
          // Cualquier otra dirección, para no dejar la página en blanco.
          path: ':pathMatch(.*)*',
          name: NOT_FOUND_ROUTE,
          component: NotFoundView,
          meta: { title: 'Página no encontrada' },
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
