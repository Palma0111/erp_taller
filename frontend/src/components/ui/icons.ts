/**
 * Íconos propios en una cuadrícula de 24 × 24, dibujados con trazo.
 * Cada ícono es una lista de trazados SVG (atributo d).
 */
export const icons = {
  nut: [
    'M12 2.5l8.25 4.75v9.5L12 21.5l-8.25-4.75v-9.5z',
    'M9 12a3 3 0 1 0 6 0a3 3 0 1 0 -6 0',
  ],
  dashboard: ['M4 4h7v7H4z', 'M13 4h7v4h-7z', 'M13 10h7v10h-7z', 'M4 13h7v7H4z'],
  users: [
    'M5 8a4 4 0 1 0 8 0a4 4 0 1 0 -8 0',
    'M2.5 20.5v-1a5.5 5.5 0 0 1 5.5-5.5h2a5.5 5.5 0 0 1 5.5 5.5v1',
    'M16 4.3a4 4 0 0 1 0 7.4',
    'M21.5 20.5v-1a5.5 5.5 0 0 0-3.5-5.1',
  ],
  clipboard: ['M9 3h6v3H9z', 'M7 4.5H5v16.5h14V4.5h-2', 'M8.5 11h7', 'M8.5 15h7', 'M8.5 19h4'],
  package: ['M3.5 7.5L12 3.5l8.5 4v9L12 20.5l-8.5-4z', 'M3.5 7.5L12 11.5l8.5-4', 'M12 11.5v9'],
  settings: [
    'M4 7h9',
    'M17 7h3',
    'M13 7a2 2 0 1 0 4 0a2 2 0 1 0 -4 0',
    'M4 17h3',
    'M11 17h9',
    'M7 17a2 2 0 1 0 4 0a2 2 0 1 0 -4 0',
  ],
  menu: ['M4 6h16', 'M4 12h16', 'M4 18h16'],
  close: ['M6 6l12 12', 'M18 6L6 18'],
  plus: ['M12 5v14', 'M5 12h14'],
  edit: ['M4 20h4L19 9l-4-4L4 16z', 'M13.5 6.5l4 4'],
  trash: ['M4 7h16', 'M10 11v6', 'M14 11v6', 'M6 7l1 13h10l1-13', 'M9 7V4h6v3'],
  search: ['M4 11a7 7 0 1 0 14 0a7 7 0 1 0 -14 0', 'M16 16l4.5 4.5'],
  'arrow-left': ['M19 12H5', 'M11 6l-6 6 6 6'],
  'chevron-left': ['M15 6l-6 6 6 6'],
  'chevron-right': ['M9 6l6 6-6 6'],
  logout: ['M14 4h5v16h-5', 'M10 8l-4 4 4 4', 'M6 12h10'],
  // Entrada de piezas: flecha que baja a una bandeja.
  'stock-in': ['M12 3v11', 'M7.5 9.5L12 14l4.5-4.5', 'M4 14v6h16v-6'],
  // Ajuste por conteo: lista con marcas.
  'stock-count': ['M9 6h11', 'M9 12h11', 'M9 18h11', 'M4 6l1 1 2-2', 'M4 12l1 1 2-2', 'M4 18l1 1 2-2'],
  power: ['M12 3v8', 'M7 6.3a7.5 7.5 0 1 0 10 0'],
  lock: ['M5.5 11h13v9.5h-13z', 'M8.5 11V8a3.5 3.5 0 0 1 7 0v3'],
  user: ['M8 7.5a4 4 0 1 0 8 0a4 4 0 1 0 -8 0', 'M5 20.5a7 7 0 0 1 14 0'],
  // Combustible: bomba con su manguera.
  fuel: [
    'M5 20.5V5a1.5 1.5 0 0 1 1.5-1.5h6A1.5 1.5 0 0 1 14 5v15.5',
    'M3.5 20.5h12',
    'M7.5 7h4v3.5h-4z',
    'M14 9h2.5l2 2v6.25a1.25 1.25 0 0 1-2.5 0V14H14',
  ],
  // Flota: camión de carga con su cabina.
  truck: [
    'M2.5 5.5h11.5v11H2.5z',
    'M14 9h4l3.5 3.5v4H14',
    'M4.5 18.5a2 2 0 1 0 4 0a2 2 0 1 0 -4 0',
    'M15 18.5a2 2 0 1 0 4 0a2 2 0 1 0 -4 0',
  ],
  // Sincronizar: dos flechas en círculo.
  refresh: ['M19.5 12a7.5 7.5 0 0 1-13 5.1', 'M4.5 12a7.5 7.5 0 0 1 13-5.1', 'M17.5 3v4h-4', 'M6.5 21v-4h4'],
} as const satisfies Record<string, readonly string[]>

export type IconName = keyof typeof icons
