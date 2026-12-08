import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'

import * as api from '@/api/generated/prodmee'
import type { OfferResource, StoryDetailResource } from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { useCompanyStore } from '@/shared/company/companyStore'
import { confirmState, settleConfirm } from '@/shared/design-system/confirm'
import { toastState } from '@/shared/design-system/toast'
import { createAppI18n } from '@/i18n'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import DealRoomPage from './DealRoomPage.vue'
import DiscoverPage from './DiscoverPage.vue'
import ProducerStoryPage from './ProducerStoryPage.vue'

/* P4 run 2 (access and deals), the producer's side: the story page, Make an offer, My offers, the deal room. */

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
    v1ContentStoriesRequests: vi.fn(),
    v1ContentStoriesOffers: vi.fn(),
    v1ContentOffersIndex: vi.fn(),
    v1ContentOffersShow: vi.fn(),
    v1ContentOffersRevise: vi.fn(),
    v1ContentOffersWithdraw: vi.fn(),
    v1ContentCounts: vi.fn(),
    v1MeCompanies: vi.fn(),
  }
})

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const ACME = '0192f0c8-0000-7000-8000-00000000000a'

function as(role: string): void {
  const company = useCompanyStore()
  company.companies = [{ id: ACME, name: 'Acme Films', role, logo: null } as never]
  company.select(ACME)
}

let router: ReturnType<typeof createRouter>
async function mountAt(component: object, path: string) {
  router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/content', name: 'content', component: DiscoverPage },
      { path: '/content/stories/:storyId', name: 'content-story', component: ProducerStoryPage },
      { path: '/content/offers/:offerId', name: 'content-offer', component: DealRoomPage },
      { path: '/projects/:projectId', name: 'project', component: { render: () => null } },
    ],
  })
  await router.push(path)
  const wrapper = mountUi(component, { global: { plugins: [createAppI18n('en'), router] } })
  await flushPromises()
  return wrapper
}

const gated = {
  id: 'm2',
  name: 'Pilot script',
  kind: 'script',
  visibility: 'gated',
  unlocked: false,
  type: null,
  sizeBytes: null,
  pages: null,
}
const publicOne = {
  id: 'm1',
  name: 'One-pager',
  kind: 'one_pager',
  visibility: 'public',
  unlocked: true,
  type: 'application/pdf',
  sizeBytes: 204800,
  pages: 2,
}

function detail(over: Partial<StoryDetailResource> = {}): StoryDetailResource {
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
    penName: 'R. Vega',
    representation: null,
    publishedAt: '2026-12-06T10:00:00Z',
    materials: [publicOne, gated],
    access: null,
    offerId: null,
    offerStatus: null,
    ownStory: false,
    canRequest: true,
    canOffer: true,
    ...over,
  } as StoryDetailResource
}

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
    yourTurn: false,
    acceptedAt: null,
    projectId: null,
    createdAt: '2026-12-07T10:00:00Z',
    updatedAt: '2026-12-07T10:00:00Z',
    thread: [
      {
        id: 't1',
        side: 'producer',
        kind: 'offer',
        author: 'Olga Ruiz',
        terms: [{ label: 'Option fee', value: '$6,000' }],
        note: 'We love it.',
        reason: null,
        createdAt: '2026-12-07T10:00:00Z',
      },
    ],
    ...over,
  } as unknown as OfferResource
}
const countered = (over: Partial<OfferResource> = {}) =>
  offer({
    status: 'awaiting_producer',
    yourTurn: true,
    thread: [
      ...(offer().thread as unknown as object[]),
      {
        id: 't2',
        side: 'writer',
        kind: 'counter',
        author: 'R. Vega',
        terms: [{ label: 'Option fee', value: '$9,000' }],
        note: 'A little more?',
        reason: null,
        createdAt: '2026-12-07T11:00:00Z',
      },
    ] as never,
    ...over,
  })

beforeEach(() => {
  localStorage.clear()
  document.body.innerHTML = ''
  setActivePinia(createPinia())
  setToken('uuid|prodmee_t')
  setCompany(ACME)
  vi.clearAllMocks()
  confirmState.pending = null
  toastState.toasts = []
  vi.mocked(api.v1ContentCounts).mockResolvedValue(reply(200, { data: { offers: 0, requests: 0 } }))
})

