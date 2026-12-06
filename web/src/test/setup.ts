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

// Unmount every wrapper after each test, so no component (timers, watchers) outlives its test,
// then empty the document (hooks run last-registered first, so the clean-up is registered first).
import { enableAutoUnmount } from '@vue/test-utils'
import { afterEach } from 'vitest'

afterEach(() => {
  // Node-environment specs (csp, i18n-check) have no document.
  if (typeof document !== 'undefined') document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

// CH-011 X7: the boards' collapsed columns are one shared list per key; forget it between tests
// (each test clears localStorage itself where it matters).
import { resetCollapsedColumns } from '@/shared/board/collapsedLists'
afterEach(() => resetCollapsedColumns())
