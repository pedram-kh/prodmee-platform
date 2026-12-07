import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'

import * as api from '@/api/generated/prodmee'
import type { AccessRequestResource, OfferResource, StoryResource } from '@/api/generated/prodmee'
import { setToken } from '@/api/session'
import { confirmState, settleConfirm } from '@/shared/design-system/confirm'
import { toastState } from '@/shared/design-system/toast'
import { createAppI18n } from '@/i18n'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import MyContentPage from './MyContentPage.vue'
import OfferRoomPage from './OfferRoomPage.vue'
import WriterOffersPage from './WriterOffersPage.vue'
import WriterStoryPage from './WriterStoryPage.vue'

/* P4 run 2 (access and deals), the writer's side: requests on a story, Offers, the offer room. */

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
    v1MeStoriesIndex: vi.fn(),
    v1MeStoriesShow: vi.fn(),
    v1MeStoriesPublish: vi.fn(),
    v1MeStoriesWithdraw: vi.fn(),
    v1MeStoriesDocumentsIndex: vi.fn(),
    v1MeStoriesDocumentsLink: vi.fn(),
    v1MeStoriesRequests: vi.fn(),
    v1MeRequestsAnswer: vi.fn(),
    v1MeOffersIndex: vi.fn(),
    v1MeOffersShow: vi.fn(),
    v1MeOffersCounter: vi.fn(),
    v1MeOffersAccept: vi.fn(),
    v1MeOffersDecline: vi.fn(),
    v1MeContentCounts: vi.fn(),
    v1MeCompanies: vi.fn(),
  }
})

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never

function story(over: Partial<StoryResource> = {}): StoryResource {
  return {
    id: 's1',
    title: 'La frontera',
    format: 'series',
    genre: 'drama',
    language: 'es',
    logline: 'Two sisters run a border town.',
    tagline: null,
    concept: null,
    whyNow: null,
    references: null,
    productionStage: 'packaged',
    stagePercent: 44,
    status: 'available',
    publishedAt: '2026-12-06T10:00:00Z',
    withdrawnAt: null,
    withdrawnByProdmee: false,
    withdrawReason: null,
    editable: true,
    interest: 2,
    createdAt: '2026-12-06T10:00:00Z',
    updatedAt: '2026-12-06T10:00:00Z',
    ...over,
  } as StoryResource
}

const request = (over: Partial<AccessRequestResource> = {}): AccessRequestResource =>
  ({
    id: 'r1',
    storyId: 's1',
    status: 'pending',
    companyName: 'Acme Films',
    requesterName: 'Olga Ruiz',
    acknowledgedAt: '2026-12-07T09:00:00Z',
    decidedAt: null,
    createdAt: '2026-12-07T09:00:00Z',
    ...over,
  }) as AccessRequestResource

function offer(over: Partial<OfferResource> = {}): OfferResource {
  return {
    id: 'o1',
    storyId: 's1',
    storyTitle: 'La frontera',
    storyFormat: 'series',
    storyGenre: 'drama',
    storyStatus: 'negotiating',
    penName: 'R. Vega',
    companyName: 'Acme Films',
    dealType: 'option',
    exclusive: true,
    termMonths: 12,
    terms: [{ label: 'Option fee', value: '$6,000' }],
    status: 'awaiting_writer',
    frozenReason: null,
    yourTurn: true,
    acceptedAt: null,
    projectId: null,
    createdAt: '2026-12-07T10:00:00Z',
    updatedAt: '2026-12-07T10:00:00Z',
    thread: [
      {
        id: 't1',
        side: 'producer',
        kind: 'offer',
        author: 'Acme Films',
        terms: [{ label: 'Option fee', value: '$6,000' }],
        note: 'We love it.',
        reason: null,
        createdAt: '2026-12-07T10:00:00Z',
      },
    ],
    ...over,
  } as unknown as OfferResource
}

