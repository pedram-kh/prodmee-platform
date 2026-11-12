// Vitest setup. Node 26 defines its own global `localStorage`, which is undefined unless Node runs
// with --localstorage-file, and it shadows jsdom's. Point the global at jsdom's storage so tests
// behave like a browser (P1-01).
const env = globalThis as unknown as { jsdom?: { window: { localStorage: Storage } } }

if (env.jsdom) {
  Object.defineProperty(globalThis, 'localStorage', {
    value: env.jsdom.window.localStorage,
    configurable: true,
    writable: true,
  })
}
