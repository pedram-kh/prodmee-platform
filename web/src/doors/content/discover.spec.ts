import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'

import * as api from '@/api/generated/prodmee'
import type { StoryCardResource } from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { useCompanyStore } from '@/shared/company/companyStore'
import { createAppI18n } from '@/i18n'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import DiscoverPage from './DiscoverPage.vue'
import ProducerStoryPage from './ProducerStoryPage.vue'

/* P4 (content, run 1), the producer's side: Discover and a story's page with its materials. */

vi.mock('@/api/generated/prodmee', async (original) => {
  const actual = await original<typeof import('@/api/generated/prodmee')>()
  return {
    ProjectRequestFormatCode: actual.ProjectRequestFormatCode,
    ProjectRequestGenreCode: actual.ProjectRequestGenreCode,
    StoryRequestLanguage: actual.StoryRequestLanguage,
    ProductionStage: actual.ProductionStage,
    DocumentKind: actual.DocumentKind,
    MaterialUploadRequestContentType: actual.MaterialUploadRequestContentType,
    VideoStartRequestContentType: actual.VideoStartRequestContentType,
    MakeOfferRequestDealType: actual.MakeOfferRequestDealType,
    v1ContentStoriesIndex: vi.fn(),
    v1ContentStoriesShow: vi.fn(),
    v1ContentStoriesDocumentsLink: vi.fn(),
    v1MeCompanies: vi.fn(),
    v1ContentStoriesRequests: vi.fn(),
    v1ContentStoriesOffers: vi.fn(),
    v1ContentOffersIndex: vi.fn(),
  }
})

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const ACME = '0192f0c8-0000-7000-8000-00000000000a'

const card = (over: Partial<StoryCardResource> = {}): StoryCardResource =>
  ({
    id: 's1',
    title: 'La frontera',
    format: 'series',
    genre: 'drama',
    language: 'es',
    logline: 'Two sisters run a border town.',
    tagline: null,
    productionStage: 'packaged',
    stagePercent: 44,
    status: 'available',
    penName: 'R. Vega',
    publishedAt: '2026-12-06T10:00:00Z',
    ...over,
  }) as StoryCardResource

const page = (data: StoryCardResource[], next: string | null = null) =>
  reply(200, {
    data,
    links: {},
    meta: { path: null, per_page: 24, next_cursor: next, prev_cursor: null },
  })

function as(role: string): void {
  const company = useCompanyStore()
  company.companies = [{ id: ACME, name: 'Acme', role, logo: null } as never]
  company.select(ACME)
}

async function mountAt(component: object, path: string) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/content', name: 'content', component: DiscoverPage },
      { path: '/content/stories/:storyId', name: 'content-story', component: ProducerStoryPage },
      {
        path: '/content/offers/:offerId',
        name: 'content-offer',
        component: { render: () => null },
      },
    ],
  })
  await router.push(path)
  const wrapper = mountUi(component, { global: { plugins: [createAppI18n('en'), router] } })
  await flushPromises()
  lastRouter = router
  return wrapper
}
let lastRouter: ReturnType<typeof createRouter>

beforeEach(() => {
  vi.useRealTimers()
  localStorage.clear()
  setActivePinia(createPinia())
  setToken('uuid|prodmee_t')
  setCompany(ACME)
  vi.clearAllMocks()
})

