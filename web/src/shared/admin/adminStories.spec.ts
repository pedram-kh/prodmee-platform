import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { h } from 'vue'

import * as api from '@/api/generated/prodmee'
import { setToken } from '@/api/session'
import PmConfirm from '@/shared/design-system/PmConfirm.vue'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import AdminStoriesPage from './AdminStoriesPage.vue'

/* P4 (P10 = A): the console's stories; Unpublish with a reason, Republish, both stepped up. */

vi.mock('qrcode', () => ({ default: { toDataURL: vi.fn(async () => 'data:image/png;base64,QR') } }))
vi.mock('@/api/generated/prodmee', async (original) => ({
  ...(await original<typeof import('@/api/generated/prodmee')>()),
  v1AdminSecondFactorShow: vi.fn(),
  v1AdminSecondFactorVerify: vi.fn(),
  v1AdminStoriesIndex: vi.fn(),
  v1AdminStoriesUnpublish: vi.fn(),
  v1AdminStoriesRepublish: vi.fn(),
}))

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const later = new Date(Date.now() + 3_600_000).toISOString()
const fresh = reply(200, {
  data: { enrolled: true, enrolmentOpen: false, verifiedUntil: later, lockedUntil: null },
})
const story = (over: Record<string, unknown> = {}) => ({
  id: 's1',
  title: 'La frontera',
  logline: 'Two sisters run a border town.',
  penName: 'R. Vega',
  status: 'available',
  withdrawnByProdmee: false,
  withdrawReason: null,
  publishedAt: '2026-12-01T10:00:00Z',
  createdAt: '2026-11-30T10:00:00Z',
  ...over,
})
const list = (...rows: object[]) =>
  reply(200, {
    data: rows,
    meta: { next_cursor: null, prev_cursor: null, per_page: 25, path: null },
  })

const q = <T extends Element = HTMLElement>(sel: string) => document.querySelector(sel) as T | null

beforeEach(() => {
  document.body.innerHTML = ''
  setActivePinia(createPinia())
  setToken('uuid|t')
  vi.clearAllMocks()
  vi.mocked(api.v1AdminSecondFactorShow).mockResolvedValue(fresh)
})

async function mountPage() {
  const wrapper = mountUi({ render: () => h('div', [h(AdminStoriesPage), h(PmConfirm)]) })
  await flushPromises()
  return wrapper
}

describe('admin stories', () => {
  it('lists, searches and filters by status', async () => {
    vi.mocked(api.v1AdminStoriesIndex).mockResolvedValue(list(story()))
    const wrapper = await mountPage()
    expect(api.v1AdminStoriesIndex).toHaveBeenCalledWith({})
    expect(wrapper.get('[data-test="admin-story-s1"]').text()).toContain('R. Vega')
    expect(wrapper.find('[data-test="admin-tab-stories"]').exists()).toBe(true)
    await expectNoA11yViolations(document.body)

    await wrapper.get('[data-test="admin-stories-status"]').setValue('withdrawn')
    await flushPromises()
    expect(api.v1AdminStoriesIndex).toHaveBeenLastCalledWith({ status: 'withdrawn' })
    await wrapper.get('[data-test="admin-stories-search"]').setValue(' vega ')
    await wrapper.get('form[role="search"]').trigger('submit')
    await flushPromises()
    expect(api.v1AdminStoriesIndex).toHaveBeenLastCalledWith({ q: 'vega', status: 'withdrawn' })
  })

  it('unpublishing needs a reason of 3 to 500 characters, then a fresh code', async () => {
    vi.mocked(api.v1AdminStoriesIndex)
      .mockResolvedValueOnce(list(story()))
      .mockResolvedValue(
        list(
          story({ status: 'withdrawn', withdrawnByProdmee: true, withdrawReason: 'Copied text' }),
        ),
      )
    vi.mocked(api.v1AdminStoriesUnpublish)
      .mockResolvedValueOnce(reply(403, { error: { code: 'second_factor_stale' } }))
      .mockResolvedValueOnce(reply(200, { data: story({ status: 'withdrawn' }) }))
    vi.mocked(api.v1AdminSecondFactorVerify).mockResolvedValue(fresh)
    const wrapper = await mountPage()
    await wrapper.get('[data-test="admin-story-unpublish"]').trigger('click')
    await flushPromises()

    const reason = q<HTMLTextAreaElement>('[data-test="admin-unpublish-reason"]')!
    const confirmButton = () => q<HTMLButtonElement>('[data-test="admin-unpublish-confirm"]')!
    reason.value = 'no'
    reason.dispatchEvent(new Event('input'))
    await flushPromises()
    expect(confirmButton().disabled).toBe(true)
    reason.value = 'Copied text'
    reason.dispatchEvent(new Event('input'))
    await flushPromises()
    expect(confirmButton().disabled).toBe(false)
    q<HTMLFormElement>('#admin-unpublish')!.dispatchEvent(new Event('submit'))
    await flushPromises()

    const code = q<HTMLInputElement>('[role="dialog"] [data-test="second-factor-code"]')!
    expect(code).not.toBeNull()
    code.value = '654321'
    code.dispatchEvent(new Event('input'))
    q<HTMLFormElement>('[role="dialog"] [data-test="second-factor-form"]')!.dispatchEvent(
      new Event('submit'),
    )
    await flushPromises()
    expect(api.v1AdminStoriesUnpublish).toHaveBeenCalledTimes(2)
    expect(api.v1AdminStoriesUnpublish).toHaveBeenLastCalledWith('s1', { reason: 'Copied text' })
    expect(wrapper.get('[data-test="admin-story-reason"]').text()).toContain('Copied text')
    expect(wrapper.find('[data-test="admin-story-republish"]').exists()).toBe(true)
  })

  it('republishes a story Prodmee unpublished, after a confirm; a writer-withdrawn one has no action', async () => {
    vi.mocked(api.v1AdminStoriesIndex).mockResolvedValue(
      list(
        story({ status: 'withdrawn', withdrawnByProdmee: true, withdrawReason: 'Copied text' }),
        story({ id: 's2', status: 'withdrawn' }),
      ),
    )
    vi.mocked(api.v1AdminStoriesRepublish).mockResolvedValue(
      reply(422, { error: { code: 'story_not_withdrawn', message: '…' } }),
    )
    const wrapper = await mountPage()
    expect(wrapper.get('[data-test="admin-story-s2"]').find('button').exists()).toBe(false)
    await wrapper.get('[data-test="admin-story-republish"]').trigger('click')
    await flushPromises()
    q('[data-test="confirm-ok"]')!.click()
    await flushPromises()
    expect(api.v1AdminStoriesRepublish).toHaveBeenCalledWith('s1')
    expect(wrapper.find('[data-test="admin-stories-refusal"]').exists()).toBe(true)
  })
})
