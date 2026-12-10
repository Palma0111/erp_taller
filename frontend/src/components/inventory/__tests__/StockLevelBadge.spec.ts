import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import StockLevelBadge from '../StockLevelBadge.vue'

function setup(isActive: boolean, lowStock: boolean) {
  return mount(StockLevelBadge, { props: { product: { is_active: isActive, low_stock: lowStock } } })
}

describe('StockLevelBadge', () => {
  it('avisa cuando la existencia está en el mínimo o por debajo', () => {
    expect(setup(true, true).text()).toBe('Bajo mínimo')
  })

  it('un producto desactivado se marca así, aunque esté bajo mínimo', () => {
    expect(setup(false, true).text()).toBe('Desactivado')
  })

  it('no muestra nada si no hay qué avisar', () => {
    expect(setup(true, false).find('.stock-badge').exists()).toBe(false)
  })
})
