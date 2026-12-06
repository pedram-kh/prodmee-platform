import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, ref } from 'vue'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'

import * as api from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { useAuthStore } from '@/shared/auth/authStore'
import { toastState } from '@/shared/design-system/toast'
import { createAppI18n } from '@/i18n'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import ProjectBoard from './ProjectBoard.vue'
import ProjectChecklist from './ProjectChecklist.vue'
import ProjectComments from './ProjectComments.vue'
import ProjectLinks from './ProjectLinks.vue'
import ProjectOptionsSettings from './ProjectOptionsSettings.vue'
import { card, detail } from './fixtures'
import { phaseOfStage } from './checklistPhase'
import { choiceBody, choiceValue } from './labels'
import { useSlateStore, type SlateMeta } from './slateStore'
import { useChoiceOptions } from './useChoiceOptions'
import { useProjectMove } from './useProjectMove'

vi.mock('@/api/generated/prodmee', () => ({
  v1MeCompanies: vi.fn(),
  v1SlateMeta: vi.fn(),
  v1SlateOptionsIndex: vi.fn(),
  v1SlateOptionsStore: vi.fn(),
  v1SlateOptionsUpdate: vi.fn(),
  v1SlateOptionsDestroy: vi.fn(),
  v1ProjectsStage: vi.fn(),
  v1ProjectsShow: vi.fn(),
  v1ProjectsChecklist: vi.fn(),
  v1ProjectsCommentsIndex: vi.fn(),
  v1ProjectsCommentsStore: vi.fn(),
  v1ProjectsCommentsDestroy: vi.fn(),
  v1ProjectsLinksStore: vi.fn(),
  v1ProjectsLinksDestroy: vi.fn(),
}))

const ACME = '0192f0c8-0000-7000-8000-00000000000a'
const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const meta = JSON.parse(
  readFileSync(resolve(process.cwd(), '../contracts/slate-meta.json'), 'utf8'),
) as SlateMeta
const flat = (o: Record<string, unknown>, prefix = ''): string[] =>
  Object.entries(o).flatMap(([k, v]) =>
    typeof v === 'object' && v !== null
      ? flat(v as Record<string, unknown>, `${prefix}${k}.`)
      : [`${prefix}${k}`],
  )

async function signedIn(role = 'owner'): Promise<void> {
  vi.mocked(api.v1MeCompanies).mockResolvedValue(
    reply(200, { data: [{ id: ACME, name: 'Acme', role, logo: null }] }),
  )
  setCompany(ACME)
  const { useCompanyStore } = await import('@/shared/company/companyStore')
  await useCompanyStore().load()
  vi.mocked(api.v1SlateMeta).mockResolvedValue(reply(200, { data: meta }))
  vi.mocked(api.v1SlateOptionsIndex).mockResolvedValue(
    reply(200, {
      data: {
        formats: [
          { id: 'f1', kind: 'format', name: 'Telenovela', hidden: false, usage: 2 },
          { id: 'f2', kind: 'format', name: 'Old one', hidden: true, usage: 0 },
        ],
        genres: [],
      },
    }),
  )
  await useSlateStore().load()
}

beforeEach(() => {
  document.body.innerHTML = ''
  localStorage.clear()
  setActivePinia(createPinia())
  setToken('uuid|t')
  vi.clearAllMocks()
  toastState.toasts = []
})

