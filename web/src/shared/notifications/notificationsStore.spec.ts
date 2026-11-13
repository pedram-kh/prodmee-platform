import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import { ERROR_POLL_MS, POLL_MS, useNotificationsStore } from './notificationsStore'

vi.mock('@/api/generated/prodmee', () => ({ v1MeNotificationsUnread: vi.fn() }))

const reply = (status: number, unread: number) =>
  ({ status, data: { data: { unread } }, headers: new Headers() }) as never
let visibility: 'visible' | 'hidden' = 'visible'

function setVisibility(state: 'visible' | 'hidden'): void {
  visibility = state
  document.dispatchEvent(new Event('visibilitychange'))
}

beforeEach(() => {
  vi.useFakeTimers()
  setActivePinia(createPinia())
  visibility = 'visible'
  vi.spyOn(document, 'visibilityState', 'get').mockImplementation(() => visibility)
  vi.mocked(api.v1MeNotificationsUnread).mockReset().mockResolvedValue(reply(200, 2))
})

afterEach(() => {
  useNotificationsStore().stop()
  vi.useRealTimers()
  vi.restoreAllMocks()
})

describe('useNotificationsStore (polling)', () => {
  it('polls every 30 s while visible, stops when hidden, refetches on visible, backs off on error', async () => {
    const store = useNotificationsStore()
    store.start()
    await vi.advanceTimersByTimeAsync(0)
    expect(store.unread).toBe(2)
    expect(api.v1MeNotificationsUnread).toHaveBeenCalledTimes(1)

    await vi.advanceTimersByTimeAsync(POLL_MS)
    expect(api.v1MeNotificationsUnread).toHaveBeenCalledTimes(2)

    // Hidden: no request at all, however long.
    setVisibility('hidden')
    await vi.advanceTimersByTimeAsync(POLL_MS * 10)
    expect(api.v1MeNotificationsUnread).toHaveBeenCalledTimes(2)

    // Visible again: at once.
    vi.mocked(api.v1MeNotificationsUnread).mockResolvedValue(reply(200, 5))
    setVisibility('visible')
    await vi.advanceTimersByTimeAsync(0)
    expect(api.v1MeNotificationsUnread).toHaveBeenCalledTimes(3)
    expect(store.unread).toBe(5)

    // An error: the next try waits 120 s, not 30.
    vi.mocked(api.v1MeNotificationsUnread).mockResolvedValue(reply(500, 0))
    await vi.advanceTimersByTimeAsync(POLL_MS)
    expect(api.v1MeNotificationsUnread).toHaveBeenCalledTimes(4)
    await vi.advanceTimersByTimeAsync(POLL_MS * 3)
    expect(api.v1MeNotificationsUnread).toHaveBeenCalledTimes(4)
    await vi.advanceTimersByTimeAsync(ERROR_POLL_MS - POLL_MS * 3)
    expect(api.v1MeNotificationsUnread).toHaveBeenCalledTimes(5)
  })

  it('an answer that arrives after the page was hidden schedules nothing', async () => {
    let answer: (value: never) => void = () => {}
    vi.mocked(api.v1MeNotificationsUnread).mockImplementation(
      () => new Promise((resolve) => (answer = resolve)),
    )
    const store = useNotificationsStore()
    store.start()
    expect(api.v1MeNotificationsUnread).toHaveBeenCalledTimes(1)
    setVisibility('hidden')
    answer(reply(200, 3))
    await vi.advanceTimersByTimeAsync(POLL_MS * 10)
    expect(store.unread).toBe(3)
    expect(api.v1MeNotificationsUnread).toHaveBeenCalledTimes(1)
  })
})