let router: ReturnType<typeof createRouter>
async function mountAt(component: object, path: string, locale: 'en' | 'es' = 'en') {
  router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/write', name: 'write', component: MyContentPage },
      { path: '/write/new', name: 'write-new', component: { render: () => null } },
      { path: '/write/stories/:storyId', name: 'write-story', component: WriterStoryPage },
      {
        path: '/write/stories/:storyId/edit',
        name: 'write-story-edit',
        component: { render: () => null },
      },
      { path: '/write/offers', name: 'write-offers', component: WriterOffersPage },
      { path: '/write/offers/:offerId', name: 'write-offer', component: OfferRoomPage },
    ],
  })
  await router.push(path)
  const wrapper = mountUi(
    component,
    { global: { plugins: [createAppI18n(locale), router] } },
    locale,
  )
  await flushPromises()
  return wrapper
}

beforeEach(() => {
  localStorage.clear()
  document.body.innerHTML = ''
  setActivePinia(createPinia())
  setToken('uuid|prodmee_t')
  vi.clearAllMocks()
  confirmState.pending = null
  toastState.toasts = []
  vi.mocked(api.v1MeStoriesDocumentsIndex).mockResolvedValue(reply(200, { data: [] }))
  vi.mocked(api.v1MeStoriesRequests).mockResolvedValue(reply(200, { data: [] }))
  vi.mocked(api.v1MeOffersIndex).mockResolvedValue(reply(200, { data: [] }))
  vi.mocked(api.v1MeContentCounts).mockResolvedValue(
    reply(200, { data: { offers: 0, requests: 0 } }),
  )
})

