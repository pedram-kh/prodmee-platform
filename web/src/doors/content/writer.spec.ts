import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'

import * as api from '@/api/generated/prodmee'
import type { StoryDocumentResource, StoryResource } from '@/api/generated/prodmee'
import { setToken } from '@/api/session'
import { confirmState, settleConfirm } from '@/shared/design-system/confirm'
import { toastState } from '@/shared/design-system/toast'
import { createAppI18n } from '@/i18n'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import MyContentPage from './MyContentPage.vue'
import StoryEditorPage from './StoryEditorPage.vue'
import StoryMaterials from './StoryMaterials.vue'
import WriterStoryPage from './WriterStoryPage.vue'
import { storyStatusKey } from './content'
import { writerOf } from './writer'

/* P4 (content, run 1), the writer's screens: My content, the story editor, its materials, its page. */

vi.mock('@/api/generated/prodmee', async (original) => {
  const actual = await original<typeof import('@/api/generated/prodmee')>()
  return {
    // The fixed lists (formats, genres, stages, kinds, languages, file types) are the real ones.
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
    v1MeStoriesStore: vi.fn(),
    v1MeStoriesUpdate: vi.fn(),
    v1MeStoriesPublish: vi.fn(),
    v1MeStoriesWithdraw: vi.fn(),
    v1MeStoriesDocumentsIndex: vi.fn(),
    v1MeStoriesDocumentsUpload: vi.fn(),
    v1MeStoriesDocumentsConfirm: vi.fn(),
    v1MeStoriesDocumentsUploadState: vi.fn(),
    v1MeStoriesDocumentsUpdate: vi.fn(),
    v1MeStoriesDocumentsDestroy: vi.fn(),
    v1MeStoriesDocumentsLink: vi.fn(),
    v1MeStoriesVideosStart: vi.fn(),
    v1MeStoriesVideosPartUrls: vi.fn(),
    v1MeStoriesVideosParts: vi.fn(),
    v1MeStoriesVideosComplete: vi.fn(),
    v1MeCompanies: vi.fn(),
    // P4 run 2: the story page's access requests and offers.
    v1MeStoriesRequests: vi.fn(),
    v1MeOffersIndex: vi.fn(),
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
    status: 'draft',
    publishedAt: null,
    withdrawnAt: null,
    withdrawnByProdmee: false,
    withdrawReason: null,
    editable: true,
    interest: 0,
    createdAt: '2026-12-06T10:00:00Z',
    updatedAt: '2026-12-06T10:00:00Z',
    ...over,
  } as StoryResource
}

const material = (over: Partial<StoryDocumentResource> = {}): StoryDocumentResource =>
  ({
    id: 'm1',
    name: 'One-pager',
    kind: 'one_pager',
    visibility: 'gated',
    position: '1',
    status: 'ready',
    reason: null,
    type: 'application/pdf',
    sizeBytes: '204800',
    pages: '2',
    fileName: 'one-pager.pdf',
    ...over,
  }) as StoryDocumentResource

function routerAt(path: string) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/write', name: 'write', component: { render: () => null } },
      { path: '/write/new', name: 'write-new', component: StoryEditorPage },
      { path: '/write/stories/:storyId', name: 'write-story', component: WriterStoryPage },
      {
        path: '/write/stories/:storyId/edit',
        name: 'write-story-edit',
        component: StoryEditorPage,
      },
    ],
  })
  void router.push(path)
  return router
}

async function mountAt(component: object, path: string, locale: 'en' | 'es' = 'en') {
  const router = routerAt(path)
  await router.isReady()
  const wrapper = mountUi(
    component,
    { global: { plugins: [createAppI18n(locale), router] } },
    locale,
  )
  await flushPromises()
  return { wrapper, router }
}

beforeEach(() => {
  localStorage.clear()
  setActivePinia(createPinia())
  setToken('uuid|prodmee_t')
  vi.clearAllMocks()
  confirmState.pending = null
  toastState.toasts = []
  vi.mocked(api.v1MeStoriesDocumentsIndex).mockResolvedValue(reply(200, { data: [] }))
  vi.mocked(api.v1MeStoriesRequests).mockResolvedValue(reply(200, { data: [] }))
  vi.mocked(api.v1MeOffersIndex).mockResolvedValue(reply(200, { data: [] }))
})

