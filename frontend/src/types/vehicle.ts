/** Resumen del cliente dueño, incluido en el detalle y la búsqueda del vehículo. */
export interface VehicleOwner {
  id: number
  name: string
  phone: string
}

/** Vehículo tal como lo devuelve la API (VehicleResource). */
export interface Vehicle {
  id: number
  client_id: number
  plate: string
  brand: string
  model: string
  color: string
  year: number
  mileage: number
  vin: string | null
  /** Solo viene en el detalle y en la búsqueda por placa. */
  client?: VehicleOwner
  created_at: string
  updated_at: string
}

/**
 * Datos que se envían al crear o reemplazar (PUT) un vehículo.
 * Año y kilometraje admiten null para que la API responda con su validación.
 */
export interface VehiclePayload {
  client_id: number
  plate: string
  brand: string
  model: string
  color: string
  year: number | null
  mileage: number | null
  vin: string | null
}