describe("the writer's story page: access requests, interest, offers", () => {
  it('lists the requests (company, who, the note ticked, status); Grant after confirming', async () => {
    vi.mocked(api.v1MeStoriesShow).mockResolvedValue(reply(200, { data: story() }))
    vi.mocked(api.v1MeStoriesRequests)
      .mockResolvedValueOnce(
        reply(200, {
          data: [
            request(),
            request({ id: 'r2', companyName: 'Gamma Pictures', status: 'granted' }),
            request({ id: 'r3', companyName: 'Delta', status: 'declined' }),
          ],
        }),
      )
      .mockResolvedValue(reply(200, { data: [request({ status: 'granted' })] }))
    vi.mocked(api.v1MeRequestsAnswer).mockResolvedValue(
      reply(200, { data: request({ status: 'granted' }) }),
    )
    const wrapper = await mountAt(WriterStoryPage, '/write/stories/s1')
    expect(wrapper.get('[data-test="story-interest"]').text()).toBe('2 companies interested')
    const rows = wrapper.findAll('[data-test="access-request"]')
    expect(rows.map((r) => r.get('[data-test="access-company"]').text())).toEqual([
      'Acme Films',
      'Gamma Pictures',
      'Delta',
    ])
    expect(rows.map((r) => r.get('[data-test="access-status"]').text())).toEqual([
      'Pending',
      'Granted',
      'Declined',
    ])
    expect(rows[0]!.text()).toContain('Olga Ruiz')
    expect(rows[0]!.get('[data-test="access-acknowledged"]').text()).toContain('confidential')
    // Pending: Grant and Decline; granted: Revoke; declined: nothing.
    expect(rows[0]!.find('[data-test="access-grant"]').exists()).toBe(true)
    expect(rows[0]!.find('[data-test="access-decline"]').exists()).toBe(true)
    expect(rows[1]!.find('[data-test="access-revoke"]').exists()).toBe(true)
    expect(rows[1]!.find('[data-test="access-grant"]').exists()).toBe(false)
    expect(rows[2]!.find('button').exists()).toBe(false)
    await expectNoA11yViolations(document.body)

    await rows[0]!.get('[data-test="access-grant"]').trigger('click')
    expect(confirmState.pending?.title).toBe('Grant access to Acme Films?')
    settleConfirm(true)
    await flushPromises()
    expect(api.v1MeRequestsAnswer).toHaveBeenCalledWith('r1', 'grant')
    expect(toastState.toasts.map((t) => t.message)).toContain('Access granted to Acme Films.')
    expect(wrapper.findAll('[data-test="access-request"]')).toHaveLength(1)
  })

  it('Decline and Revoke ask first; cancelling sends nothing', async () => {
    vi.mocked(api.v1MeStoriesShow).mockResolvedValue(reply(200, { data: story() }))
    vi.mocked(api.v1MeStoriesRequests).mockResolvedValue(
      reply(200, { data: [request(), request({ id: 'r2', status: 'granted' })] }),
    )
    vi.mocked(api.v1MeRequestsAnswer).mockResolvedValue(reply(200, { data: request() }))
    const wrapper = await mountAt(WriterStoryPage, '/write/stories/s1')
    await wrapper.get('[data-test="access-decline"]').trigger('click')
    expect(confirmState.pending?.title).toBe('Decline the request of Acme Films?')
    settleConfirm(false)
    await flushPromises()
    expect(api.v1MeRequestsAnswer).not.toHaveBeenCalled()
    await wrapper.get('[data-test="access-revoke"]').trigger('click')
    expect(confirmState.pending?.title).toBe('Revoke the access of Acme Films?')
    settleConfirm(true)
    await flushPromises()
    expect(api.v1MeRequestsAnswer).toHaveBeenCalledWith('r2', 'revoke')
  })

  it('the offers on this story: a banner when some wait for the writer, the rows open their rooms', async () => {
    vi.mocked(api.v1MeStoriesShow).mockResolvedValue(reply(200, { data: story() }))
    vi.mocked(api.v1MeOffersIndex).mockResolvedValue(
      reply(200, {
        data: [
          offer(),
          offer({ id: 'o2', companyName: 'Gamma', status: 'awaiting_producer', yourTurn: false }),
        ],
      }),
    )
    const wrapper = await mountAt(WriterStoryPage, '/write/stories/s1')
    expect(api.v1MeOffersIndex).toHaveBeenCalledWith({ story: 's1' })
    expect(wrapper.get('[data-test="story-offers-waiting"]').text()).toContain(
      'You have 1 offer waiting on this story.',
    )
    expect(wrapper.get('[data-test="story-offers-review"]').attributes('href')).toBe(
      '/write/offers',
    )
    const rows = wrapper.get('[data-test="story-offers"]').findAll('[data-test="offer-row"]')
    expect(rows.map((r) => r.attributes('href'))).toEqual(['/write/offers/o1', '/write/offers/o2'])
  })

  it('W1: Back to My content', async () => {
    vi.mocked(api.v1MeStoriesShow).mockResolvedValue(reply(200, { data: story() }))
    const wrapper = await mountAt(WriterStoryPage, '/write/stories/s1')
    const back = wrapper.get('[data-test="story-back"]')
    expect(back.text()).toBe('Back to My content')
    expect(back.attributes('href')).toBe('/write')
  })

  it('My content cards show how many companies are interested', async () => {
    vi.mocked(api.v1MeStoriesIndex).mockResolvedValue(
      reply(200, { data: [story(), story({ id: 's2', interest: 1 })] }),
    )
    const wrapper = await mountAt(MyContentPage, '/write', 'es')
    expect(wrapper.findAll('[data-test="story-interest"]').map((i) => i.text())).toEqual([
      '2 empresas interesadas',
      '1 empresa interesada',
    ])
  })
})