describe('the writer persona and the story status', () => {
  it('reads the persona from /me (an object or null), whatever the generated type says', () => {
    expect(
      writerOf({
        writer: { id: 'w', penName: 'R. Vega', status: 'active' },
        contentEnabled: true,
      } as never),
    ).toEqual({ id: 'w', penName: 'R. Vega', status: 'active' })
    expect(writerOf({ writer: null } as never)).toBeNull()
    expect(writerOf(null)).toBeNull()
  })

  it('a story withdrawn by Prodmee has its own pill', () => {
    expect(storyStatusKey({ status: 'withdrawn', withdrawnByProdmee: true })).toBe(
      'story.withdrawnByProdmee',
    )
    expect(storyStatusKey({ status: 'withdrawn', withdrawnByProdmee: false })).toBe(
      'story.withdrawn',
    )
  })
})

describe('My content', () => {
  it('shows the empty state with Submit content', async () => {
    vi.mocked(api.v1MeStoriesIndex).mockResolvedValue(reply(200, { data: [] }))
    const { wrapper } = await mountAt(MyContentPage, '/write')
    expect(wrapper.get('[data-test="mine-empty"]').text()).toContain('No content yet')
    expect(wrapper.get('[data-test="write-submit"]').attributes('href')).toBe('/write/new')
    await expectNoA11yViolations(document.body)
  })

  it('shows each story: status pill, format, title, logline and the meter (EN and ES)', async () => {
    vi.mocked(api.v1MeStoriesIndex).mockResolvedValue(
      reply(200, {
        data: [
          story(),
          story({
            id: 's2',
            title: 'Marea',
            status: 'available',
            productionStage: 'pilot',
            stagePercent: 72,
          }),
          story({ id: 's3', title: 'Cerrada', status: 'withdrawn', withdrawnByProdmee: true }),
        ],
      }),
    )
    const { wrapper } = await mountAt(MyContentPage, '/write')
    const cards = wrapper.findAll('[data-test="story-card"]')
    expect(cards.map((c) => c.get('[data-test="story-status"]').text())).toEqual([
      'Draft',
      'Available',
      'Withdrawn by Prodmee',
    ])
    expect(cards[0]!.text()).toContain('Series · Drama')
    expect(cards[0]!.text()).toContain('Two sisters run a border town.')
    expect(cards[1]!.get('[role="progressbar"]').attributes('aria-valuenow')).toBe('72')
    expect(cards[1]!.get('[role="progressbar"]').attributes('aria-label')).toBe(
      'Pilot shot · 72% complete',
    )
    expect(cards[0]!.get('a').attributes('href')).toBe('/write/stories/s1')
    await expectNoA11yViolations(document.body)

    const es = await mountAt(MyContentPage, '/write', 'es')
    expect(es.wrapper.findAll('[data-test="story-status"]').map((b) => b.text())).toEqual([
      'Borrador',
      'Disponible',
      'Retirada por Prodmee',
    ])
  })
})

