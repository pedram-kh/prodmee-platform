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

  {
    // An assertion that is not awaited (expect.poll, .resolves, a web-first assertion) checks
    // nothing in time and fails at random (CH-005, CI run 46019887437; the bug from CH-001 9c87759).
    // Type-aware, so it runs on the tests only.
    name: 'app/tests-awaited',
    files: ['**/*.spec.ts', 'e2e/**/*.ts'],
    rules: { '@typescript-eslint/no-floating-promises': 'error' },
  },

  {
    // A type-aware rule turns on TypeScript's project service for every .ts and .vue file
    // (defineConfigWithVueTs). These three sit outside the tsconfig projects; the default project
    // types them, so what is linted stays as before.
    name: 'app/files-outside-the-tsconfigs',
    files: ['**/*.{ts,vue}'],
    languageOptions: {
      parserOptions: {
        projectService: {
          allowDefaultProject: [
            'csp.spec.ts',
            'orval.config.ts',
            'scripts/__fixtures__/i18n-used/src/nested/*.vue',
          ],
        },
        tsconfigRootDir: import.meta.dirname,
      },
    },
  },

  skipFormatting,
)