describe('Offers (the writer)', () => {
  it('needs-reply first and highlighted, then the rest; their pills', async () => {
    vi.mocked(api.v1MeOffersIndex).mockResolvedValue(
      reply(200, {
        data: [
          offer({ id: 'a', storyTitle: 'A', status: 'awaiting_producer', yourTurn: false }),
          offer({ id: 'b', storyTitle: 'B', status: 'accepted', yourTurn: false }),
          offer({ id: 'c', storyTitle: 'C', status: 'awaiting_writer', yourTurn: true }),
          offer({ id: 'd', storyTitle: 'D', status: 'withdrawn', yourTurn: false }),
          offer({ id: 'e', storyTitle: 'E', status: 'declined', yourTurn: false }),
          offer({ id: 'f', storyTitle: 'F', status: 'frozen', yourTurn: false }),
        ],
      }),
    )
    const wrapper = await mountAt(WriterOffersPage, '/write/offers')
    const rows = wrapper.findAll('[data-test="offer-row"]')
    expect(rows.map((r) => r.get('[data-test="offer-title"]').text())).toEqual([
      'C',
      'A',
      'B',
      'D',
      'E',
      'F',
    ])
    expect(rows.map((r) => r.get('[data-test="offer-pill"]').text())).toEqual([
      'Needs your reply',
      'Awaiting producer',
      'Accepted',
      'Withdrawn',
      'Declined',
      'Paused',
    ])
    expect(rows[0]!.classes()).toContain('offers__row--yours')
    expect(rows[0]!.get('[data-test="offer-meta"]').text()).toBe('From Acme Films')
    await expectNoA11yViolations(document.body)
  })

  it('empty', async () => {
    const wrapper = await mountAt(WriterOffersPage, '/write/offers')
    expect(wrapper.get('[data-test="writer-offers-empty"]').text()).toContain('No offers yet')
  })
})