describe('the story editor', () => {
  it('saves a new draft, then opens its edit page; the materials are there from the start (Z2)', async () => {
    vi.mocked(api.v1MeStoriesStore).mockResolvedValue(reply(201, { data: story() }))
    vi.mocked(api.v1MeStoriesDocumentsIndex).mockResolvedValue(reply(200, { data: [] }))
    const { wrapper, router } = await mountAt(StoryEditorPage, '/write/new')
    // P4 walk fixes Z2 (Pedram 2026-12-08): no "save the draft first" notice; the upload is there.
    expect(wrapper.find('[data-test="materials-after-save"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="material-upload"]').exists()).toBe(true)
    expect(api.v1MeStoriesDocumentsIndex).not.toHaveBeenCalled()

    await wrapper.get('[data-test="story-title"]').setValue('La frontera')
    await wrapper.get('[data-test="story-logline"]').setValue('Two sisters run a border town.')
    await wrapper.get('[data-test="story-stage"]').setValue('packaged')
    await wrapper.get('[data-test="story-form"]').trigger('submit')
    await flushPromises()

    expect(api.v1MeStoriesStore).toHaveBeenCalledWith(
      expect.objectContaining({
        title: 'La frontera',
        format: 'series',
        genre: null,
        language: 'en',
        logline: 'Two sisters run a border town.',
        tagline: null,
        productionStage: 'packaged',
      }),
    )
    expect(router.currentRoute.value.fullPath).toBe('/write/stories/s1/edit')
    expect(toastState.toasts.map((t) => t.message)).toContain('Draft saved.')
    expect(wrapper.find('[data-test="story-materials"]').exists()).toBe(true)
    await expectNoA11yViolations(document.body)
  })

  it('Z2: choosing a file on a new story without a title marks the title, saves nothing, uploads nothing', async () => {
    const { wrapper, router } = await mountAt(StoryEditorPage, '/write/new')
    const input = wrapper.get('[data-test="material-upload"]')
    const file = new File(['%PDF-1.4'], 'deck.pdf', { type: 'application/pdf' })
    Object.defineProperty(input.element, 'files', { value: [file], configurable: true })
    await input.trigger('change')
    await flushPromises()
    expect(api.v1MeStoriesStore).not.toHaveBeenCalled()
    expect(api.v1MeStoriesDocumentsUpload).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('Add a title to save the draft before adding materials.')
    expect(document.activeElement).toBe(wrapper.get('[data-test="story-title"]').element)
    expect(router.currentRoute.value.fullPath).toBe('/write/new')
    await expectNoA11yViolations(document.body)
  })

  it('Z2: with a title, choosing a file saves the draft first, then uploads to it', async () => {
    vi.mocked(api.v1MeStoriesStore).mockResolvedValue(reply(201, { data: story() }))
    vi.mocked(api.v1MeStoriesDocumentsIndex).mockResolvedValue(reply(200, { data: [] }))
    vi.mocked(api.v1MeStoriesDocumentsUpload).mockResolvedValue(
      reply(422, { error: { code: 'too_many_materials', message: '…' } }),
    )
    const { wrapper, router } = await mountAt(StoryEditorPage, '/write/new')
    await wrapper.get('[data-test="story-title"]').setValue('La frontera')
    const input = wrapper.get('[data-test="material-upload"]')
    const file = new File(['%PDF-1.4'], 'deck.pdf', { type: 'application/pdf' })
    Object.defineProperty(input.element, 'files', { value: [file], configurable: true })
    await input.trigger('change')
    await flushPromises()
    expect(api.v1MeStoriesStore).toHaveBeenCalledWith(
      expect.objectContaining({ title: 'La frontera' }),
    )
    expect(router.currentRoute.value.fullPath).toBe('/write/stories/s1/edit')
    // The upload asked for the saved story (its refusal here only proves the order).
    expect(api.v1MeStoriesDocumentsUpload).toHaveBeenCalledWith('s1', expect.anything())
    expect(vi.mocked(api.v1MeStoriesStore).mock.invocationCallOrder[0]!).toBeLessThan(
      vi.mocked(api.v1MeStoriesDocumentsUpload).mock.invocationCallOrder[0]!,
    )
    expect(toastState.toasts.map((t) => t.message)).toContain('Draft saved.')
  })

  it('publishing without a logline says a story needs a title and a logline (EN and ES)', async () => {
    vi.mocked(api.v1MeStoriesShow).mockResolvedValue(reply(200, { data: story({ logline: '' }) }))
    vi.mocked(api.v1MeStoriesUpdate).mockResolvedValue(reply(200, { data: story({ logline: '' }) }))
    vi.mocked(api.v1MeStoriesPublish).mockResolvedValue(
      reply(422, { error: { code: 'story_not_publishable', message: '…' } }),
    )
    const { wrapper, router } = await mountAt(StoryEditorPage, '/write/stories/s1/edit')
    await wrapper.get('[data-test="story-publish"]').trigger('click')
    await flushPromises()
    expect(api.v1MeStoriesUpdate).toHaveBeenCalledOnce()
    expect(api.v1MeStoriesPublish).toHaveBeenCalledWith('s1')
    expect(wrapper.get('[data-test="story-refusal"]').text()).toBe(
      'A story needs a title and a logline before it can be published.',
    )
    expect(router.currentRoute.value.name).toBe('write-story-edit')

    const es = await mountAt(StoryEditorPage, '/write/stories/s1/edit', 'es')
    await es.wrapper.get('[data-test="story-publish"]').trigger('click')
    await flushPromises()
    expect(es.wrapper.get('[data-test="story-refusal"]').text()).toBe(
      'Una historia necesita título y logline para poder publicarse.',
    )
  })

  it('publishes and opens the story page', async () => {
    vi.mocked(api.v1MeStoriesShow).mockResolvedValue(reply(200, { data: story() }))
    vi.mocked(api.v1MeStoriesUpdate).mockResolvedValue(reply(200, { data: story() }))
    vi.mocked(api.v1MeStoriesPublish).mockResolvedValue(
      reply(200, { data: story({ status: 'available' }) }),
    )
    const { wrapper, router } = await mountAt(StoryEditorPage, '/write/stories/s1/edit')
    await wrapper.get('[data-test="story-publish"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/write/stories/s1')
  })

  it('a story that may not be edited shows a notice and no edit controls', async () => {
    vi.mocked(api.v1MeStoriesShow).mockResolvedValue(
      reply(200, { data: story({ status: 'optioned', editable: false }) }),
    )
    const { wrapper } = await mountAt(StoryEditorPage, '/write/stories/s1/edit')
    expect(wrapper.get('[data-test="story-not-editable"]').text()).toBe(
      'This story can no longer be edited.',
    )
    expect(wrapper.find('[data-test="story-form"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="material-upload"]').exists()).toBe(false)
  })
})

