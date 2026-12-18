import { describe, expect, it } from 'vitest'
import { userWithRole } from '@/composables/__tests__/session'
import { navigationItems } from '@/config/navigation'
import type { Role } from '@/types/auth'
import router from '..'

/** Lo que cada rol puede abrir, escrito a mano para comprobar las rutas reales. */
const OPENS: Record<string, readonly Role[]> = {
  '/': ['reception', 'mechanic', 'inventory_manager', 'fuel_dispatcher'],
  '/clientes': ['reception'],
  '/clientes/1': ['reception'],
  '/vehiculos/1': ['reception', 'mechanic'],
  '/ordenes': ['reception', 'mechanic'],
  '/ordenes/1': ['reception', 'mechanic'],
  '/inventario': ['reception', 'inventory_manager'],
  '/inventario/1': ['reception', 'inventory_manager'],
  '/combustible/flota': ['inventory_manager', 'fuel_dispatcher'],
  '/combustible/flota/1': ['inventory_manager', 'fuel_dispatcher'],
  '/combustible/conductores': ['inventory_manager', 'fuel_dispatcher'],
  '/combustible/tanques': ['inventory_manager', 'fuel_dispatcher'],
  '/combustible/tanques/1': ['inventory_manager', 'fuel_dispatcher'],
  '/combustible/despachos': ['inventory_manager', 'fuel_dispatcher'],
  '/combustible/despachos/1': ['inventory_manager', 'fuel_dispatcher'],
  '/combustible/despachar': ['fuel_dispatcher'],
  '/combustible/reportes': ['inventory_manager', 'fuel_dispatcher'],
  '/combustible/sincronizaciones': ['inventory_manager', 'fuel_dispatcher'],
  '/configuracion/usuarios': [],
  '/mi-cuenta': ['reception', 'mechanic', 'inventory_manager', 'fuel_dispatcher'],
}

function opens(role: Role, path: string): boolean {
  const permission = router.resolve(path).meta.permission
  return !permission || userWithRole(role).permissions.includes(permission)
}

describe('rutas: módulos por rol', () => {
  it.each(Object.entries(OPENS))('%s', (path, roles) => {
    const all: Role[] = ['reception', 'mechanic', 'inventory_manager', 'fuel_dispatcher']

    expect(all.filter((role) => opens(role, path))).toEqual(roles)
    expect(opens('admin', path)).toBe(true)
  })

  it('el menú pide el mismo permiso que la ruta a la que lleva', () => {
    for (const item of navigationItems) {
      if (item.status !== 'available') continue
      expect(router.resolve({ name: item.routeName }).meta.permission, item.id).toBe(item.permission)
    }
  })
})