describe('the offer room (writer)', () => {
  it('your turn: the banners, Decline, Counter and Accept; Back to Offers', async () => {
    vi.mocked(api.v1MeOffersShow).mockResolvedValue(reply(200, { data: offer() }))
    const wrapper = await mountAt(OfferRoomPage, '/write/offers/o1')
    expect(wrapper.get('[data-test="offer-pill"]').text()).toBe('Needs your reply')
    expect(wrapper.get('[data-test="offer-exclusive"]').text()).toBe(
      'This is an exclusive offer. If you accept, your content is locked to Acme Films for 12 months and other offers pause.',
    )
    expect(wrapper.get('[data-test="offer-accept-banner"]').text()).toContain(
      'Signature and any payment happen outside Prodmee.',
    )
    for (const b of ['offer-decline', 'offer-counter', 'offer-accept'])
      expect(wrapper.find(`[data-test="${b}"]`).exists(), b).toBe(true)
    expect(wrapper.get('[data-test="offer-back"]').attributes('href')).toBe('/write/offers')
    expect(wrapper.get('[data-test="thread-message"]').classes()).toContain('thread__msg--them')
    await expectNoA11yViolations(document.body)
  })

  it('Accept asks first, then accepts', async () => {
    vi.mocked(api.v1MeOffersShow)
      .mockResolvedValueOnce(reply(200, { data: offer() }))
      .mockResolvedValue(reply(200, { data: offer({ status: 'accepted', yourTurn: false }) }))
    vi.mocked(api.v1MeOffersAccept).mockResolvedValue(
      reply(200, { data: offer({ status: 'accepted', yourTurn: false }) }),
    )
    const wrapper = await mountAt(OfferRoomPage, '/write/offers/o1')
    await wrapper.get('[data-test="offer-accept"]').trigger('click')
    expect(confirmState.pending?.title).toBe('Accept this offer?')
    expect(confirmState.pending?.message).toContain('under option for 12 months')
    settleConfirm(true)
    await flushPromises()
    expect(api.v1MeOffersAccept).toHaveBeenCalledWith('o1', {})
    expect(wrapper.get('[data-test="offer-pill"]').text()).toBe('Accepted')
    expect(wrapper.find('[data-test="offer-actions"]').exists()).toBe(false)
    expect(wrapper.get('[data-test="offer-accepted"]').text()).toContain('Acme Films')
  })

  it('Counter: terms and a message', async () => {
    vi.mocked(api.v1MeOffersShow).mockResolvedValue(reply(200, { data: offer() }))
    vi.mocked(api.v1MeOffersCounter).mockResolvedValue(reply(200, { data: offer() }))
    const wrapper = await mountAt(OfferRoomPage, '/write/offers/o1')
    await wrapper.get('[data-test="offer-counter"]').trigger('click')
    await wrapper.get('[data-test="term-value"]').setValue('$9,000')
    await wrapper.get('[data-test="answer-note"]').setValue('A little more?')
    await wrapper.get('[data-test="answer-form"]').trigger('submit')
    await flushPromises()
    expect(api.v1MeOffersCounter).toHaveBeenCalledWith('o1', {
      terms: [{ label: 'Option fee', value: '$9,000' }],
      note: 'A little more?',
    })
  })

  it('P4 run 3: Sícala opens the counter form filled (a term and a message); the writer sends it', async () => {
    vi.mocked(api.v1MeOffersShow).mockResolvedValue(reply(200, { data: offer() }))
    vi.mocked(api.v1MeOffersCounter).mockResolvedValue(reply(200, { data: offer() }))
    const wrapper = await mountAt(
      OfferRoomPage,
      '/write/offers/o1?counter=1&termLabel=option%20FEE&termValue=%249%2C000&note=A%20little%20more%3F',
    )
    // The form is open with Sícala's suggestion; nothing was sent.
    expect(wrapper.find('[data-test="answer-form"]').exists()).toBe(true)
    expect(api.v1MeOffersCounter).not.toHaveBeenCalled()
    expect((wrapper.get('[data-test="term-value"]').element as HTMLInputElement).value).toBe(
      '$9,000',
    )
    expect((wrapper.get('[data-test="answer-note"]').element as HTMLTextAreaElement).value).toBe(
      'A little more?',
    )
    await wrapper.get('[data-test="answer-form"]').trigger('submit')
    await flushPromises()
    expect(api.v1MeOffersCounter).toHaveBeenCalledWith('o1', {
      terms: [{ label: 'Option fee', value: '$9,000' }],
      note: 'A little more?',
    })
  })

  it('P4 run 3: a filled counter is not opened when it is not the writer’s turn', async () => {
    vi.mocked(api.v1MeOffersShow).mockResolvedValue(
      reply(200, { data: offer({ yourTurn: false }) }),
    )
    const wrapper = await mountAt(OfferRoomPage, '/write/offers/o1?counter=1&note=Hi')
    expect(wrapper.find('[data-test="answer-form"]').exists()).toBe(false)
  })

  it('Decline asks first, with an optional note', async () => {
    vi.mocked(api.v1MeOffersShow).mockResolvedValue(reply(200, { data: offer() }))
    vi.mocked(api.v1MeOffersDecline).mockResolvedValue(
      reply(200, { data: offer({ status: 'declined', yourTurn: false }) }),
    )
    const wrapper = await mountAt(OfferRoomPage, '/write/offers/o1')
    await wrapper.get('[data-test="offer-decline"]').trigger('click')
    await flushPromises()
    expect(api.v1MeOffersDecline).not.toHaveBeenCalled()
    const note = document.querySelector('[data-test="offer-decline-note"]') as HTMLTextAreaElement
    note.value = 'Not this time.'
    note.dispatchEvent(new Event('input', { bubbles: true }))
    ;(document.querySelector('[data-test="offer-decline-confirm"]') as HTMLButtonElement).click()
    await flushPromises()
    expect(api.v1MeOffersDecline).toHaveBeenCalledWith('o1', { note: 'Not this time.' })
  })

  it('paused or closed: its banner and no buttons', async () => {
    for (const [over, test, text] of [
      [{ status: 'frozen', frozenReason: 'withdrawn' }, 'offer-paused', 'you withdrew the story'],
      [{ status: 'withdrawn' }, 'offer-closed', 'Acme Films withdrew this offer.'],
      [{ status: 'declined' }, 'offer-closed', 'You declined this offer.'],
      [{ status: 'awaiting_producer' }, 'offer-pill', 'Awaiting producer'],
    ] as const) {
      vi.mocked(api.v1MeOffersShow).mockResolvedValue(
        reply(200, { data: offer({ ...over, yourTurn: false } as Partial<OfferResource>) }),
      )
      const wrapper = await mountAt(OfferRoomPage, '/write/offers/o1')
      expect(wrapper.get(`[data-test="${test}"]`).text()).toContain(text)
      expect(wrapper.find('[data-test="offer-actions"]').exists(), over.status).toBe(false)
      expect(wrapper.find('[data-test="offer-accept-banner"]').exists()).toBe(false)
      wrapper.unmount()
    }
  })
})
