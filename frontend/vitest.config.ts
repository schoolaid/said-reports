import { fileURLToPath, URL } from 'node:url'
import { defineConfig } from 'vitest/config'
import vue from '@vitejs/plugin-vue'

/**
 * Las pruebas del paquete. `@/modules/nadota` apunta al paquete de nadota instalado, igual que el
 * alias de la app anfitriona.
 */
export default defineConfig({
  // Un módulo bajo test puede arrastrar un .vue por su cadena de imports.
  plugins: [vue()],
  test: {
    environment: 'node',
    include: ['src/**/*.spec.ts'],
  },
  resolve: {
    alias: {
      '@/modules/nadota': fileURLToPath(new URL('./node_modules/@schoolaid/nadota-vue/src/nadota', import.meta.url)),
    },
  },
})
