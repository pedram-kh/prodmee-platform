// End-to-end tests (P1-03, D10; inventory I5). Run with `npm run e2e` while `docker compose up
// -d --wait` is running. The API, a queue worker and the PRODUCTION web build (with its CSP) are
// started on the suite's own ports. Retries stay 0 (C3): a flaky test fails and is investigated.
import { defineConfig, devices } from '@playwright/test'

import {
  API_DIR,
  API_PORT,
  STORAGE_ORIGIN,
  WEB_PORT,
  WEB_URL,
  WORKER_PORT,
  apiEnv,
} from './e2e/env'

// Screenshot runs can swap the projects' languages so every page is captured in EN and ES at
// both widths (PRODMEE_E2E_SWAP_LOCALES=1); normal runs use desktop EN and phone ES (P10 = A).
const swap = process.env.PRODMEE_E2E_SWAP_LOCALES === '1'
const desktopLocale = swap ? 'es' : 'en'
const phoneLocale = swap ? 'en' : 'es'

// The suite runs against the production build by default. PRODMEE_E2E_WEB=dev runs the same tests
// against the Vite dev server instead (F7: the two serve styles differently, so both are walked).
const dev = process.env.PRODMEE_E2E_WEB === 'dev'
const webCommand = dev
  ? `npx vite --host 127.0.0.1 --port ${WEB_PORT} --strictPort`
  : `npm run build && npx vite preview --host 127.0.0.1 --port ${WEB_PORT} --strictPort`

// Every run keeps its own evidence (P1-05 review A1): `npm run e2e` names the run's folder; a direct
// `npx playwright test` gets one here. Workers inherit the variable, so all share one folder.
process.env.PRODMEE_E2E_RUN_DIR ??= `test-results/runs/${new Date().toISOString().replace(/[:.]/g, '-')}`
const runDir = process.env.PRODMEE_E2E_RUN_DIR

export default defineConfig({
  testDir: './e2e',
  fullyParallel: false,
  workers: 1,
  retries: 0,
  forbidOnly: !!process.env.CI,
  timeout: 60_000,
  expect: { timeout: 10_000 },
  // The list reporter always prints every test with its result; results.json keeps each error.
  reporter: [
    ['list'],
    ['json', { outputFile: `${runDir}/results.json` }],
    ...(process.env.CI ? [['html', { open: 'never' }] as const] : []),
  ],
  // Per run, so a later run never deletes an earlier run's traces.
  outputDir: `${runDir}/artifacts`,
  use: {
    baseURL: WEB_URL,
    // The app marks elements for tests with data-test (as in the Vitest specs).
    testIdAttribute: 'data-test',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
  projects: [
    { name: 'seed', testMatch: /seed\.setup\.ts/ },
    {
      name: 'setup',
      testMatch: /auth\.setup\.ts/,
      dependencies: ['seed'],
      use: { ...devices['Desktop Chrome'] },
    },
    {
      name: 'desktop',
      testIgnore: /\.setup\.ts/,
      dependencies: ['setup'],
      use: {
        ...devices['Desktop Chrome'],
        viewport: { width: 1280, height: 800 },
        storageState: 'e2e/.auth/desktop.json',
        locale: desktopLocale === 'es' ? 'es-ES' : 'en-GB',
      },
      metadata: { owner: 'desktop', locale: desktopLocale },
    },
    {
      name: 'phone',
      testIgnore: /\.setup\.ts/,
      dependencies: ['setup'],
      use: {
        ...devices['Pixel 7'],
        viewport: { width: 375, height: 812 },
        storageState: 'e2e/.auth/phone.json',
        locale: phoneLocale === 'es' ? 'es-ES' : 'en-GB',
      },
      metadata: { owner: 'phone', locale: phoneLocale },
    },
  ],
  webServer: [
    {
      name: 'api',
      command: `php -S 127.0.0.1:${API_PORT} -t public`,
      cwd: API_DIR,
      env: apiEnv,
      url: `http://127.0.0.1:${API_PORT}/api/v1/live`,
      reuseExistingServer: false,
      timeout: 60_000,
    },
    {
      name: 'worker',
      command: `node ${new URL('./e2e/worker-server.mjs', import.meta.url).pathname} ${WORKER_PORT} ${API_DIR}`,
      env: apiEnv,
      url: `http://127.0.0.1:${WORKER_PORT}`,
      reuseExistingServer: false,
      timeout: 60_000,
    },
    {
      name: 'web',
      command: webCommand,
      // P1-04: the build's CSP allows the storage origin for uploads and images (P13 = A).
      env: {
        PRODMEE_API_PROXY: `http://127.0.0.1:${API_PORT}`,
        VITE_STORAGE_ORIGIN: STORAGE_ORIGIN,
      },
      url: WEB_URL,
      reuseExistingServer: false,
      timeout: 180_000,
    },
  ],
})