describe("a story's materials (the writer)", () => {
  const mount = async (list: StoryDocumentResource[], editable = true) => {
    vi.mocked(api.v1MeStoriesDocumentsIndex).mockResolvedValue(reply(200, { data: list }))
    const router = routerAt('/write')
    await router.isReady()
    const wrapper = mountUi(StoryMaterials, {
      props: { storyId: 's1', editable },
      global: { plugins: [createAppI18n('en'), router] },
    })
    await flushPromises()
    return wrapper
  }

  it('the Public/Gated switch sends the visibility (PATCH)', async () => {
    vi.mocked(api.v1MeStoriesDocumentsUpdate).mockResolvedValue(reply(204))
    const wrapper = await mount([material()])
    const sw = wrapper.get('[data-test="material-visibility"] [role="switch"]')
    expect(sw.attributes('aria-checked')).toBe('false')
    await sw.trigger('click')
    await flushPromises()
    expect(api.v1MeStoriesDocumentsUpdate).toHaveBeenCalledWith('s1', 'm1', {
      visibility: 'public',
    })
    expect(toastState.toasts.map((t) => t.message)).toContain('One-pager is now public.')
    await expectNoA11yViolations(document.body)
  })

  it('moves a material up and down; the first cannot go up, the last cannot go down', async () => {
    vi.mocked(api.v1MeStoriesDocumentsUpdate).mockResolvedValue(reply(204))
    const wrapper = await mount([material(), material({ id: 'm2', name: 'Deck', kind: 'deck' })])
    const rows = wrapper.findAll('[data-test="material"]')
    expect(rows[0]!.get('[data-test="material-up"]').attributes('disabled')).toBeDefined()
    expect(rows[1]!.get('[data-test="material-down"]').attributes('disabled')).toBeDefined()
    await rows[1]!.get('[data-test="material-up"]').trigger('click')
    await flushPromises()
    expect(api.v1MeStoriesDocumentsUpdate).toHaveBeenCalledWith('s1', 'm2', { move: 'up' })
  })

  it('removes only after confirming', async () => {
    vi.mocked(api.v1MeStoriesDocumentsDestroy).mockResolvedValue(reply(204))
    const wrapper = await mount([material()])
    await wrapper.get('[data-test="material-remove"]').trigger('click')
    await flushPromises()
    expect(confirmState.pending?.title).toBe('Remove this material?')
    settleConfirm(false)
    await flushPromises()
    expect(api.v1MeStoriesDocumentsDestroy).not.toHaveBeenCalled()

    await wrapper.get('[data-test="material-remove"]').trigger('click')
    await flushPromises()
    settleConfirm(true)
    await flushPromises()
    expect(api.v1MeStoriesDocumentsDestroy).toHaveBeenCalledWith('s1', 'm1')
  })

  it('a refused upload says why: 20 materials a story, 2 GB a writer', async () => {
    vi.mocked(api.v1MeStoriesDocumentsUpload).mockResolvedValue(
      reply(422, { error: { code: 'too_many_materials', message: '…' } }),
    )
    const wrapper = await mount([])
    const input = wrapper.get('[data-test="material-upload"]')
    const file = new File(['%PDF-1.4'], 'deck.pdf', { type: 'application/pdf' })
    Object.defineProperty(input.element, 'files', { value: [file], configurable: true })
    await input.trigger('change')
    await flushPromises()
    expect(wrapper.get('[data-test="material-upload-error"]').text()).toContain(
      'A story can have at most 20 materials.',
    )

    vi.mocked(api.v1MeStoriesDocumentsUpload).mockResolvedValue(
      reply(422, { error: { code: 'storage_full', message: '…' } }),
    )
    await input.trigger('change')
    await flushPromises()
    expect(wrapper.get('[data-test="material-upload-error"]').text()).toContain(
      'Your storage is full (2 GB).',
    )
  })

  it('read-only: the Public/Gated pill and Open, no edit controls', async () => {
    const wrapper = await mount([material({ visibility: 'public' })], false)
    expect(wrapper.get('[data-test="material-visibility-badge"]').text()).toBe('Public')
    expect(wrapper.find('[data-test="material-open"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="material-visibility"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="material-remove"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="material-upload"]').exists()).toBe(false)
  })
})

