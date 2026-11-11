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
      // Network calls only through src/api/ (02-CONVENTIONS, STANDARDS §5.3).
      'no-restricted-globals': [
        'error',
        { name: 'fetch', message: 'Call the API only through src/api/.' },
        { name: 'XMLHttpRequest', message: 'Call the API only through src/api/.' },
      ],
    },
  },

  {
    name: 'app/api-layer',
    files: ['src/api/**/*.ts'],
    rules: { 'no-restricted-globals': 'off' },
  },

  {
    name: 'app/tests',
    files: ['**/*.spec.ts'],
    rules: { 'no-restricted-globals': 'off' },
  },

  skipFormatting,
)
