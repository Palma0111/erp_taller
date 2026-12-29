import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import NotFoundView from '@/views/NotFoundView.vue'
import router from '..'

describe('rutas: página no encontrada', () => {
  it.each(['/no-existe', '/combustible/despachos/nuevo', '/flota/abc', '/ordenes/1/otra'])(
    '%s muestra «Página no encontrada» dentro del ERP',
    (path) => {
      const route = router.resolve(path)

      expect(route.name).toBe('not-found')
      expect(route.matched).toHaveLength(2)
      // Sin sesión pasa por el login, y la ve cualquier rol.
      expect(route.meta.public).toBeUndefined()
      expect(route.meta.permission).toBeUndefined()
    },
  )

  it.each([
    ['/', 'dashboard'],
    ['/login', 'login'],
    ['/combustible/despachos/1', 'fuel-dispatch-detail'],
  ])('%s sigue llevando a su vista', (path, name) => {
    expect(router.resolve(path).name).toBe(name)
  })

  it('explica qué pasó y lleva al inicio', () => {
    const wrapper = mount(NotFoundView, { global: { plugins: [router] } })

    expect(wrapper.get('h1').text()).toBe('Esta página no existe')
    expect(wrapper.get('a').attributes('href')).toBe('/')
  })
})