describe('the Slate codes (contracts/slate-meta.json)', () => {
  it('every stage, format, genre, phase and checklist item has an English and a Spanish label', () => {
    for (const locale of ['en', 'es'] as const) {
      const i18n = createAppI18n(locale)
      const t = (key: string) => i18n.global.t(key)
      const keys = [
        ...meta.stages.map((c) => `slate.stage.${c}`),
        ...meta.formats.map((c) => `slate.format.${c}`),
        ...meta.genres.map((c) => `slate.genre.${c}`),
        ...meta.checklist.map((p) => `slate.checklist.phase.${p.phase}`),
        ...meta.checklist.flatMap((p) => p.items.map((k) => `slate.checklist.item.${k}`)),
      ]
      for (const key of keys) expect(t(key), `${locale} ${key}`).not.toBe(key)
    }
    expect(meta.formats).toHaveLength(8)
    expect(meta.genres).toHaveLength(24)
    expect(flat(meta as unknown as Record<string, unknown>).length).toBeGreaterThan(0)
  })

  it('a choice is one select value for a built-in item or a company option', () => {
    expect(choiceValue({ code: 'film', optionId: null, name: null, hidden: false })).toBe('c:film')
    expect(choiceValue({ code: null, optionId: 'f1', name: 'Telenovela', hidden: false })).toBe(
      'o:f1',
    )
    expect(choiceBody('c:film')).toEqual({ code: 'film' })
    expect(choiceBody('o:f1')).toEqual({ optionId: 'f1' })
    expect(choiceBody('')).toBeNull()
  })
})

/* eslint-disable vue/one-component-per-file -- small harness components for composables */
describe('the format dropdown (C7)', () => {
  it("lists the built-in items, then the company's visible ones; a hidden one only when it is the current value", async () => {
    await signedIn()
    let options: ReturnType<ReturnType<typeof useChoiceOptions>['formats']> = []
    let withHidden: typeof options = []
    mountUi(
      defineComponent({
        setup() {
          const choices = useChoiceOptions()
          options = choices.formats(null)
          withHidden = choices.formats({
            code: null,
            optionId: 'f2',
            name: 'Old one',
            hidden: true,
          })
          return () => h('div')
        },
      }),
    )
    expect(options.map((o) => o.label)).toEqual([
      'Series',
      'Film',
      'Vertical',
      'Reality',
      'Docuseries',
      'Docufollow',
      'Documentary',
      'Other',
      'Telenovela',
    ])
    expect(withHidden[withHidden.length - 1]).toEqual({ value: 'o:f2', label: 'Old one (hidden)' })
  })
})

