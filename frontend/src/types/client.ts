/** Cliente tal como lo devuelve la API (ClientResource). */
export interface Client {
  id: number
  name: string
  phone: string
  email: string | null
  address: string | null
  notes: string | null
  created_at: string
  updated_at: string
}

/** Datos que se envían al crear o reemplazar (PUT) un cliente. La API los valida. */
export interface ClientPayload {
  name: string
  phone: string
  email: string | null
  address: string | null
  notes: string | null
}
