import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import type { ShareLinkResource } from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { confirmState, settleConfirm } from '@/shared/design-system/confirm'
import { toastState } from '@/shared/design-system/toast'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import ShareDialog from './ShareDialog.vue'
import { detail } from './fixtures'
import { endOfLocalDay, localDate } from './shareDates'

/* P2-04: "Share with client" (QA4, QA7–QA9, C1). */

vi.mock('@/api/generated/prodmee', () => ({
  v1ProjectsShareLinkShow: vi.fn(),
  v1ProjectsShareLinkStore: vi.fn(),
  v1ProjectsShareLinkUpdate: vi.fn(),
  v1ProjectsShareLinkRegenerate: vi.fn(),
  v1ProjectsShareLinkDestroy: vi.fn(),
}))

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const URL1 = 'http://localhost:5180/share/shr_' + 'a'.repeat(43)
const link = (over: Partial<ShareLinkResource> = {}): ShareLinkResource => ({
  url: URL1,
  shareDocuments: false,
  expiresAt: null,
  viewCount: 0,
  lastViewedAt: null,
  createdAt: '2026-11-18T10:00:00Z',
  ...over,
})

async function mountDialog(locale: 'en' | 'es' = 'en') {
  const wrapper = mountUi(
    ShareDialog,
    { props: { project: detail({ can: { ...detail().can, share: true } }), open: true } },
    locale,
  )
  await flushPromises()
  return wrapper
}
const inDialog = (selector: string) => document.body.querySelector<HTMLElement>(selector)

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

describe('ShareDialog', () => {
  it('C1: says what the client sees; a new link is made with documents off', async () => {
    vi.mocked(api.v1ProjectsShareLinkShow).mockResolvedValue(reply(404))
    vi.mocked(api.v1ProjectsShareLinkStore).mockResolvedValue(reply(201, { data: link() }))
    const wrapper = await mountDialog()

    expect(inDialog('[data-test="share-sees"]')?.textContent).toContain(
      'Never the stage, origin, budget',
    )
    expect(inDialog('[data-test="share-off"]')).not.toBeNull()
    inDialog('[data-test="share-create"]')?.click()
    await flushPromises()

    expect(api.v1ProjectsShareLinkStore).toHaveBeenCalledWith('p1', {})
    expect(inDialog('[data-test="share-url"]')).not.toBeNull()
    expect((inDialog('[data-test="share-url"]') as HTMLInputElement).value).toBe(URL1)
    expect(inDialog('[role="switch"]')?.getAttribute('aria-checked')).toBe('false')
    expect(document.body.textContent).toContain(
      'Clients will see and download the files in Pitch deck and Files',
    )
    expect(inDialog('[data-test="share-views"]')?.textContent).toBe('Not opened yet')
    await expectNoA11yViolations(document.body)
    wrapper.unmount()
  })

  it('QA9, QA7: the switch and the expiry date save; the date is the end of that local day', async () => {
    vi.mocked(api.v1ProjectsShareLinkShow).mockResolvedValue(reply(200, { data: link() }))
    vi.mocked(api.v1ProjectsShareLinkUpdate).mockResolvedValueOnce(
      reply(200, { data: link({ shareDocuments: true }) }),
    )
    await mountDialog()

    inDialog('[role="switch"]')?.click()
    await flushPromises()
    expect(api.v1ProjectsShareLinkUpdate).toHaveBeenCalledWith('p1', { shareDocuments: true })

    const day = localDate(new Date(Date.now() + 5 * 86_400_000))
    vi.mocked(api.v1ProjectsShareLinkUpdate).mockResolvedValueOnce(
      reply(200, { data: link({ shareDocuments: true, expiresAt: endOfLocalDay(day) }) }),
    )
    const input = inDialog('[data-test="share-expiry"]') as HTMLInputElement
    input.value = day
    input.dispatchEvent(new Event('input'))
    input.dispatchEvent(new Event('change'))
    await flushPromises()
    expect(api.v1ProjectsShareLinkUpdate).toHaveBeenLastCalledWith('p1', {
      expiresAt: endOfLocalDay(day),
    })
    expect(new Date(endOfLocalDay(day)).getHours()).toBe(23)

    vi.mocked(api.v1ProjectsShareLinkUpdate).mockResolvedValueOnce(reply(200, { data: link() }))
    input.value = ''
    input.dispatchEvent(new Event('input'))
    input.dispatchEvent(new Event('change'))
    await flushPromises()
    expect(api.v1ProjectsShareLinkUpdate).toHaveBeenLastCalledWith('p1', { expiresAt: null })
  })

  it('copies the link, shows the views, and previews the real public page', async () => {
    vi.mocked(api.v1ProjectsShareLinkShow).mockResolvedValue(
      reply(200, { data: link({ viewCount: 3, lastViewedAt: '2026-11-18T09:00:00Z' }) }),
    )
    const writeText = vi.fn().mockResolvedValue(undefined)
    Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true })
    await mountDialog()

    inDialog('[data-test="share-copy"]')?.click()
    await flushPromises()
    expect(writeText).toHaveBeenCalledWith(URL1)
    expect(toastState.toasts[toastState.toasts.length - 1]?.message).toBe('Link copied.')
    expect(inDialog('[data-test="share-views"]')?.textContent).toContain('Opened 3 times')
    const preview = inDialog('[data-test="share-preview"]') as HTMLAnchorElement
    expect(preview.href).toBe(URL1)
    expect(preview.rel).toBe('noopener noreferrer')
  })

  it('a new link replaces the old after a confirm; stopping sharing goes back to "not shared"', async () => {
    vi.mocked(api.v1ProjectsShareLinkShow).mockResolvedValue(reply(200, { data: link() }))
    const url2 = 'http://localhost:5180/share/shr_' + 'b'.repeat(43)
    vi.mocked(api.v1ProjectsShareLinkRegenerate).mockResolvedValue(
      reply(200, { data: link({ url: url2 }) }),
    )
    vi.mocked(api.v1ProjectsShareLinkDestroy).mockResolvedValue(reply(204))
    await mountDialog()

    inDialog('[data-test="share-regenerate"]')?.click()
    await flushPromises()
    expect(confirmState.pending?.title).toBe('Make a new link?')
    settleConfirm(true)
    await flushPromises()
    expect((inDialog('[data-test="share-url"]') as HTMLInputElement).value).toBe(url2)

    inDialog('[data-test="share-revoke"]')?.click()
    await flushPromises()
    expect(confirmState.pending?.title).toBe('Stop sharing?')
    settleConfirm(true)
    await flushPromises()
    expect(api.v1ProjectsShareLinkDestroy).toHaveBeenCalledWith('p1')
    expect(inDialog('[data-test="share-off"]')).not.toBeNull()
  })

  it('reads in Spanish', async () => {
    vi.mocked(api.v1ProjectsShareLinkShow).mockResolvedValue(reply(200, { data: link() }))
    await mountDialog('es')

    expect(document.body.textContent).toContain('Lo que ve el cliente')
    expect(document.body.textContent).toContain('Compartir documentos')
  })
})
