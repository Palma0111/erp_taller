import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { signInAs } from '@/composables/__tests__/session'
import router from '@/router'
import type { Role } from '@/types/auth'
import ModuleLink from '../ModuleLink.vue'

async function mountAs(role: Role, name: string) {
  await signInAs(role)
  return mount(ModuleLink, {
    props: { to: { name, params: { id: 7 } } },
    slots: { default: 'Ver' },
    global: { plugins: [router] },
  })
}

describe('ModuleLink', () => {
  it('enlaza si el rol puede abrir la ruta', async () => {
    const wrapper = await mountAs('reception', 'work-order-detail')

    expect(wrapper.get('a').attributes('href')).toBe('/ordenes/7')
  })

  it.each<[Role, string]>([
    ['mechanic', 'product-detail'],
    ['inventory_manager', 'work-order-detail'],
    ['fuel_dispatcher', 'work-order-detail'],
    ['reception', 'fuel-tank-detail'],
  ])('%s ve %s como texto', async (role, name) => {
    const wrapper = await mountAs(role, name)

    expect(wrapper.find('a').exists()).toBe(false)
    expect(wrapper.text()).toBe('Ver')
  })
})
