import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import type { PublicProjectResource } from '@/api/generated/prodmee'
import { publicDocumentUrl, publicShare } from '@/api/publicFetch'
import { setCompany, setToken } from '@/api/session'
import { createAppI18n } from '@/i18n'
import { useCompanyStore } from '@/shared/company/companyStore'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi, testRouter } from '@/test/mount'
import PublicSharePage from './PublicSharePage.vue'
import PublicShowcasePage from './PublicShowcasePage.vue'

/* P2-04: the client's page for a shared project (QA1, D-A3, D-A4) and C3's headers. */

const TOKEN = 'shr_' + 'a'.repeat(43)
const page = (over: Partial<PublicProjectResource> = {}): PublicProjectResource => ({
  title: 'Costa Norte',
  format: { code: 'series', name: null },
  genre: { code: null, name: 'Coastal noir' },
  tagline: 'A coast that keeps its secrets.',
  logline: 'A fisherman finds a boat.',
  concept: 'Eight episodes.',
  whyNow: null,
  references: 'Broadchurch, Fariña',
  participants: null,
  language: 'Spanish',
  episodes: '8 × 50',
  territory: 'Spain',
  packaging: null,
  cover: null,
  documents: [],
  company: { name: 'Gullio Films', logo: null },
  ...over,
})

const fetchMock = vi.fn()
function answer(status: number, body?: unknown): Response {
  return new Response(body === undefined ? '' : JSON.stringify(body), { status })
}

async function mountPage(locale: 'en' | 'es' = 'en') {
  const router = testRouter()
  router.addRoute({ path: '/share/:token', name: 'public-share', component: PublicSharePage })
  await router.push(`/share/${TOKEN}`)
  const wrapper = mountUi(
    PublicSharePage,
    { global: { plugins: [createAppI18n(locale), router] } },
    locale,
  )
  await flushPromises()
  return wrapper
}

beforeEach(() => {
  document.body.innerHTML = ''
  localStorage.clear()
  setActivePinia(createPinia())
  fetchMock.mockReset()
  vi.stubGlobal('fetch', fetchMock)
})
afterEach(() => vi.unstubAllGlobals())

describe('C3: public requests', () => {
  it('carry no Authorization and no X-Company in a signed-in browser', async () => {
    setToken('uuid|prodmee_t')
    setCompany('0192f0c8-0000-7000-8000-00000000000a')
    fetchMock.mockResolvedValue(answer(200, { data: page() }))

    await publicShare(TOKEN)
    fetchMock.mockResolvedValue(answer(200, { data: { url: 'https://s3/x', expiresAt: 'z' } }))
    await publicDocumentUrl('share', TOKEN, 'd1', true)

    expect(fetchMock).toHaveBeenCalledTimes(2)
    for (const [url, init] of fetchMock.mock.calls as [string, RequestInit][]) {
      const headers = init.headers as Headers
      expect(url).toContain('/api/v1/public/share/')
      expect(headers.has('Authorization')).toBe(false)
      expect(headers.has('X-Company')).toBe(false)
      expect(init.credentials).toBe('omit')
    }
    expect(JSON.parse(String((fetchMock.mock.calls[1] as [string, RequestInit])[1].body))).toEqual({
      download: true,
    })
  })

  it('never loads the company store on the page', async () => {
    setToken('uuid|prodmee_t')
    fetchMock.mockResolvedValue(answer(200, { data: page() }))

    await mountPage()

    expect(useCompanyStore().loaded).toBe(false)
    expect(fetchMock).toHaveBeenCalledTimes(1)
  })
})

describe('the client page', () => {
  it('shows the company, the one-pager and no internal fields', async () => {
    fetchMock.mockResolvedValue(answer(200, { data: page() }))

    const wrapper = await mountPage()

    expect(wrapper.get('[data-test="public-company"]').text()).toBe('Gullio Films')
    const sheet = wrapper.get('[data-test="public-one-pager"]').text()
    expect(sheet).toContain('Costa Norte')
    expect(sheet).toContain('Series · Coastal noir')
    expect(sheet).toContain('A coast that keeps its secrets.')
    expect(wrapper.text()).not.toMatch(/Stage|Budget|Notes/)
    expect(wrapper.find('[data-test="public-documents"]').exists()).toBe(false)
    await expectNoA11yViolations(wrapper.element)
  })

  it('lists shared documents; PDFs open, every file downloads, through the public endpoint', async () => {
    fetchMock.mockResolvedValueOnce(
      answer(200, {
        data: page({
          documents: [
            { id: 'd1', name: 'Deck.pdf', kind: 'pdf', pages: 12, size: 2_400_000 },
            { id: 'd2', name: 'Sheet.docx', kind: 'word', pages: null, size: 30_000 },
          ],
        }),
      }),
    )
    const open = vi.spyOn(window, 'open').mockReturnValue(null)
    const wrapper = await mountPage()

    const rows = wrapper.findAll('li[data-test^="public-document-"]')
    expect(rows.map((r) => r.text())).toEqual([
      expect.stringContaining('PDF · 12 pages · 2.3 MB'),
      expect.stringContaining('DOC · 29 KB'),
    ])
    expect(rows[1]?.find('[data-test="public-document-open"]').exists()).toBe(false)

    fetchMock.mockResolvedValueOnce(
      answer(200, { data: { url: 'https://s3/deck', expiresAt: 'z' } }),
    )
    await rows[0]?.get('[data-test="public-document-open"]').trigger('click')
    await flushPromises()
    expect(open).toHaveBeenCalledWith('https://s3/deck', '_blank', 'noopener')
    expect((fetchMock.mock.calls[1] as [string])[0]).toContain(
      `/public/share/${TOKEN}/documents/d1/url`,
    )
  })

  it('D-A4: a 404 says the link is no longer available, in Spanish too', async () => {
    fetchMock.mockResolvedValue(answer(404, { error: { code: 'link_unavailable' } }))

    const wrapper = await mountPage('es')

    expect(wrapper.get('[data-test="public-unavailable"]').text()).toContain(
      'Este enlace ya no está disponible',
    )
    expect(wrapper.find('[data-test="public-company"]').exists()).toBe(false)
    await expectNoA11yViolations(wrapper.element)
  })

  it('a 429 or no answer offers a retry', async () => {
    fetchMock.mockResolvedValueOnce(answer(429, { error: { code: 'rate_limited' } }))
    const wrapper = await mountPage()
    expect(wrapper.get('[data-test="public-error"]').text()).toContain('Too many requests')

    fetchMock.mockResolvedValueOnce(answer(200, { data: page() }))
    await wrapper.get('[data-test="public-retry"]').trigger('click')
    await flushPromises()
    expect(wrapper.get('[data-test="public-one-pager"]').text()).toContain('Costa Norte')
  })
})