describe("a story's page: access to the gated materials", () => {
  // P4 walk fixes Z3 (Pedram's ruling of 2026-12-08): one request for every gated material, so one
  // button under the list ("Request access to gated materials"); a locked row shows its Gated badge.
  it('Request access opens the note to tick; only then the request goes; then Requested', async () => {
    as('member')
    vi.mocked(api.v1ContentStoriesShow)
      .mockResolvedValueOnce(reply(200, { data: detail({ canOffer: false }) }))
      .mockResolvedValue(
        reply(200, { data: detail({ access: 'pending', canRequest: false, canOffer: false }) }),
      )
    vi.mocked(api.v1ContentStoriesRequests).mockResolvedValue(
      reply(201, { data: { id: 'r1', status: 'pending' } }),
    )
    const wrapper = await mountAt(ProducerStoryPage, '/content/stories/s1')
    const [, gatedRow] = wrapper.findAll('[data-test="producer-material"]')
    expect(gatedRow!.get('[data-test="material-gated"]').text()).toBe('Gated')
    expect(gatedRow!.find('[data-test="material-request"]').exists()).toBe(false)
    expect(wrapper.findAll('[data-test="material-request"]')).toHaveLength(1)
    expect(wrapper.get('[data-test="material-request"]').text()).toBe(
      'Request access to gated materials',
    )
    await wrapper.get('[data-test="material-request"]').trigger('click')
    await flushPromises()
    const send = document.querySelector('[data-test="request-send"]') as HTMLButtonElement
    expect(document.querySelector('[data-test="request-dialog"]')?.textContent).toContain(
      'I will keep these materials confidential and use them only to evaluate this story.',
    )
    expect(document.body.textContent).toContain('The request covers every gated material of')
    expect(send.disabled).toBe(true)
    await expectNoA11yViolations(document.body)
    const tick = document.querySelector(
      '[data-test="request-acknowledge"] input',
    ) as HTMLInputElement
    tick.click()
    await flushPromises()
    expect(send.disabled).toBe(false)
    send.click()
    await flushPromises()
    expect(api.v1ContentStoriesRequests).toHaveBeenCalledWith('s1', { acknowledged: true })
    expect(wrapper.get('[data-test="material-requested"]').text()).toBe('Requested')
    expect(wrapper.find('[data-test="material-request"]').exists()).toBe(false)
    expect(wrapper.findAll('[data-test="producer-material"]')[1]!.text()).toContain('Gated')
  })

  it('granted: the gated material is Unlocked and opens', async () => {
    as('member')
    vi.mocked(api.v1ContentStoriesShow).mockResolvedValue(
      reply(200, {
        data: detail({
          access: 'granted',
          canRequest: false,
          materials: [publicOne, { ...gated, unlocked: true }],
        }),
      }),
    )
    const wrapper = await mountAt(ProducerStoryPage, '/content/stories/s1')
    const gatedRow = wrapper.findAll('[data-test="producer-material"]')[1]!
    expect(gatedRow.get('[data-test="material-visibility-badge"]').text()).toBe('Unlocked')
    expect(gatedRow.find('[data-test="material-open"]').exists()).toBe(true)
  })

  it('after a decline or a revoke, Request access shows again', async () => {
    as('member')
    for (const access of ['declined', 'revoked']) {
      vi.mocked(api.v1ContentStoriesShow).mockResolvedValue(
        reply(200, { data: detail({ access, canRequest: true }) }),
      )
      const wrapper = await mountAt(ProducerStoryPage, '/content/stories/s1')
      expect(wrapper.find('[data-test="material-request"]').exists(), access).toBe(true)
      wrapper.unmount()
    }
  })

  it("the writer's own story: a note, no request, no offer", async () => {
    as('owner')
    vi.mocked(api.v1ContentStoriesShow).mockResolvedValue(
      reply(200, { data: detail({ ownStory: true, canRequest: false, canOffer: false }) }),
    )
    const wrapper = await mountAt(ProducerStoryPage, '/content/stories/s1')
    expect(wrapper.get('[data-test="story-own"]').text()).toContain('your own story')
    expect(wrapper.find('[data-test="material-request"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="story-make-offer"]').exists()).toBe(false)
  })
})

