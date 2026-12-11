/** Datos del taller (GET /settings/workshop). NIT y NRC llegan solo con dígitos. */
export interface WorkshopSettings {
  trade_name: string | null
  legal_name: string | null
  nit: string | null
  nrc: string | null
  economic_activity: string | null
  address: string | null
  phone: string | null
  email: string | null
  /** Ya tiene nombre comercial. */
  configured: boolean
  updated_at: string | null
  updated_by: { id: number; name: string } | null
}

/** Reemplazo completo de los datos del taller: lo vacío va como null. */
export interface WorkshopSettingsPayload {
  trade_name: string
  legal_name: string | null
  nit: string | null
  nrc: string | null
  economic_activity: string | null
  address: string | null
  phone: string | null
  email: string | null
}
