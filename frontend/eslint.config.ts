import { defineConfigWithVueTs, vueTsConfigs } from '@vue/eslint-config-typescript'
import pluginVue from 'eslint-plugin-vue'

/**
 * El lint del paquete solo comprueba que el código se lee (parser de Vue y TypeScript); el estilo es
 * el de la app anfitriona. La frontera la vigila `src/core/__tests__/frontera.spec.ts`.
 */
export default defineConfigWithVueTs(
  {
    name: 'reports/files',
    files: ['src/**/*.{ts,vue}'],
    // El código trae `eslint-disable` de reglas de la app que aquí no corren.
    linterOptions: { reportUnusedDisableDirectives: 'off' },
  },
  ...pluginVue.configs['flat/base'],
  vueTsConfigs.base,
)