describe('ProjectBoard', () => {
  const projects = [
    card({ id: 'p1', title: 'First', stage: 'packaging', stageChangedAt: '2026-11-15T10:00:00Z' }),
    card({
      id: 'p2',
      title: 'Second',
      stage: 'packaging',
      stageChangedAt: '2026-11-15T11:00:00Z',
      checklist: { done: 9, total: 27 },
    }),
    card({ id: 'p3', title: 'Third', stage: 'idea' }),
  ]

  function board(canMove = true) {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/:any(.*)*', component: { render: () => null } },
        { path: '/projects/:projectId', name: 'project', component: { render: () => null } },
      ],
    })
    return mountUi(ProjectBoard, {
      props: { projects, stages: meta.stages, canMove },
      global: { plugins: [createAppI18n('en'), router] },
    })
  }

  it('draws eight columns with counts, "Empty" columns, and the most recently moved card first', async () => {
    const wrapper = board()
    expect(wrapper.findAll('[data-column]')).toHaveLength(8)
    expect(wrapper.get('[data-test="count-packaging"]').text()).toBe('2')
    expect(wrapper.get('[data-test="column-delivered"]').text()).toContain('— Empty —')
    expect(
      wrapper
        .get('[data-test="column-packaging"]')
        .findAll('[data-project]')
        .map((c) => c.attributes('data-project')),
    ).toEqual(['p2', 'p1'])
    expect(wrapper.get('[data-project="p2"] [data-test="card-progress"]').text()).toBe('33%')
    expect(wrapper.find('[data-project="p1"] [data-test="card-progress"]').exists()).toBe(false)
    await expectNoA11yViolations(wrapper.element)
  })

  it('moves a card by keyboard: Space picks it up, arrows choose a column, Space drops; every step is announced', async () => {
    const wrapper = board()
    const link = wrapper.get('[data-project="p3"] [data-test="card-link"]')
    await link.trigger('keydown', { key: ' ' })
    await link.trigger('keydown', { key: 'ArrowRight' })
    await link.trigger('keydown', { key: 'ArrowRight' })
    expect(wrapper.get('[data-test="column-packaging"]').classes()).toContain('col--target')
    await link.trigger('keydown', { key: ' ' })
    const announced = wrapper.emitted('announce')?.map((e) => e[0])
    expect(announced).toEqual([
      'Picked up Third, in Idea. Left and Right choose a stage, Space drops, Escape cancels.',
      'Over Development.',
      'Over Packaging.',
    ])
    expect(wrapper.emitted('move')?.[0]?.[1]).toBe('packaging')
  })

  it('Escape cancels a keyboard move; nothing moves', async () => {
    const wrapper = board()
    const link = wrapper.get('[data-project="p3"] [data-test="card-link"]')
    await link.trigger('keydown', { key: ' ' })
    await link.trigger('keydown', { key: 'ArrowRight' })
    await link.trigger('keydown', { key: 'Escape' })
    expect(wrapper.emitted('move')).toBeUndefined()
    expect(wrapper.emitted('announce')?.slice(-1)[0]?.[0]).toBe('Third was not moved.')
  })

  it('without the right to move, cards have no Move menu and the keyboard does nothing', async () => {
    const wrapper = board(false)
    expect(wrapper.find('[data-test="card-move"]').exists()).toBe(false)
    await wrapper
      .get('[data-project="p3"] [data-test="card-link"]')
      .trigger('keydown', { key: ' ' })
    expect(wrapper.emitted('announce')).toBeUndefined()
  })

  it('a drop on another column moves the card there', async () => {
    const wrapper = board()
    const data = { setData: vi.fn(), effectAllowed: '', dropEffect: '' }
    await wrapper
      .get('[data-project="p3"] [data-test="card-link"]')
      .trigger('dragstart', { dataTransfer: data })
    await wrapper.get('[data-test="column-financing"]').trigger('dragover', { dataTransfer: data })
    await wrapper.get('[data-test="column-financing"]').trigger('drop', { dataTransfer: data })
    expect(wrapper.emitted('move')?.[0]?.[1]).toBe('financing')
  })
})