describe("a story's page: offers", () => {
  it('Make an offer for owners and admins; a member sees why there is none', async () => {
    as('owner')
    vi.mocked(api.v1ContentStoriesShow).mockResolvedValue(reply(200, { data: detail() }))
    const owner = await mountAt(ProducerStoryPage, '/content/stories/s1')
    expect(owner.get('[data-test="story-make-offer"]').text()).toBe('Make an offer')
    expect(owner.find('[data-test="story-members-hint"]').exists()).toBe(false)
    owner.unmount()

    as('member')
    vi.mocked(api.v1ContentStoriesShow).mockResolvedValue(
      reply(200, { data: detail({ canOffer: false }) }),
    )
    const member = await mountAt(ProducerStoryPage, '/content/stories/s1')
    expect(member.find('[data-test="story-make-offer"]').exists()).toBe(false)
    expect(member.get('[data-test="story-members-hint"]').text()).toBe(
      'Owners and admins of Acme Films make offers.',
    )
  })

  it('under option with another producer: the lock, no Make an offer', async () => {
    as('owner')
    vi.mocked(api.v1ContentStoriesShow).mockResolvedValue(
      reply(200, { data: detail({ status: 'optioned', canOffer: false }) }),
    )
    const wrapper = await mountAt(ProducerStoryPage, '/content/stories/s1')
    expect(wrapper.get('[data-test="story-locked"]').text()).toContain('under option')
    expect(wrapper.find('[data-test="story-make-offer"]').exists()).toBe(false)
    await expectNoA11yViolations(document.body)
  })

  it('our live offer: View your offer; our accepted deal: Open deal, no lock', async () => {
    as('member')
    vi.mocked(api.v1ContentStoriesShow).mockResolvedValue(
      reply(200, {
        data: detail({ offerId: 'o1', offerStatus: 'awaiting_writer', canOffer: false }),
      }),
    )
    const live = await mountAt(ProducerStoryPage, '/content/stories/s1')
    expect(live.get('[data-test="story-our-offer"]').text()).toBe('View your offer')
    expect(live.get('[data-test="story-our-offer"]').attributes('href')).toBe('/content/offers/o1')
    live.unmount()

    vi.mocked(api.v1ContentStoriesShow).mockResolvedValue(
      reply(200, {
        data: detail({
          status: 'optioned',
          offerId: 'o1',
          offerStatus: 'accepted',
          canOffer: false,
        }),
      }),
    )
    const deal = await mountAt(ProducerStoryPage, '/content/stories/s1')
    expect(deal.get('[data-test="story-our-offer"]').text()).toBe('Open deal')
    expect(deal.find('[data-test="story-locked"]').exists()).toBe(false)
  })
})

