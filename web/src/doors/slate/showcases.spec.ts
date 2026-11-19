import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import type { ShowcaseResource } from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { confirmState, settleConfirm } from '@/shared/design-system/confirm'
import { toastState } from '@/shared/design-system/toast'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import ShowcasesPanel from './ShowcasesPanel.vue'
import { card } from './fixtures'

/* P2-04: showcases in Sales (DA-T14, C1). */

vi.mock('@/api/generated/prodmee', () => ({
  v1ShowcasesIndex: vi.fn(),
  v1ShowcasesStore: vi.fn(),
  v1ShowcasesUpdate: vi.fn(),
  v1ShowcasesRegenerate: vi.fn(),
  v1ShowcasesDestroy: vi.fn(),
}))

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const showcase = (over: Partial<ShowcaseResource> = {}): ShowcaseResource => ({
  id: 's1',
  title: 'Q4 slate',
  note: 'For Netflix',
  url: 'http://localhost:5180/s/sc_' + 'a'.repeat(43),
  projects: [
    { id: 'pr1', title: 'Costa Norte' },
    { id: 'pr2', title: 'Faro' },
  ],
  shareDocuments: false,
  expiresAt: null,
  viewCount: 0,
  lastViewedAt: null,
  createdAt: '2026-11-18T10:00:00Z',
  ...over,
})
const projects = [card({ id: 'pr1', title: 'Costa Norte' }), card({ id: 'pr2', title: 'Faro' })]

async function mountPanel(locale: 'en' | 'es' = 'en') {
  const wrapper = mountUi(ShowcasesPanel, { props: { projects } }, locale)
  await flushPromises()
  return wrapper
}

beforeEach(() => {
  document.body.innerHTML = ''
  localStorage.clear()
  setActivePinia(createPinia())
  setToken('uuid|t')
  setCompany('0192f0c8-0000-7000-8000-00000000000a')
  vi.clearAllMocks()
  toastState.toasts = []
  confirmState.pending = null
})

describe('ShowcasesPanel', () => {
  it('lists each showcase with its projects, note and views', async () => {
    vi.mocked(api.v1ShowcasesIndex).mockResolvedValue(
      reply(200, {
        data: [
          showcase({ shareDocuments: true, viewCount: 2, lastViewedAt: '2026-11-18T09:00:00Z' }),
        ],
      }),
    )
    const wrapper = await mountPanel()

    const item = wrapper.get('[data-showcase="s1"]').text()
    expect(item).toContain('Q4 slate')
    expect(item).toContain('Costa Norte · Faro')
    expect(item).toContain('Documents shared')
    expect(wrapper.get('[data-test="showcase-views"]').text()).toContain('Opened 2 times')
    expect(wrapper.get('[data-test="showcase-preview"]').attributes('href')).toBe(showcase().url)
    await expectNoA11yViolations(wrapper.element)
  })

  it('C1: a new showcase is sent with documents off, the projects in the order ticked', async () => {
    vi.mocked(api.v1ShowcasesIndex).mockResolvedValue(reply(200, { data: [] }))
    vi.mocked(api.v1ShowcasesStore).mockResolvedValue(reply(201, { data: showcase() }))
    const wrapper = await mountPanel()
    expect(wrapper.find('[data-test="showcases-empty"]').exists()).toBe(true)
    // Re-walk G1: the empty list has no button; the page's tab row opens the dialog by edit(null).
    expect(wrapper.get('[data-test="showcases-empty"]').find('button').exists()).toBe(false)
    ;(wrapper.vm as unknown as { edit: (s: null) => void }).edit(null)
    await flushPromises()
    const title = document.body.querySelector('[data-test="showcase-title"]') as HTMLInputElement
    title.value = 'Q4 slate'
    title.dispatchEvent(new Event('input'))
    // Walk F6: a searchable multi-select; the order chosen is the showcase's order.
    const picker = document.body.querySelector('[data-test="showcase-projects"]')!
    const input = picker.querySelector<HTMLInputElement>('[data-test="combo-input"]')!
    expect(document.body.querySelector(`label[for="${input.id}"]`)?.textContent).toContain(
      'Projects',
    )
    for (const typed of ['faro', 'costa']) {
      input.value = typed
      input.dispatchEvent(new Event('input'))
      await flushPromises()
      picker.querySelector<HTMLElement>('[data-test="combo-option"]')!.click()
      await flushPromises()
    }
    expect(
      [...picker.querySelectorAll('[data-test="combo-chip"]')].map((c) => c.textContent),
    ).toEqual(['1Faro', '2Costa Norte'])
    await expectNoA11yViolations(document.body)
    ;(document.body.querySelector('[data-test="showcase-save"]') as HTMLButtonElement).click()
    await flushPromises()

    expect(api.v1ShowcasesStore).toHaveBeenCalledWith({
      title: 'Q4 slate',
      note: null,
      projectIds: ['pr2', 'pr1'],
      shareDocuments: false,
      expiresAt: null,
    })
    expect(api.v1ShowcasesIndex).toHaveBeenCalledTimes(2)
  })

  it('a refused project (403) says so and keeps the dialog open', async () => {
    vi.mocked(api.v1ShowcasesIndex).mockResolvedValue(reply(200, { data: [showcase()] }))
    vi.mocked(api.v1ShowcasesUpdate).mockResolvedValue(reply(403, { error: { code: 'forbidden' } }))
    const wrapper = await mountPanel()

    await wrapper.get('[data-test="showcase-edit"]').trigger('click')
    await flushPromises()
    ;(document.body.querySelector('[data-test="showcase-save"]') as HTMLButtonElement).click()
    await flushPromises()

    expect(toastState.toasts[toastState.toasts.length - 1]?.message).toContain('cannot be added')
    expect(document.body.querySelector('[data-test="showcase-title"]')).not.toBeNull()
  })

  it('a new link and delete both ask first', async () => {
    vi.mocked(api.v1ShowcasesIndex).mockResolvedValue(reply(200, { data: [showcase()] }))
    const url2 = 'http://localhost:5180/s/sc_' + 'b'.repeat(43)
    vi.mocked(api.v1ShowcasesRegenerate).mockResolvedValue(
      reply(200, { data: showcase({ url: url2 }) }),
    )
    vi.mocked(api.v1ShowcasesDestroy).mockResolvedValue(reply(204))
    const wrapper = await mountPanel()

    await wrapper.get('[data-test="showcase-regenerate"]').trigger('click')
    expect(confirmState.pending?.title).toBe('Make a new link?')
    settleConfirm(true)
    await flushPromises()
    expect(wrapper.get('[data-test="showcase-preview"]').attributes('href')).toBe(url2)

    await wrapper.get('[data-test="showcase-delete"]').trigger('click')
    expect(confirmState.pending?.title).toBe('Delete this showcase?')
    settleConfirm(true)
    await flushPromises()
    expect(api.v1ShowcasesDestroy).toHaveBeenCalledWith('s1')
    expect(wrapper.find('[data-showcase="s1"]').exists()).toBe(false)
  })
})