// CH-007 F2 (Pedram 2026-11-30): Archived, the board's last column.
describe('ProjectBoard: the Archived column (CH-007 F2)', () => {
  const live = card({ id: 'p1', title: 'Live', stage: 'idea', canArchive: true })
  const locked = card({ id: 'p2', title: 'Locked', stage: 'idea', canArchive: false })
  const gone = card({
    id: 'p9',
    title: 'Gone',
    stage: 'financing',
    archivedAt: '2026-11-20T10:00:00Z',
    canArchive: true,
  })
  const goneLocked = card({
    id: 'p8',
    title: 'Gone locked',
    stage: 'idea',
    archivedAt: '2026-11-20T10:00:00Z',
    canArchive: false,
  })
  const data = () => ({ setData: vi.fn(), effectAllowed: '', dropEffect: '' })

  function board(open: boolean, cards = [gone, goneLocked]) {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/:any(.*)*', component: { render: () => null } },
        { path: '/projects/:projectId', name: 'project', component: { render: () => null } },
      ],
    })
    return mountUi(ProjectBoard, {
      props: {
        projects: [live, locked],
        stages: meta.stages,
        canMove: true,
        archived: { count: 2, open, loading: false, cards: open ? cards : [] },
      },
      global: { plugins: [createAppI18n('en'), router] },
    })
  }

  // CH-011 X7: the text button "Show" became the header's arrow ("Expand"), as on every column.
  it('is the ninth and last column, collapsed to its count; Expand asks for its cards', async () => {
    const wrapper = board(false)
    const columns = wrapper.findAll('[data-column]').map((c) => c.attributes('data-column'))
    expect(columns).toHaveLength(9)
    expect(columns[8]).toBe('archived')
    expect(wrapper.get('[data-test="count-archived"]').text()).toBe('2')
    expect(wrapper.get('[data-test="column-body-archived"]').isVisible()).toBe(false)
    const toggle = wrapper.get('[data-test="archived-toggle"]')
    expect(toggle.attributes('aria-expanded')).toBe('false')
    expect(toggle.attributes('title')).toBe('Expand')
    expect(toggle.attributes('aria-label')).toBe('Expand Archived')
    await toggle.trigger('click')
    expect(wrapper.emitted('toggleArchived')).toHaveLength(1)
    await expectNoA11yViolations(wrapper.element)
  })

  it('X7: a stage column collapses to a strip (name and count), remembered; Archived starts collapsed', async () => {
    useAuthStore().user = { id: 'u7', name: 'Ana' } as never
    const wrapper = board(false)
    await wrapper.get('[data-test="collapse-idea"]').trigger('click')
    expect(wrapper.get('[data-test="column-idea"]').classes()).toContain('col--collapsed')
    expect(wrapper.get('[data-test="column-body-idea"]').isVisible()).toBe(false)
    expect(wrapper.get('[data-test="count-idea"]').text()).toBe('2')
    expect(wrapper.get('[data-test="column-archived"]').classes()).toContain('col--collapsed')
    expect(JSON.parse(localStorage.getItem('prodmee.board.slate.collapsed.u7')!)).toEqual([
      'archived',
      'idea',
    ])
    await expectNoA11yViolations(wrapper.element)
  })

  it('expanded, shows its cards', async () => {
    const wrapper = board(true)
    expect(wrapper.get('[data-test="archived-toggle"]').attributes('aria-expanded')).toBe('true')
    expect(
      wrapper
        .get('[data-test="column-body-archived"]')
        .findAll('[data-project]')
        .map((c) => c.attributes('data-project')),
    ).toEqual(['p9', 'p8'])
    await expectNoA11yViolations(wrapper.element)
  })

  it('a card dropped in is archived (the page asks first); one that may not be archived is refused', async () => {
    const wrapper = board(false)
    const target = wrapper.get('[data-test="column-archived"]')
    let d = data()
    await wrapper
      .get('[data-project="p1"] [data-test="card-link"]')
      .trigger('dragstart', { dataTransfer: d })
    await target.trigger('dragover', { dataTransfer: d })
    expect(target.classes()).toContain('col--target')
    await target.trigger('drop', { dataTransfer: d })
    expect(wrapper.emitted('archive')?.[0]?.[0]).toMatchObject({ id: 'p1' })

    d = data()
    await wrapper
      .get('[data-project="p2"] [data-test="card-link"]')
      .trigger('dragstart', { dataTransfer: d })
    await target.trigger('dragover', { dataTransfer: d })
    expect(target.classes()).not.toContain('col--target')
    await target.trigger('drop', { dataTransfer: d })
    expect(wrapper.emitted('archive')).toHaveLength(1)
    expect(wrapper.emitted('move')).toBeUndefined()
  })

  it('an archived card dropped on a stage is restored there; one that may not be restored does not move', async () => {
    const wrapper = board(true)
    let d = data()
    await wrapper
      .get('[data-project="p9"] [data-test="card-link"]')
      .trigger('dragstart', { dataTransfer: d })
    await wrapper.get('[data-test="column-production"]').trigger('dragover', { dataTransfer: d })
    await wrapper.get('[data-test="column-production"]').trigger('drop', { dataTransfer: d })
    expect(wrapper.emitted('restore')?.[0]?.[1]).toBe('production')
    expect(wrapper.emitted('move')).toBeUndefined()

    d = data()
    await wrapper
      .get('[data-project="p8"] [data-test="card-link"]')
      .trigger('dragstart', { dataTransfer: d })
    await wrapper.get('[data-test="column-production"]').trigger('drop', { dataTransfer: d })
    expect(wrapper.emitted('restore')).toHaveLength(1)
    expect(wrapper.find('[data-project="p8"] [data-test="card-move"]').exists()).toBe(false)
  })

  it('the keyboard and the ⋯ menu offer Archived by the same rule', async () => {
    const wrapper = board(false)
    const link = wrapper.get('[data-project="p1"] [data-test="card-link"]')
    await link.trigger('keydown', { key: ' ' })
    for (let i = 0; i < 8; i++) await link.trigger('keydown', { key: 'ArrowRight' })
    expect(wrapper.get('[data-test="column-archived"]').classes()).toContain('col--target')
    await link.trigger('keydown', { key: ' ' })
    expect(wrapper.emitted('archive')?.[0]?.[0]).toMatchObject({ id: 'p1' })
    expect(wrapper.emitted('announce')?.slice(-1)[0]?.[0]).toBe('Over Archived.')

    // The locked card's keyboard stops at Delivered.
    const other = wrapper.get('[data-project="p2"] [data-test="card-link"]')
    await other.trigger('keydown', { key: ' ' })
    for (let i = 0; i < 9; i++) await other.trigger('keydown', { key: 'ArrowRight' })
    expect(wrapper.get('[data-test="column-archived"]').classes()).not.toContain('col--target')
    await other.trigger('keydown', { key: 'Escape' })
    expect(wrapper.emitted('archive')).toHaveLength(1)
  })
})