const SC = 'sc_' + 'c'.repeat(43)
async function mountShowcase(path: string, locale: 'en' | 'es' = 'en') {
  const router = testRouter()
  router.addRoute({ path: '/s/:token', name: 'public-showcase', component: PublicShowcasePage })
  router.addRoute({
    path: '/s/:token/:projectId',
    name: 'public-showcase-project',
    component: PublicSharePage,
  })
  await router.push(path)
  const component = path.split('/').length > 3 ? PublicSharePage : PublicShowcasePage
  const wrapper = mountUi(
    component,
    { global: { plugins: [createAppI18n(locale), router] } },
    locale,
  )
  await flushPromises()
  return wrapper
}

describe('the client showcase', () => {
  it('lists its projects as cards linking to their pages, with no person headers', async () => {
    setToken('uuid|prodmee_t')
    setCompany('0192f0c8-0000-7000-8000-00000000000a')
    fetchMock.mockResolvedValue(
      answer(200, {
        data: {
          title: 'Q4 slate',
          note: 'For you',
          company: { name: 'Gullio Films', logo: null },
          projects: [
            {
              id: 'p1',
              title: 'Costa Norte',
              format: { code: 'series', name: null },
              genre: null,
              tagline: 'A coast.',
              logline: null,
              cover: null,
            },
            {
              id: 'p2',
              title: 'Faro',
              format: null,
              genre: null,
              tagline: null,
              logline: null,
              cover: null,
            },
          ],
        },
      }),
    )

    const wrapper = await mountShowcase(`/s/${SC}`)

    expect(wrapper.text()).toContain('Q4 slate')
    expect(wrapper.text()).toContain('For you')
    expect(wrapper.get('[data-test="public-card-p1"]').attributes('href')).toBe(`/s/${SC}/p1`)
    expect(wrapper.get('[data-test="public-card-p1"]').text()).toContain('Series')
    const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit]
    expect(url).toContain(`/api/v1/public/showcase/${SC}`)
    expect((init.headers as Headers).has('Authorization')).toBe(false)
    expect((init.headers as Headers).has('X-Company')).toBe(false)
    expect(useCompanyStore().loaded).toBe(false)
    await expectNoA11yViolations(wrapper.element)
  })

  it("a showcase's project page reads that project, offers the way back, and opens documents as a showcase", async () => {
    fetchMock.mockResolvedValueOnce(
      answer(200, {
        data: page({
          documents: [{ id: 'd1', name: 'Deck.pdf', kind: 'pdf', pages: 2, size: 1000 }],
        }),
      }),
    )
    const wrapper = await mountShowcase(`/s/${SC}/p1`, 'es')

    expect((fetchMock.mock.calls[0] as [string])[0]).toContain(
      `/api/v1/public/showcase/${SC}/projects/p1`,
    )
    expect(wrapper.get('[data-test="public-back"]').text()).toBe('Volver al showcase')
    fetchMock.mockResolvedValueOnce(answer(200, { data: { url: 'https://s3/d', expiresAt: 'z' } }))
    vi.spyOn(window, 'open').mockReturnValue(null)
    await wrapper.get('[data-test="public-document-open"]').trigger('click')
    await flushPromises()
    expect((fetchMock.mock.calls[1] as [string])[0]).toContain(
      `/api/v1/public/showcase/${SC}/documents/d1/url`,
    )
  })

  it("CH-003 F2: a showcase project's Back opens the carousel on that project", async () => {
    fetchMock.mockResolvedValueOnce(answer(200, { data: page() }))
    const wrapper = await mountShowcase(`/s/${SC}/p1`)

    expect(wrapper.get('[data-test="public-back"]').attributes('href')).toBe(`/s/${SC}?project=p1`)
  })

  it('an unavailable showcase says so', async () => {
    fetchMock.mockResolvedValue(answer(404, { error: { code: 'link_unavailable' } }))
    const wrapper = await mountShowcase(`/s/${SC}`)
    expect(wrapper.get('[data-test="public-unavailable"]').text()).toContain('no longer available')
  })
})
