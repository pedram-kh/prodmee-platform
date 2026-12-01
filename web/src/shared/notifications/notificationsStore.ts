import { defineStore } from 'pinia'
import { ref } from 'vue'

import { v1MeNotificationsUnread } from '@/api/generated/prodmee'

export const POLL_MS = 30_000
export const ERROR_POLL_MS = 120_000

/**
 * The unread count, polled (P1-05, D5, P8 = A): every 30 s while the tab is visible; stopped while
 * it is hidden; fetched at once when it becomes visible again; every 120 s after an error. One
 * timer for the whole app, started by the shell. CH-010 K6: other small counts (the Tasks badge)
 * ride on this poll (`onPoll`): no timer of their own.
 */
export const useNotificationsStore = defineStore('notifications', () => {
  const unread = ref(0)
  let timer: ReturnType<typeof setTimeout> | null = null
  let started = false
  const listeners = new Set<() => void>()

  /** Run `fn` on every poll (and at once); returns a function that stops it. */
  function onPoll(fn: () => void): () => void {
    listeners.add(fn)
    fn()
    return () => listeners.delete(fn)
  }

  function schedule(ms: number): void {
    if (timer !== null) clearTimeout(timer)
    timer = document.visibilityState === 'visible' ? setTimeout(() => void refresh(), ms) : null
  }

  async function refresh(): Promise<void> {
    listeners.forEach((fn) => fn())
    try {
      const response = await v1MeNotificationsUnread()
      if (response.status === 200) {
        unread.value = response.data.data.unread
        schedule(POLL_MS)
      } else {
        schedule(ERROR_POLL_MS)
      }
    } catch {
      schedule(ERROR_POLL_MS)
    }
  }

  function onVisibility(): void {
    if (document.visibilityState === 'visible') {
      void refresh()
    } else if (timer !== null) {
      clearTimeout(timer)
      timer = null
    }
  }

  function start(): void {
    if (started) return
    started = true
    document.addEventListener('visibilitychange', onVisibility)
    void refresh()
  }

  function stop(): void {
    started = false
    document.removeEventListener('visibilitychange', onVisibility)
    if (timer !== null) clearTimeout(timer)
    timer = null
  }

  function set(count: number): void {
    unread.value = count
  }

  return { unread, start, stop, refresh, set, onPoll }
})
