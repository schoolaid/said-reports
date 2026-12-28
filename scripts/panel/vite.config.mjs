// El build mínimo de una app que usa el paquete, con lo que pide frontend/README.md.
// scripts/probar.sh lo copia a consumidor/ dentro de su copia del panel.
import tailwindcss from '@tailwindcss/vite'
import vue from '@vitejs/plugin-vue'
import { fileURLToPath } from 'node:url'
import { defineConfig } from 'vite'

const ruta = (relativa) => fileURLToPath(new URL(relativa, import.meta.url))

export default defineConfig({
  root: ruta('.'),
  plugins: [vue(), tailwindcss()],
  resolve: {
    alias: [
      {
        find: /^@\/modules\/nadota(?=\/|$)/,
        replacement: ruta('../node_modules/@schoolaid/nadota-vue/src/nadota')
      }
    ]
  },
  build: {
    outDir: ruta('./dist'),
    rollupOptions: { input: ruta('./entrada.ts') }
  }
})