describe('useProjectMove (C2)', () => {
  function harness(start = card({ stage: 'packaging' })) {
    const projects = ref([start])
    const said: string[] = []
    let move!: ReturnType<typeof useProjectMove>['move']
    mountUi(
      defineComponent({
        setup() {
          move = useProjectMove(projects, (m) => said.push(m)).move
          return () => h('div')
        },
      }),
    )
    return { projects, said, move: (to: string) => move(projects.value[0]!, to) }
  }

  it("moves at once and keeps the server's answer", async () => {
    vi.mocked(api.v1ProjectsStage).mockResolvedValue(
      reply(200, { data: detail({ stage: 'financing', stageChangedAt: '2026-11-15T12:00:00Z' }) }),
    )
    const h1 = harness()
    const pending = h1.move('financing')
    expect(h1.projects.value[0]?.stage).toBe('financing')
    await pending
    expect(api.v1ProjectsStage).toHaveBeenCalledWith('p1', { from: 'packaging', to: 'financing' })
    expect(h1.projects.value[0]?.stageChangedAt).toBe('2026-11-15T12:00:00Z')
  })

  it('on a conflict, shows the card at its real stage, says so, and announces it', async () => {
    vi.mocked(api.v1ProjectsStage).mockResolvedValue(
      reply(409, { error: { code: 'stage_conflict', message: '' } }),
    )
    vi.mocked(api.v1ProjectsShow).mockResolvedValue(
      reply(200, { data: detail({ stage: 'production' }) }),
    )
    const h1 = harness()
    await h1.move('financing')
    expect(h1.projects.value[0]?.stage).toBe('production')
    const message =
      'Someone moved The Invisible Border to Production before you. It is shown there now.'
    expect(h1.said[h1.said.length - 1]).toBe(message)
    expect(toastState.toasts.map((t) => t.message)).toContain(message)
  })

  it('on any other failure, puts the card back', async () => {
    vi.mocked(api.v1ProjectsStage).mockResolvedValue(reply(500, {}))
    const h1 = harness()
    await h1.move('financing')
    expect(h1.projects.value[0]?.stage).toBe('packaging')
    expect(h1.said[h1.said.length - 1]).toBe(
      'The project could not be moved. It is back where it was.',
    )
  })
})

