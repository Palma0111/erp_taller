import type { IconName } from '@/components/ui/icons'

interface NavigationItemBase {
  id: string
  label: string
  icon: IconName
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
  { id: 'dashboard', label: 'Panel', icon: 'dashboard', status: 'upcoming' },
  { id: 'clients', label: 'Clientes', icon: 'users', status: 'available', routeName: 'clients' },
  {
    id: 'orders',
    label: 'Órdenes',
    icon: 'clipboard',
    status: 'available',
    routeName: 'work-orders',
  },
  {
    id: 'inventory',
    label: 'Inventario',
    icon: 'package',
    status: 'available',
    routeName: 'products',
  },
  { id: 'settings', label: 'Configuración', icon: 'settings', status: 'upcoming' },
]
