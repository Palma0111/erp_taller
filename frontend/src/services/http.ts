import axios from 'axios'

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
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
})