describe('the project page sections', () => {
  it('the checklist shows who ticked an item and when, and sends the value wanted', async () => {
    await signedIn()
    const project = detail({
      checklist: {
        done: 1,
        total: 27,
        items: [
          { key: 'dev_deck', doneBy: { id: 'u1', name: 'Ana' }, doneAt: '2026-11-12T09:00:00Z' },
        ],
      },
    })
    vi.mocked(api.v1ProjectsChecklist).mockResolvedValue(reply(200, { data: project }))
    const wrapper = mountUi(ProjectChecklist, { props: { project } })
    expect(wrapper.get('[data-test="checklist-progress"]').text()).toBe('1/27 · 4%')
    expect(wrapper.get('[data-test="check-who-dev_deck"]').text()).toBe('Ana · Nov 12')
    await wrapper.get('[data-test="check-dev_bible"]').setValue(true)
    expect(api.v1ProjectsChecklist).toHaveBeenCalledWith(project.id, 'dev_bible', { done: true })
    await expectNoA11yViolations(wrapper.element)
  })

  it('the checklist is an accordion: the stage phase open, each phase a disclosure with its count', async () => {
    await signedIn()
    const project = detail({
      stage: 'financing',
      checklist: {
        done: 1,
        total: 27,
        items: [
          { key: 'dev_deck', doneBy: { id: 'u1', name: 'Ana' }, doneAt: '2026-11-12T09:00:00Z' },
        ],
      },
    })
    const wrapper = mountUi(ProjectChecklist, { props: { project } })
    const toggle = (phase: string) => wrapper.get(`[data-test="check-phase-toggle-${phase}"]`)
    const items = (phase: string) => wrapper.get(`[data-test="check-phase-${phase}"] ul`)
    // The phase of the stage (financing) is open; the others are closed.
    expect(toggle('financing').attributes('aria-expanded')).toBe('true')
    expect(items('financing').isVisible()).toBe(true)
    for (const phase of [
      'development',
      'preproduction',
      'production',
      'postproduction',
      'delivery',
    ]) {
      expect(toggle(phase).attributes('aria-expanded'), phase).toBe('false')
      expect(items(phase).isVisible(), phase).toBe(false)
    }
    // The button controls its list; its name says the phase and its count.
    expect(toggle('development').attributes('aria-controls')).toBe(
      items('development').attributes('id'),
    )
    expect(toggle('development').text()).toContain('Development')
    expect(toggle('development').text()).toContain('1/5')
    expect(toggle('development').text()).toContain('1 of 5 done')
    // Opening and closing; the total is unchanged.
    await toggle('development').trigger('click')
    expect(toggle('development').attributes('aria-expanded')).toBe('true')
    expect(items('development').isVisible()).toBe(true)
    await toggle('financing').trigger('click')
    expect(items('financing').isVisible()).toBe(false)
    expect(wrapper.get('[data-test="checklist-progress"]').text()).toBe('1/27 · 4%')
    // Every item is reachable: 27 boxes, each in a phase that opens.
    expect(wrapper.findAll('input[type="checkbox"]')).toHaveLength(27)
    await expectNoA11yViolations(wrapper.element)
  })

  it('every stage opens a phase that exists; idea and packaging open development', () => {
    const stages = [
      'idea',
      'development',
      'packaging',
      'financing',
      'preproduction',
      'production',
      'postproduction',
      'delivered',
    ]
    const phases = [
      'development',
      'financing',
      'preproduction',
      'production',
      'postproduction',
      'delivery',
    ]
    for (const stage of stages) expect(phases, stage).toContain(phaseOfStage(stage))
    expect(phaseOfStage('idea')).toBe('development')
    expect(phaseOfStage('packaging')).toBe('development')
    expect(phaseOfStage('delivered')).toBe('delivery')
  })

  it('comments: delete only where the server allows it; a gone author is "Deleted user"', async () => {
    vi.mocked(api.v1ProjectsCommentsIndex).mockResolvedValue(
      reply(200, {
        data: [
          {
            id: 'c1',
            body: 'Mine',
            author: { id: 'u1', name: 'Ana', photo: null },
            authorName: null,
            createdAt: '2026-11-15T10:00:00Z',
            canDelete: true,
          },
          {
            id: 'c2',
            body: 'Orphan',
            author: null,
            authorName: null,
            createdAt: '2026-11-14T10:00:00Z',
            canDelete: false,
          },
        ],
        meta: { nextCursor: null },
      }),
    )
    const wrapper = mountUi(ProjectComments, { props: { project: detail() } })
    await flushPromises()
    expect(
      wrapper.get('[data-test="comment-c1"]').find('[data-test="comment-delete"]').exists(),
    ).toBe(true)
    expect(
      wrapper.get('[data-test="comment-c2"]').find('[data-test="comment-delete"]').exists(),
    ).toBe(false)
    expect(wrapper.get('[data-test="comment-c2"]').text()).toContain('Deleted user')
    await expectNoA11yViolations(wrapper.element)
  })

  it("links show the server's message under the address field", async () => {
    vi.mocked(api.v1ProjectsLinksStore).mockResolvedValue(
      reply(422, {
        error: {
          code: 'validation_failed',
          message: '',
          fields: { url: ['Use a web address (http or https).'] },
        },
      }),
    )
    const wrapper = mountUi(ProjectLinks, { props: { project: detail() } })
    await wrapper.get('[data-test="link-url"]').setValue('javascript:alert(1)')
    await wrapper.get('[data-test="link-form"]').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Use a web address (http or https).')
    await expectNoA11yViolations(wrapper.element)
  })

  it('a reader without the right to change sees no forms', async () => {
    await signedIn('member')
    const project = detail({
      can: {
        update: false,
        comment: false,
        managePeople: false,
        managePartners: false,
        managePartnerPeople: false,
        leave: false,
        archive: false,
        restore: false,
        manageDocuments: false,
        removeCover: false,
        autofill: false,
        share: false,
        seeBudget: false,
        editBudget: false,
        seeShortlist: false,
        editShortlist: false,
        editPrepro: false,
        seeMedia: false,
        manageDistribution: false,
      },
    })
    vi.mocked(api.v1ProjectsCommentsIndex).mockResolvedValue(
      reply(200, { data: [], meta: { nextCursor: null } }),
    )
    expect(
      mountUi(ProjectLinks, { props: { project } }).find('[data-test="link-form"]').exists(),
    ).toBe(false)
    expect(
      mountUi(ProjectComments, { props: { project } }).find('[data-test="comment-form"]').exists(),
    ).toBe(false)
    expect(
      mountUi(ProjectChecklist, { props: { project } })
        .get('[data-test="check-dev_deck"]')
        .attributes('disabled'),
    ).toBeDefined()
  })
})

