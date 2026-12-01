import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import SubscribeDialog from './SubscribeDialog.vue'

/* CH-010 Part C: the subscribe dialog (T6d, T6f, T6h; P8). */

vi.mock('@/api/generated/prodmee', async (original) => ({
  ...(await original<typeof import('@/api/generated/prodmee')>()),
  v1MeCalendarFeedShow: vi.fn(),
  v1MeCalendarFeedStore: vi.fn(),
  v1MeCalendarFeedUpdate: vi.fn(),
  v1MeCalendarFeedDestroy: vi.fn(),
}))

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const off = { enabled: false, url: null, includeTasks: false, lastUsedAt: null, allowed: true }
const URL = 'https://app.test/api/v1/public/calendar/cal_abc.ics'

beforeEach(() => {
  setActivePinia(createPinia())
  vi.clearAllMocks()
})

describe('SubscribeDialog', () => {
  it('is off until made; making it with my task due dates shows the address, the notes and Replace', async () => {
    vi.mocked(api.v1MeCalendarFeedShow).mockResolvedValue(reply(200, { data: off }))
    vi.mocked(api.v1MeCalendarFeedStore).mockResolvedValue(
      reply(201, { data: { ...off, enabled: true, url: URL, includeTasks: true } }),
    )
    mountUi(SubscribeDialog, { props: { open: true } })
    await flushPromises()
    expect(document.querySelector('[data-test="feed-url"]')).toBeNull()
    expect(document.querySelector('[data-test="feed-google-note"]')!.textContent).toContain(
      'every few hours',
    )
    expect(document.querySelector('[data-test="feed-risk"]')!.textContent).toContain(
      'project names',
    )
    ;(document.querySelector('[data-test="feed-with-tasks"]') as HTMLInputElement).click()
    ;(document.querySelector('[data-test="feed-make"]') as HTMLButtonElement).click()
    await flushPromises()
    expect(api.v1MeCalendarFeedStore).toHaveBeenCalledWith({ includeTasks: true })
    expect((document.querySelector('[data-test="feed-url"]') as HTMLInputElement).value).toBe(URL)
    expect(document.querySelector('[data-test="feed-replace"]')).not.toBeNull()
    await expectNoA11yViolations(document.body)
  })

  it('says so, and offers nothing to make, while the company has links off', async () => {
    vi.mocked(api.v1MeCalendarFeedShow).mockResolvedValue(
      reply(200, { data: { ...off, allowed: false } }),
    )
    mountUi(SubscribeDialog, { props: { open: true } })
    await flushPromises()
    expect(document.querySelector('[data-test="feed-not-allowed"]')!.textContent).toContain(
      'turned calendar subscribe links off',
    )
    expect(document.querySelector('[data-test="feed-make"]')).toBeNull()
  })
})
