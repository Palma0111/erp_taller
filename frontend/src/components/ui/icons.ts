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
} as const satisfies Record<string, readonly string[]>

export type IconName = keyof typeof icons