describe('Settings → project formats and genres (C7)', () => {
  it('offers Delete only for an option no project uses, and lists the built-in items', async () => {
    await signedIn()
    const wrapper = mountUi(ProjectOptionsSettings)
    await flushPromises()
    const used = wrapper.get('[data-test="option-f1"]')
    const unused = wrapper.get('[data-test="option-f2"]')
    expect(used.find('[data-test="option-delete"]').exists()).toBe(false)
    expect(used.text()).toContain('Used by 2 projects')
    expect(unused.find('[data-test="option-delete"]').exists()).toBe(true)
    expect(unused.text()).toContain('Hidden')
    expect(wrapper.get('[data-test="options-formats"]').text()).toContain('Docufollow')
    await expectNoA11yViolations(wrapper.element)
  })

  it("shows the server's reason when a name repeats a built-in one", async () => {
    await signedIn()
    vi.mocked(api.v1SlateOptionsStore).mockResolvedValue(
      reply(422, {
        error: {
          code: 'validation_failed',
          message: '',
          fields: { name: ['This one is already in the built-in list.'] },
        },
      }),
    )
    const wrapper = mountUi(ProjectOptionsSettings)
    await flushPromises()
    await wrapper.get('[data-test="option-add-formats"]').setValue('Series')
    await wrapper.get('[data-test="options-formats"] form').trigger('submit')
    await flushPromises()
    expect(api.v1SlateOptionsStore).toHaveBeenCalledWith('formats', { name: 'Series' })
    expect(wrapper.text()).toContain('This one is already in the built-in list.')
  })
})
