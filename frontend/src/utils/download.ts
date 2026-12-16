/** Guarda un archivo que llegó de la API, con ese nombre. */
export function downloadBlob(blob: Blob, filename: string): void {
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = filename
  link.click()
  // La descarga ya tomó el contenido; se libera en el siguiente turno.
  setTimeout(() => URL.revokeObjectURL(url))
}
