import { http } from './http'
import type { Resource } from '@/types/api'
import type { WorkshopSettings, WorkshopSettingsPayload } from '@/types/settings'

export async function getWorkshopSettings(): Promise<WorkshopSettings> {
  const { data } = await http.get<Resource<WorkshopSettings>>('/settings/workshop')
  return data.data
}

export async function updateWorkshopSettings(
  payload: WorkshopSettingsPayload,
): Promise<WorkshopSettings> {
  const { data } = await http.put<Resource<WorkshopSettings>>('/settings/workshop', payload)
  return data.data
}