describe("the writer's story page", () => {
  it('a published story: Edit and Withdraw (confirmed)', async () => {
    vi.mocked(api.v1MeStoriesShow).mockResolvedValue(
      reply(200, { data: story({ status: 'available', publishedAt: '2026-12-06T10:00:00Z' }) }),
    )
    vi.mocked(api.v1MeStoriesWithdraw).mockResolvedValue(
      reply(200, { data: story({ status: 'withdrawn' }) }),
    )
    const { wrapper } = await mountAt(WriterStoryPage, '/write/stories/s1')
    expect(document.querySelector('[data-test="story-publish"]')).toBeNull()
    const withdraw = document.querySelector<HTMLElement>('[data-test="story-withdraw"]')
    expect(withdraw).not.toBeNull()
    expect(document.querySelector('[data-test="story-edit"]')).not.toBeNull()
    withdraw!.click()
    await flushPromises()
    expect(confirmState.pending?.title).toBe('Withdraw this story?')
    settleConfirm(true)
    await flushPromises()
    expect(api.v1MeStoriesWithdraw).toHaveBeenCalledWith('s1')
    expect(wrapper.text()).toContain('Two sisters run a border town.')
  })

  it('a story Prodmee unpublished: the reason, no Edit, no Publish', async () => {
    vi.mocked(api.v1MeStoriesShow).mockResolvedValue(
      reply(200, {
        data: story({
          status: 'withdrawn',
          withdrawnByProdmee: true,
          withdrawReason: 'Copyright complaint',
          editable: false,
        }),
      }),
    )
    const { wrapper } = await mountAt(WriterStoryPage, '/write/stories/s1')
    expect(wrapper.get('[data-test="story-by-prodmee"]').text()).toContain(
      'Reason: Copyright complaint.',
    )
    expect(document.querySelector('[data-test="story-edit"]')).toBeNull()
    expect(document.querySelector('[data-test="story-publish"]')).toBeNull()
    expect(document.querySelector('[data-test="story-withdraw"]')).toBeNull()
  })
})