describe('Discover', () => {
  it('lists published stories with the pen name, and the filters build the query', async () => {
    as('member')
    vi.mocked(api.v1ContentStoriesIndex).mockResolvedValue(page([card()]))
    const wrapper = await mountAt(DiscoverPage, '/content')
    expect(api.v1ContentStoriesIndex).toHaveBeenLastCalledWith({})
    const first = wrapper.get('[data-test="story-card"]')
    expect(first.get('[data-test="story-pen-name"]').text()).toBe('R. Vega')
    expect(first.get('[data-test="story-status"]').text()).toBe('Available')
    expect(first.get('a').attributes('href')).toBe('/content/stories/s1')
    await expectNoA11yViolations(document.body)

    await wrapper.get('[data-test="discover-format"]').setValue('film')
    await wrapper.get('[data-test="discover-genre"]').setValue('thriller')
    await wrapper.get('[data-test="discover-status"]').setValue('negotiating')
    await wrapper.get('[data-test="discover-stage"]').setValue('pilot')
    await wrapper.get('[data-test="discover-language"]').setValue('es')
    await flushPromises()
    expect(api.v1ContentStoriesIndex).toHaveBeenLastCalledWith({
      format: 'film',
      genre: 'thriller',
      status: 'negotiating',
      stage: 'pilot',
      language: 'es',
    })
  })

  it('searches after a pause in typing (debounced)', async () => {
    as('owner')
    vi.mocked(api.v1ContentStoriesIndex).mockResolvedValue(page([card()]))
    const wrapper = await mountAt(DiscoverPage, '/content')
    vi.useFakeTimers()
    await wrapper.get('[data-test="discover-search"]').setValue('front')
    await wrapper.get('[data-test="discover-search"]').setValue('frontera')
    expect(api.v1ContentStoriesIndex).toHaveBeenCalledTimes(1)
    await vi.advanceTimersByTimeAsync(350)
    vi.useRealTimers()
    await flushPromises()
    expect(api.v1ContentStoriesIndex).toHaveBeenCalledTimes(2)
    expect(api.v1ContentStoriesIndex).toHaveBeenLastCalledWith({ q: 'frontera' })
  })

  it('loads more by cursor, appending the next page', async () => {
    as('admin')
    vi.mocked(api.v1ContentStoriesIndex)
      .mockResolvedValueOnce(page([card()], 'c2'))
      .mockResolvedValueOnce(page([card({ id: 's2', title: 'Marea' })]))
    const wrapper = await mountAt(DiscoverPage, '/content')
    await wrapper.get('[data-test="discover-more"]').trigger('click')
    await flushPromises()
    expect(api.v1ContentStoriesIndex).toHaveBeenLastCalledWith({ cursor: 'c2' })
    expect(wrapper.findAll('[data-test="story-title"]').map((t) => t.text())).toEqual([
      'La frontera',
      'Marea',
    ])
    expect(wrapper.find('[data-test="discover-more"]').exists()).toBe(false)
  })

  it('empty, and no results with filters set (with a way to clear them)', async () => {
    as('member')
    vi.mocked(api.v1ContentStoriesIndex).mockResolvedValue(page([]))
    const wrapper = await mountAt(DiscoverPage, '/content')
    expect(wrapper.find('[data-test="discover-empty"]').exists()).toBe(true)
    await wrapper.get('[data-test="discover-format"]').setValue('film')
    await flushPromises()
    expect(wrapper.get('[data-test="discover-no-results"]').text()).toContain('No content matches')
    await wrapper.get('[data-test="discover-clear"]').trigger('click')
    await flushPromises()
    expect(api.v1ContentStoriesIndex).toHaveBeenLastCalledWith({})
  })

  it('an external is never sent to the API', async () => {
    as('external')
    const wrapper = await mountAt(DiscoverPage, '/content')
    expect(api.v1ContentStoriesIndex).not.toHaveBeenCalled()
    expect(wrapper.find('[data-test="discover-refused"]').exists()).toBe(true)
  })
})

describe("a story's page (producer)", () => {
  const detail = {
    ...card(),
    concept: 'A town on the line.',
    whyNow: null,
    references: 'Ozark',
    representation: 'Agencia Sur',
    materials: [
      {
        id: 'm1',
        name: 'One-pager',
        kind: 'one_pager',
        visibility: 'public',
        unlocked: true,
        type: 'application/pdf',
        sizeBytes: 204800,
        pages: 2,
      },
      {
        id: 'm2',
        name: 'Pilot script',
        kind: 'script',
        visibility: 'gated',
        unlocked: false,
        type: null,
        sizeBytes: null,
        pages: null,
      },
    ],
    access: null,
    offerId: null,
    offerStatus: null,
    ownStory: false,
    canRequest: false,
    canOffer: false,
  }

  it('an unlocked material opens through a fresh link; a gated one shows its lock', async () => {
    as('member')
    vi.mocked(api.v1ContentStoriesShow).mockResolvedValue(reply(200, { data: detail }))
    vi.mocked(api.v1ContentStoriesDocumentsLink).mockResolvedValue(
      reply(200, { data: { url: 'http://files.test/a', expiresAt: '…', video: false } }),
    )
    const open = vi.spyOn(window, 'open').mockReturnValue(null)
    const wrapper = await mountAt(ProducerStoryPage, '/content/stories/s1')
    expect(wrapper.get('[data-test="story-pen-name"]').text()).toBe('R. Vega')
    expect(wrapper.get('[data-test="story-representation"]').text()).toContain('Agencia Sur')
    const [unlocked, gated] = wrapper.findAll('[data-test="producer-material"]')
    expect(unlocked!.get('[data-test="material-visibility-badge"]').text()).toBe('Public')
    expect(gated!.find('[data-test="material-open"]').exists()).toBe(false)
    expect(gated!.get('[data-test="material-locked"]').text()).toBe(
      'Gated: the writer shares it on request',
    )
    await expectNoA11yViolations(document.body)

    await unlocked!.get('[data-test="material-open"]').trigger('click')
    await flushPromises()
    expect(api.v1ContentStoriesDocumentsLink).toHaveBeenCalledWith('s1', 'm1', undefined)
    expect(open).toHaveBeenCalledWith('http://files.test/a', '_blank', 'noopener')
    open.mockRestore()
  })

  it('a story no longer published: not found', async () => {
    as('member')
    vi.mocked(api.v1ContentStoriesShow).mockResolvedValue(
      reply(404, { error: { code: 'not_found', message: '…' } }),
    )
    const wrapper = await mountAt(ProducerStoryPage, '/content/stories/s1')
    expect(wrapper.find('[data-test="story-missing"]').exists()).toBe(true)
  })
})

