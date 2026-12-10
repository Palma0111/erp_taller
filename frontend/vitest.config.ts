import { fileURLToPath } from 'node:url'
import { configDefaults, defineConfig, mergeConfig } from 'vitest/config'
import viteConfig from './vite.config.ts'

// Reutiliza la configuración de Vite (alias @, plugin de Vue y Sass)
// y simula el navegador con jsdom.
export default mergeConfig(
  viteConfig,
  defineConfig({
    test: {
      environment: 'jsdom',
      // Las pruebas que cargan módulos nuevos (vi.resetModules) compilan Vue y
      // SCSS dentro de la prueba; con varias corriendo a la vez superan los 5 s.
      testTimeout: 15_000,
      // Cada archivo prepara su propio jsdom (unos 20 s en Windows). Con más
      // procesos a la vez, algunos no llegan a arrancar a tiempo y la corrida
      // falla sin ejecutar sus pruebas.
      maxWorkers: 2,
      // Las fechas se muestran en la hora local; una zona fija hace que las
      // pruebas den lo mismo en cualquier máquina. Es la del taller (UTC-6).
      env: { TZ: 'America/El_Salvador' },
      include: ['src/**/__tests__/*.spec.ts'],
      exclude: [...configDefaults.exclude],
      root: fileURLToPath(new URL('./', import.meta.url)),
    },
  }),
)
