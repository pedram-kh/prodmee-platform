import { globalIgnores } from 'eslint/config'
import { defineConfigWithVueTs, vueTsConfigs } from '@vue/eslint-config-typescript'
import pluginVue from 'eslint-plugin-vue'
import skipFormatting from 'eslint-config-prettier/flat'

export default defineConfigWithVueTs(
  {
    name: 'app/files-to-lint',
    files: ['**/*.{vue,ts,mts,tsx}'],
  },

  // src/api/generated/ is written by `npm run api:generate` and checked by the contract job,
  // not by lint (P0-02, D4).
  globalIgnores(['**/dist/**', '**/dist-ssr/**', '**/coverage/**', 'src/api/generated/**']),

  ...pluginVue.configs['flat/recommended'],
  vueTsConfigs.recommended,

  {
    name: 'app/i18n-and-api-rules',
    files: ['src/**/*.{vue,ts}'],
    rules: {
      // Every user-facing string goes through i18n (CLAUDE.md §5).
      'vue/no-bare-strings-in-template': 'error',
      // No static inline styles: Vue may stringify static template runs into HTML, which the
      // strict CSP (style-src 'self') would block. Dynamic values go through :style custom
      // properties (P1-03, inventory I4).
      'vue/no-static-inline-styles': ['error', { allowBinding: true }],
      // Network calls only through src/api/ (02-CONVENTIONS, STANDARDS §5.3).
      'no-restricted-globals': [
        'error',
        { name: 'fetch', message: 'Call the API only through src/api/.' },
        { name: 'XMLHttpRequest', message: 'Call the API only through src/api/.' },
      ],
    },
  },

  {
    // The component gallery is a development tool, absent from production and not translated
    // (P1-03, P13 = A).
    name: 'app/gallery',
    files: ['src/shared/design-system/gallery/**/*.vue'],
    rules: { 'vue/no-bare-strings-in-template': 'off' },
  },

  {
    name: 'app/api-layer',
    files: ['src/api/**/*.ts'],
    rules: { 'no-restricted-globals': 'off' },
  },

  {
    name: 'app/tests',
    files: ['**/*.spec.ts', 'e2e/**/*.ts'],
    rules: { 'no-restricted-globals': 'off' },
  },

  skipFormatting,
)