describe('W1 and W2 (Pedram’s run 1 walk): the address keeps the filters; Clear and N shown', () => {
  it('opens with the search and filters in the address, and the card carries them', async () => {
    as('member')
    vi.mocked(api.v1ContentStoriesIndex).mockResolvedValue(page([card()]))
    const wrapper = await mountAt(DiscoverPage, '/content?q=front&format=series&genre=drama')
    expect(api.v1ContentStoriesIndex).toHaveBeenLastCalledWith({
      q: 'front',
      format: 'series',
      genre: 'drama',
    })
    expect((wrapper.get('[data-test="discover-search"]').element as HTMLInputElement).value).toBe(
      'front',
    )
    expect(wrapper.get('[data-test="story-card"] a').attributes('href')).toBe(
      '/content/stories/s1?q=front&format=series&genre=drama',
    )
  })

  it('a filter set here goes into the address', async () => {
    as('member')
    vi.mocked(api.v1ContentStoriesIndex).mockResolvedValue(page([card()]))
    await mountAt(DiscoverPage, '/content')
    expect(lastRouter.currentRoute.value.fullPath).toBe('/content')
    const wrapper = document.body
    ;(wrapper.querySelector('[data-test="discover-stage"]') as HTMLSelectElement).value = 'pilot'
    wrapper
      .querySelector('[data-test="discover-stage"]')!
      .dispatchEvent(new Event('change', { bubbles: true }))
    await flushPromises()
    expect(lastRouter.currentRoute.value.query).toEqual({ stage: 'pilot' })
  })

  it('Clear resets the search and every filter; "N shown" counts the cards', async () => {
    as('owner')
    vi.mocked(api.v1ContentStoriesIndex).mockResolvedValue(
      page([card(), card({ id: 's2', title: 'Marea' })]),
    )
    const wrapper = await mountAt(
      DiscoverPage,
      '/content?q=x&format=film&genre=thriller&status=optioned&stage=pilot&language=es',
    )
    expect(wrapper.get('[data-test="discover-filters-shown"]').text()).toBe('2 shown')
    vi.mocked(api.v1ContentStoriesIndex).mockResolvedValue(page([card()]))
    await wrapper.get('[data-test="discover-filters-clear"]').trigger('click')
    await flushPromises()
    expect(api.v1ContentStoriesIndex).toHaveBeenLastCalledWith({})
    for (const key of ['format', 'genre', 'status', 'stage', 'language'])
      expect(
        (wrapper.get(`[data-test="discover-${key}"]`).element as HTMLSelectElement).value,
        key,
      ).toBe('')
    expect((wrapper.get('[data-test="discover-search"]').element as HTMLInputElement).value).toBe(
      '',
    )
    expect(lastRouter.currentRoute.value.fullPath).toBe('/content')
    expect(wrapper.get('[data-test="discover-filters-shown"]').text()).toBe('1 shown')
    await expectNoA11yViolations(document.body)
  })

  it("the story page's Back to Content returns to Discover with the same search and filters", async () => {
    as('member')
    vi.mocked(api.v1ContentStoriesShow).mockResolvedValue(
      reply(200, {
        data: {
          ...card(),
          concept: null,
          whyNow: null,
          references: null,
          representation: null,
          materials: [],
          access: null,
          offerId: null,
          offerStatus: null,
          ownStory: false,
          canRequest: true,
          canOffer: false,
        },
      }),
    )
    const wrapper = await mountAt(
      ProducerStoryPage,
      '/content/stories/s1?q=front&genre=drama&tab=offers&other=1',
    )
    const back = wrapper.get('[data-test="story-back"]')
    expect(back.text()).toBe('Back to Content')
    expect(back.attributes('href')).toBe('/content?q=front&genre=drama')
  })
})