describe('Make an offer', () => {
  async function openDialog() {
    as('owner')
    vi.mocked(api.v1ContentStoriesShow).mockResolvedValue(reply(200, { data: detail() }))
    const wrapper = await mountAt(ProducerStoryPage, '/content/stories/s1')
    await wrapper.get('[data-test="story-make-offer"]').trigger('click')
    await flushPromises()
    return wrapper
  }
  const q = <T extends Element = HTMLElement>(sel: string) => document.querySelector(sel) as T
  const all = (sel: string) => [...document.querySelectorAll<HTMLInputElement>(sel)]
  const type = async (el: HTMLInputElement | HTMLTextAreaElement, value: string) => {
    el.value = value
    el.dispatchEvent(new Event('input', { bubbles: true }))
    await flushPromises()
  }

  it('six deal types with their descriptions; at least one term; a 1–36 month window', async () => {
    await openDialog()
    const types = all('[data-test^="deal-type-"]')
    expect(types.map((t) => t.getAttribute('data-test'))).toEqual([
      'deal-type-option',
      'deal-type-buyout',
      'deal-type-shopping',
      'deal-type-development',
      'deal-type-writing_fee',
      'deal-type-profit_share',
    ])
    expect(q('[data-test="deal-type-buyout"]').textContent).toContain(
      'Buy the rights outright, one payment.',
    )
    expect(q('[data-test="offer-form"]').textContent).toContain(
      'Signature and payment happen outside Prodmee.',
    )
    await expectNoA11yViolations(document.body)

    // No term: refused here, nothing sent.
    q<HTMLButtonElement>('[data-test="offer-send"]').click()
    await flushPromises()
    expect(q('[data-test="offer-terms-error"]').textContent).toContain('at least one term')
    // A term with no value.
    await type(all('[data-test="term-label"]')[0]!, 'Option fee')
    q<HTMLButtonElement>('[data-test="offer-send"]').click()
    await flushPromises()
    expect(q('[data-test="offer-terms-error"]').textContent).toContain('a name and a value')
    // A window out of range.
    await type(all('[data-test="term-value"]')[0]!, '$6,000')
    await type(q<HTMLInputElement>('[data-test="offer-months"]'), '40')
    q<HTMLButtonElement>('[data-test="offer-send"]').click()
    await flushPromises()
    expect(document.body.textContent).toContain('The window is 1 to 36 months.')
    expect(api.v1ContentStoriesOffers).not.toHaveBeenCalled()
  })

  it('sends the offer and opens its deal room', async () => {
    vi.mocked(api.v1ContentStoriesOffers).mockResolvedValue(reply(201, { data: offer() }))
    vi.mocked(api.v1ContentOffersShow).mockResolvedValue(reply(200, { data: offer() }))
    await openDialog()
    q<HTMLInputElement>('[data-test="deal-type-buyout"] input').click()
    await flushPromises()
    const select = q<HTMLSelectElement>('[data-test="offer-exclusive"]')
    select.value = 'no'
    select.dispatchEvent(new Event('change', { bubbles: true }))
    await type(q<HTMLInputElement>('[data-test="offer-months"]'), '18')
    await type(all('[data-test="term-label"]')[0]!, ' Price ')
    await type(all('[data-test="term-value"]')[0]!, '$50,000')
    q<HTMLButtonElement>('[data-test="term-add"]').click()
    await flushPromises()
    expect(all('[data-test="term-row"]')).toHaveLength(3)
    await type(q<HTMLTextAreaElement>('[data-test="offer-note"]'), 'We love it.')
    q<HTMLButtonElement>('[data-test="offer-send"]').click()
    await flushPromises()
    expect(api.v1ContentStoriesOffers).toHaveBeenCalledWith('s1', {
      dealType: 'buyout',
      exclusive: false,
      termMonths: 18,
      terms: [{ label: 'Price', value: '$50,000' }],
      note: 'We love it.',
    })
    expect(router.currentRoute.value.fullPath).toBe('/content/offers/o1')
  })

  it('a refusal says why (another open offer)', async () => {
    vi.mocked(api.v1ContentStoriesOffers).mockResolvedValue(
      reply(409, { error: { code: 'offer_exists', message: '…' } }),
    )
    await openDialog()
    await type(all('[data-test="term-label"]')[0]!, 'Fee')
    await type(all('[data-test="term-value"]')[0]!, '$1')
    q<HTMLButtonElement>('[data-test="offer-send"]').click()
    await flushPromises()
    expect(q('[data-test="offer-refusal"]').textContent).toContain('already has an open offer')
  })
})

