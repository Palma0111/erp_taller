import type { IconName } from '@/components/ui/icons'
import type { Permission } from '@/types/auth'

interface NavigationItemBase {
  id: string
  label: string
  icon: IconName
  /** Permiso para ver el módulo en el menú. Sin él, lo ven todos los roles. */
  permission?: Permission
}

/** Módulo disponible: navega a su ruta. */
export interface AvailableNavigationItem extends NavigationItemBase {
  status: 'available'
  routeName: string
}

/** Módulo planificado: se muestra como "Próximamente" y no navega. */
export interface UpcomingNavigationItem extends NavigationItemBase {
  status: 'upcoming'
}

export type NavigationItem = AvailableNavigationItem | UpcomingNavigationItem

export const navigationItems: readonly NavigationItem[] = [
  { id: 'dashboard', label: 'Panel', icon: 'dashboard', status: 'available', routeName: 'dashboard' },
  {
    id: 'fleet',
    label: 'Flota',
    icon: 'truck',
    status: 'available',
    routeName: 'fleet',
    permission: 'fleet.view',
  },
  {
    id: 'orders',
    label: 'Órdenes',
    icon: 'clipboard',
    status: 'available',
    routeName: 'work-orders',
    permission: 'work_orders.view',
  },
  {
    id: 'inventory',
    label: 'Inventario',
    icon: 'package',
    status: 'available',
    routeName: 'products',
    permission: 'products.view',
  },
  {
    id: 'fuel',
    label: 'Combustible',
    icon: 'fuel',
    status: 'available',
    routeName: 'fuel-tanks',
    permission: 'fuel.view',
  },
  {
    id: 'settings',
    label: 'Configuración',
    icon: 'settings',
    status: 'available',
    routeName: 'settings-workshop',
    permission: 'settings.manage',
  },
]
