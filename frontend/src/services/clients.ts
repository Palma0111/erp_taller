import { http } from './http'
import type { Paginated, Resource } from '@/types/api'
import type { Client, ClientPayload } from '@/types/client'

/** Busca por nombre o por los dígitos del teléfono; sin término, lista todo. */
export async function listClients(page = 1, search = ''): Promise<Paginated<Client>> {
  const { data } = await http.get<Paginated<Client>>('/clients', {
    params: { page, search: search || undefined },
  })
  return data
}

export async function getClient(id: number): Promise<Client> {
  const { data } = await http.get<Resource<Client>>(`/clients/${id}`)
  return data.data
}

export async function createClient(payload: ClientPayload): Promise<Client> {
  const { data } = await http.post<Resource<Client>>('/clients', payload)
  return data.data
}

export async function updateClient(id: number, payload: ClientPayload): Promise<Client> {
  const { data } = await http.put<Resource<Client>>(`/clients/${id}`, payload)
  return data.data
}

export async function deleteClient(id: number): Promise<void> {
  await http.delete(`/clients/${id}`)
}