describe('My offers', () => {
  it('a counter to answer comes first and is highlighted; each row has its pill', async () => {
    as('member')
    vi.mocked(api.v1ContentStoriesIndex).mockResolvedValue(
      reply(200, { data: [], links: {}, meta: { next_cursor: null } }),
    )
    vi.mocked(api.v1ContentOffersIndex).mockResolvedValue(
      reply(200, {
        data: [
          offer({ id: 'a', storyTitle: 'A', status: 'awaiting_writer' }),
          offer({ id: 'b', storyTitle: 'B', status: 'frozen', frozenReason: 'optioned' }),
          offer({ id: 'c', storyTitle: 'C', status: 'awaiting_producer', yourTurn: true }),
          offer({ id: 'd', storyTitle: 'D', status: 'accepted' }),
          offer({ id: 'e', storyTitle: 'E', status: 'withdrawn' }),
          offer({ id: 'f', storyTitle: 'F', status: 'declined' }),
        ],
      }),
    )
    const wrapper = await mountAt(DiscoverPage, '/content?tab=offers')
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
      'Counter received',
      'Awaiting writer',
      'Paused',
      'Deal active',
      'Withdrawn',
      'Declined',
    ])
    expect(rows[0]!.classes()).toContain('offers__row--yours')
    expect(rows[1]!.classes()).not.toContain('offers__row--yours')
    expect(rows[0]!.get('[data-test="offer-meta"]').text()).toBe('Writer: R. Vega')
    expect(rows[0]!.get('[data-test="offer-type"]').text()).toBe('Option')
    expect(rows[0]!.attributes('href')).toBe('/content/offers/c')
    await expectNoA11yViolations(document.body)
  })

  it('empty: the prototype’s words', async () => {
    as('owner')
    vi.mocked(api.v1ContentStoriesIndex).mockResolvedValue(
      reply(200, { data: [], links: {}, meta: { next_cursor: null } }),
    )
    vi.mocked(api.v1ContentOffersIndex).mockResolvedValue(reply(200, { data: [] }))
    const wrapper = await mountAt(DiscoverPage, '/content?tab=offers')
    expect(wrapper.get('[data-test="my-offers-empty"]').text()).toContain('No offers yet')
  })
})

