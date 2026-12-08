import axios from 'axios'
import { toApiError } from './apiError'

const baseURL = import.meta.env.VITE_API_BASE_URL

if (!baseURL) {
  throw new Error('Falta la variable VITE_API_BASE_URL. Copia .env.example a .env.')
}

/**
 * Cliente HTTP único para hablar con la API del backend.
 * Todos los servicios de la aplicación deben usar esta instancia.
 */
export const http = axios.create({
  baseURL,
  timeout: 30_000,
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
})

// Toda petición fallida se rechaza con un ApiError con mensaje en español.
http.interceptors.response.use(
  (response) => response,
  (error: unknown) => Promise.reject(toApiError(error)),
)
