import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { listClients } from '@/services/clients'
import type { Paginated } from '@/types/api'
import type { Client } from '@/types/client'
import ClientsView from '../ClientsView.vue'

vi.mock('@/services/clients', () => ({
  listClients: vi.fn(),
  createClient: vi.fn(),
  updateClient: vi.fn(),
  deleteClient: vi.fn(),
}))

const listClientsMock = vi.mocked(listClients)

function client(id: number, name: string): Client {
  return {
    id,
    name,
    phone: '+50370000000',
    email: null,
    address: null,
    notes: null,
    created_at: '2026-12-08T15:10:36+00:00',
    updated_at: '2026-12-08T15:10:36+00:00',
  }
}

function page(data: Client[]): Paginated<Client> {
  return {
    data,
    meta: {
      current_page: 1,
      last_page: 1,
      per_page: 15,
      total: data.length,
      from: data.length ? 1 : null,
      to: data.length || null,
    },
  }
}

async function setup(url = '/clientes') {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/clientes', name: 'clients', component: ClientsView },
      { path: '/clientes/:id', name: 'client-detail', component: { render: () => null } },
    ],
  })
  await router.push(url)
  await router.isReady()

  const wrapper = mount(ClientsView, { global: { plugins: [router] } })
  await flushPromises()
  return { router, wrapper }
}

describe('ClientsView: búsqueda', () => {
  beforeEach(() => {
    listClientsMock.mockReset()
    listClientsMock.mockResolvedValue(page([client(1, 'Lucía Pereira')]))
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('carga la búsqueda y la página que vienen en la URL', async () => {
    const { wrapper } = await setup('/clientes?buscar=ana&pagina=2')

    expect(listClientsMock).toHaveBeenLastCalledWith(2, 'ana')
    expect((wrapper.get('#client-search-input').element as HTMLInputElement).value).toBe('ana')
  })

  it('espera a que se deje de escribir y vuelve a la primera página', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
    const { router, wrapper } = await setup('/clientes?pagina=3')
    listClientsMock.mockClear()

    await wrapper.get('#client-search-input').setValue('luc')
    vi.advanceTimersByTime(299)
    await flushPromises()
    expect(router.currentRoute.value.query.buscar).toBeUndefined()
    expect(listClientsMock).not.toHaveBeenCalled()

    vi.advanceTimersByTime(1)
    await flushPromises()
    expect(router.currentRoute.value.query).toEqual({ buscar: 'luc' })
    expect(listClientsMock).toHaveBeenLastCalledWith(1, 'luc')
  })

  it('busca de inmediato al presionar Enter', async () => {
    const { router, wrapper } = await setup()

    await wrapper.get('#client-search-input').setValue('  7221  ')
    await wrapper.get('form[role="search"]').trigger('submit')
    await flushPromises()

    expect(router.currentRoute.value.query.buscar).toBe('7221')
    expect(listClientsMock).toHaveBeenLastCalledWith(1, '7221')
  })

  it('al borrar el término quita la búsqueda de la URL', async () => {
    const { router, wrapper } = await setup('/clientes?buscar=luc')

    await wrapper.get('#client-search-input').setValue('')
    await wrapper.get('form[role="search"]').trigger('submit')
    await flushPromises()

    expect(router.currentRoute.value.query.buscar).toBeUndefined()
    expect(listClientsMock).toHaveBeenLastCalledWith(1, '')
  })

  it('distingue "sin resultados" de "sin clientes"', async () => {
    listClientsMock.mockResolvedValue(page([]))

    const searching = await setup('/clientes?buscar=zacarias')
    expect(searching.wrapper.text()).toContain('Ningún cliente coincide con "zacarias".')

    const empty = await setup('/clientes')
    expect(empty.wrapper.text()).toContain('Aún no hay clientes registrados.')
  })

  it('el campo sigue a la URL al ir atrás o adelante', async () => {
    const { router, wrapper } = await setup('/clientes?buscar=luc')

    await router.push('/clientes?buscar=ana')
    await flushPromises()

    expect((wrapper.get('#client-search-input').element as HTMLInputElement).value).toBe('ana')
  })
})