describe('the deal room (producer)', () => {
  it('awaiting the writer: the thread, the exclusive lock, Withdraw (owners) after confirming', async () => {
    as('owner')
    vi.mocked(api.v1ContentOffersShow)
      .mockResolvedValueOnce(reply(200, { data: offer() }))
      .mockResolvedValue(reply(200, { data: offer({ status: 'withdrawn' }) }))
    vi.mocked(api.v1ContentOffersWithdraw).mockResolvedValue(
      reply(200, { data: offer({ status: 'withdrawn' }) }),
    )
    const wrapper = await mountAt(DealRoomPage, '/content/offers/o1')
    expect(wrapper.get('[data-test="deal-pill"]').text()).toBe('Awaiting writer')
    expect(wrapper.get('[data-test="deal-pen-name"]').text()).toBe('R. Vega')
    expect(wrapper.get('[data-test="deal-window"]').text()).toBe('Exclusive · 12 months')
    const message = wrapper.get('[data-test="thread-message"]')
    expect(message.get('[data-test="thread-author"]').text()).toBe('Olga Ruiz')
    expect(message.get('[data-test="thread-terms"]').text()).toContain('Option fee')
    expect(message.get('[data-test="thread-note"]').text()).toContain('We love it.')
    expect(message.classes()).toContain('thread__msg--me')
    expect(wrapper.get('[data-test="deal-exclusive"]').text()).toContain('12 months')
    expect(wrapper.find('[data-test="deal-respond"]').exists()).toBe(false)
    expect(wrapper.get('[data-test="deal-back"]').attributes('href')).toBe('/content?tab=offers')
    await expectNoA11yViolations(document.body)

    await wrapper.get('[data-test="deal-withdraw"]').trigger('click')
    expect(confirmState.pending?.title).toBe('Withdraw this offer?')
    settleConfirm(true)
    await flushPromises()
    expect(api.v1ContentOffersWithdraw).toHaveBeenCalledWith('o1')
    expect(wrapper.get('[data-test="deal-pill"]').text()).toBe('Withdrawn')
    expect(wrapper.find('[data-test="deal-withdraw"]').exists()).toBe(false)
  })

  it("the writer's counter: Respond to counter, the rows start from the counter's terms", async () => {
    as('admin')
    vi.mocked(api.v1ContentOffersShow).mockResolvedValue(reply(200, { data: countered() }))
    vi.mocked(api.v1ContentOffersRevise).mockResolvedValue(reply(200, { data: offer() }))
    const wrapper = await mountAt(DealRoomPage, '/content/offers/o1')
    expect(wrapper.get('[data-test="deal-pill"]').text()).toBe('Counter received')
    const them = wrapper.findAll('[data-test="thread-message"]')[1]!
    expect(them.classes()).toContain('thread__msg--them')
    await wrapper.get('[data-test="deal-respond"]').trigger('click')
    const labels = wrapper.findAll<HTMLInputElement>('[data-test="term-label"]')
    const values = wrapper.findAll<HTMLInputElement>('[data-test="term-value"]')
    expect(labels.map((l) => l.element.value)).toEqual(['Option fee'])
    expect(values.map((v) => v.element.value)).toEqual(['$9,000'])
    await values[0]!.setValue('$8,000')
    await wrapper.get('[data-test="answer-note"]').setValue('Meet in the middle.')
    await wrapper.get('[data-test="answer-form"]').trigger('submit')
    await flushPromises()
    expect(api.v1ContentOffersRevise).toHaveBeenCalledWith('o1', {
      terms: [{ label: 'Option fee', value: '$8,000' }],
      note: 'Meet in the middle.',
    })
  })

  it('"Use these terms" puts the counter\'s terms back; a revision needs a term or a message', async () => {
    as('owner')
    vi.mocked(api.v1ContentOffersShow).mockResolvedValue(reply(200, { data: countered() }))
    const wrapper = await mountAt(DealRoomPage, '/content/offers/o1')
    await wrapper.get('[data-test="deal-respond"]').trigger('click')
    await wrapper.get('[data-test="term-label"]').setValue('')
    await wrapper.get('[data-test="term-value"]').setValue('')
    await wrapper.get('[data-test="answer-form"]').trigger('submit')
    expect(wrapper.get('[data-test="answer-error"]').text()).toBe('Add a term or a message.')
    expect(api.v1ContentOffersRevise).not.toHaveBeenCalled()
    await wrapper.get('[data-test="answer-use-terms"]').trigger('click')
    expect((wrapper.get('[data-test="term-value"]').element as HTMLInputElement).value).toBe(
      '$9,000',
    )
  })

  it('a member reads only: no Withdraw, no Respond', async () => {
    as('member')
    vi.mocked(api.v1ContentOffersShow).mockResolvedValue(reply(200, { data: countered() }))
    const wrapper = await mountAt(DealRoomPage, '/content/offers/o1')
    expect(wrapper.find('[data-test="deal-withdraw"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="deal-respond"]').exists()).toBe(false)
    expect(wrapper.get('[data-test="deal-members-read"]').text()).toContain('read this deal')
  })

  it("paused: its reason, Prodmee's note in the thread, Withdraw still there", async () => {
    as('owner')
    vi.mocked(api.v1ContentOffersShow).mockResolvedValue(
      reply(200, {
        data: offer({
          status: 'frozen',
          frozenReason: 'optioned',
          thread: [
            ...(offer().thread as unknown as object[]),
            {
              id: 't3',
              side: 'prodmee',
              kind: 'freeze',
              author: null,
              terms: null,
              note: null,
              reason: 'optioned',
              createdAt: '2026-12-07T12:00:00Z',
            },
          ] as never,
        }),
      }),
    )
    const wrapper = await mountAt(DealRoomPage, '/content/offers/o1')
    expect(wrapper.get('[data-test="deal-pill"]').text()).toBe('Paused')
    expect(wrapper.get('[data-test="deal-paused"]').text()).toBe(
      'Paused: the story is under option elsewhere. You can withdraw this offer.',
    )
    expect(wrapper.get('[data-test="thread-prodmee"]').text()).toContain(
      'Prodmee paused this offer: the story is under option elsewhere.',
    )
    expect(wrapper.find('[data-test="deal-exclusive"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="deal-withdraw"]').exists()).toBe(true)
  })

  it('accepted: Deal active and Open project', async () => {
    as('member')
    vi.mocked(api.v1ContentOffersShow).mockResolvedValue(
      reply(200, { data: offer({ status: 'accepted', projectId: 'p9' }) }),
    )
    const wrapper = await mountAt(DealRoomPage, '/content/offers/o1')
    expect(wrapper.get('[data-test="deal-pill"]').text()).toBe('Deal active')
    expect(wrapper.get('[data-test="deal-accepted"]').text()).toContain('in your slate')
    expect(wrapper.get('[data-test="deal-open-project"]').attributes('href')).toBe('/projects/p9')
    expect(wrapper.find('[data-test="deal-withdraw"]').exists()).toBe(false)
  })
})
