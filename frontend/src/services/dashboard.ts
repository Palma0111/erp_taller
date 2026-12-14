import { http } from './http'
import type { Resource } from '@/types/api'
import type { Dashboard } from '@/types/dashboard'

export async function getDashboard(): Promise<Dashboard> {
  const { data } = await http.get<Resource<Dashboard>>('/dashboard')
  return data.data
}
