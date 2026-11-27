import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { h } from 'vue'

import * as api from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { useAuthStore } from '@/shared/auth/authStore'
import PmConfirm from '@/shared/design-system/PmConfirm.vue'
import { toastState } from '@/shared/design-system/toast'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import GreenlightPipeline from './GreenlightPipeline.vue'
import { answer, ME, ok, person, pipeline, PROJECT_ID, reply } from './fixtures'
import type { PipelineAnswer, PipelineData } from './types'

/* P3 A7: the Greenlight tab's pipeline, per stage and per `can` flag. */

vi.mock('@/api/generated/prodmee', async (original) => ({
  ...(await original<typeof import('@/api/generated/prodmee')>()),
  v1GreenlightShow: vi.fn(),
  v1GreenlightStart: vi.fn(),
  v1GreenlightSubmit: vi.fn(),
  v1GreenlightApproversStore: vi.fn(),
  v1GreenlightApproversDestroy: vi.fn(),
  v1GreenlightManager: vi.fn(),
  v1GreenlightVote: vi.fn(),
  v1GreenlightClose: vi.fn(),
  v1GreenlightQuadrantsUpdate: vi.fn(),
  v1GreenlightSend: vi.fn(),
  v1GreenlightNeedsDevelopment: vi.fn(),
  v1GreenlightReopen: vi.fn(),
  v1GreenlightReconsider: vi.fn(),
  v1GreenlightNotesStore: vi.fn(),
  v1GreenlightNotesDestroy: vi.fn(),
}))

const $ = (sel: string) => document.querySelector<HTMLElement>(sel)
const $$ = (sel: string) => [...document.querySelectorAll<HTMLElement>(sel)]
const text = (sel: string) => $(sel)?.textContent?.replace(/\s+/g, ' ').trim() ?? ''

async function mountPipeline(a: PipelineAnswer) {
  vi.mocked(api.v1GreenlightShow).mockResolvedValue(ok(a))
  const wrapper = mountUi({
    render: () => h('div', [h(GreenlightPipeline, { projectId: PROJECT_ID }), h(PmConfirm)]),
  })
  await flushPromises()
  return wrapper
}

async function confirmYes(): Promise<void> {
  await flushPromises()
  $('[data-test="confirm-ok"]')!.click()
  await flushPromises()
}

const at = (stage: PipelineData['stage'], over: Partial<PipelineData> = {}) =>
  pipeline({ stage, ...over })

beforeEach(() => {
  document.body.innerHTML = ''
  setActivePinia(createPinia())
  setToken('uuid|t')
  setCompany('0192f0c8-0000-7000-8000-00000000000a')
  useAuthStore().user = {
    id: ME,
    email: 'me@example.test',
    name: 'Me',
    locale: 'en',
    platformRole: 'none',
  } as never
  toastState.toasts = []
  vi.clearAllMocks()
})

describe('GreenlightPipeline: not started', () => {
  it('offers "Start greenlight" as the one primary when the person may start it', async () => {
    const wrapper = await mountPipeline(answer(null, { start: true }))
    expect(text('[data-test="gl-empty"] h2')).toBe('This project is not in greenlight')
    expect($$('.pm-button--primary').map((b) => b.textContent?.trim())).toEqual([
      'Start greenlight',
    ])
    await expectNoA11yViolations(wrapper.element as HTMLElement)

    vi.mocked(api.v1GreenlightStart).mockResolvedValue(ok(answer(pipeline()), 201))
    $('[data-test="gl-start"]')!.click()
    await flushPromises()
    expect(api.v1GreenlightStart).toHaveBeenCalledWith(PROJECT_ID)
    // Re-rendered from the write's answer: the stepper is there, the empty state is gone.
    expect($('[data-test="gl-empty"]')).toBeNull()
    expect($('[data-test="gl-step-submission"]')?.dataset.state).toBe('current')
  })

  it('tells someone who may not start it that nobody has, with no button', async () => {
    await mountPipeline(answer(null, { start: false, run: false }))
    expect(text('[data-test="gl-empty"]')).toContain('Nobody has started')
    expect($('[data-test="gl-start"]')).toBeNull()
  })

  it('loading, error with retry, and not available', async () => {
    vi.mocked(api.v1GreenlightShow).mockResolvedValueOnce(reply(500, {}))
    mountUi(GreenlightPipeline, { props: { projectId: PROJECT_ID } })
    expect($('.pm-skeleton')).not.toBeNull()
    await flushPromises()
    expect(text('[data-test="gl-error"]')).toBe('The greenlight pipeline could not be loaded.')
    vi.mocked(api.v1GreenlightShow).mockResolvedValueOnce(reply(404, {}))
    $('[data-test="gl-retry"]')!.click()
    await flushPromises()
    expect(text('[data-test="gl-missing"] h2')).toBe('This pipeline is not available')
  })
})

describe('GreenlightPipeline: the stepper and Submission', () => {
  it('marks decided, current and later stages; the current one is open; a click opens another', async () => {
    const wrapper = await mountPipeline(answer(at('gutcheck')))
    expect($$('[data-test^="gl-step-"][data-state]').map((li) => li.dataset.state)).toEqual([
      'decided',
      'decided',
      'current',
      'later',
      'later',
      'later',
    ])
    expect($('[data-test="gl-body-gutcheck"]')).not.toBeNull()
    expect($('[data-test="gl-body-submission"]')).toBeNull()
    const toggle = $('[data-test="gl-step-toggle-submission"]')!
    expect(toggle.getAttribute('aria-expanded')).toBe('false')
    toggle.click()
    await flushPromises()
    expect(toggle.getAttribute('aria-expanded')).toBe('true')
    expect($('[data-test="gl-body-submission"]')).not.toBeNull()
    expect(text('[data-test="gl-header"]')).toContain('Gut-check and sign-off')
    expect(text('[data-test="gl-status"]')).toBe('In progress')
    await expectNoA11yViolations(wrapper.element as HTMLElement)
  })

  it('asks for the intake first; names approvers; "Intake complete" once both are named', async () => {
    const start = at('submission', { intake: { ...pipeline().intake, done: 2 } })
    await mountPipeline(answer(start))
    expect(text('[data-test="gl-intake-progress"]')).toBe('2 of 6 required fields')
    expect(text('[data-test="gl-submit-hint"]')).toContain('Complete the intake to move on')
    expect($('[data-test="gl-submit"]')).toBeNull()

    const named = at('submission', {
      intake: { ...pipeline().intake, done: 6, complete: true },
      approvers: { initial: [person(ME, 'Me')], gutcheck: [] },
    })
    vi.mocked(api.v1GreenlightApproversStore).mockResolvedValue(ok(answer(named)))
    const select = $('[data-test="gl-approver-add-initial"]') as HTMLSelectElement
    expect(select.getAttribute('aria-label')).toBe('Add an approver to Initial review')
    select.value = ME
    select.dispatchEvent(new Event('change'))
    await flushPromises()
    expect(api.v1GreenlightApproversStore).toHaveBeenCalledWith(PROJECT_ID, 'initial', {
      userId: ME,
    })
    expect(text('[data-test="gl-approvers-initial"]')).toContain('Me')
    expect(text('[data-test="gl-submit-hint"]')).toContain('Name approvers for Initial review')

    const ready = {
      ...named,
      approvers: { initial: [person(ME, 'Me')], gutcheck: [person('u-leo', 'Leo Lara')] },
    }
    vi.mocked(api.v1GreenlightApproversStore).mockResolvedValue(ok(answer(ready)))
    const gut = $('[data-test="gl-approver-add-gutcheck"]') as HTMLSelectElement
    gut.value = 'u-leo'
    gut.dispatchEvent(new Event('change'))
    await flushPromises()
    expect($$('.pm-button--primary').map((b) => b.textContent?.trim())).toEqual([
      'Intake complete, to Initial review',
    ])
    vi.mocked(api.v1GreenlightSubmit).mockResolvedValue(ok(answer(at('initial'))))
    $('[data-test="gl-submit"]')!.click()
    await flushPromises()
    expect(api.v1GreenlightSubmit).toHaveBeenCalledWith(PROJECT_ID)
    expect($('[data-test="gl-step-initial"]')?.dataset.state).toBe('current')
  })

  it('without `run`: no approver controls, no move, no manager picker', async () => {
    await mountPipeline(
      answer(at('submission', { approvers: { initial: [person(ME, 'Me')], gutcheck: [] } }), {
        run: false,
      }),
    )
    expect($('[data-test="gl-approver-add-initial"]')).toBeNull()
    expect($('[data-test="gl-approver-remove"]')).toBeNull()
    expect($('[data-test="gl-submit"]')).toBeNull()
    expect($('[data-test="gl-submit-hint"]')).toBeNull()
    expect($('[data-test="gl-manager"]')).toBeNull()
  })
})

describe('GreenlightPipeline: votes', () => {
  const initial = (over: Partial<PipelineData> = {}) =>
    at('initial', {
      approvers: { initial: [person(ME, 'Me'), person('u-mia', 'Mia Moreno')], gutcheck: [] },
      pool: [
        { ...person(ME, 'Me'), vote: null },
        { ...person('u-mia', 'Mia Moreno'), vote: 'no' },
      ],
      tally: { yes: 0, no: 1, abstain: 0, pool: 2 },
      ...over,
    })

  it("a pool member votes in the stage's words; their vote is marked", async () => {
    const wrapper = await mountPipeline(answer(initial(), { vote: true }))
    const block = $('[data-test="gl-vote-initial"]')!
    expect(block.querySelector('.glv__head')?.textContent?.trim()).toBe('Named approvers · 1 of 2')
    expect(
      [...block.querySelectorAll('[data-test="gl-voter-vote"]')].map((b) => b.textContent?.trim()),
    ).toEqual(['Waiting', 'No'])
    expect(
      [...block.querySelectorAll('.glv__buttons button')].map((b) => b.textContent?.trim()),
    ).toEqual(['Like it', 'Drop', 'Abstain'])
    await expectNoA11yViolations(wrapper.element as HTMLElement)

    const voted = initial({
      pool: [
        { ...person(ME, 'Me'), vote: 'yes' },
        { ...person('u-mia', 'Mia Moreno'), vote: 'no' },
      ],
    })
    vi.mocked(api.v1GreenlightVote).mockResolvedValue(ok(answer(voted, { vote: true })))
    $('[data-test="gl-vote-yes"]')!.click()
    await flushPromises()
    expect(api.v1GreenlightVote).toHaveBeenCalledWith(PROJECT_ID, 'initial', {
      round: 1,
      value: 'yes',
    })
    expect($('[data-test="gl-vote-yes"]')?.getAttribute('aria-pressed')).toBe('true')
    expect(text('[data-test="gl-my-vote"]')).toContain('Your vote: Yes')
  })

  it('someone outside the pool sees who decides, no buttons', async () => {
    await mountPipeline(answer(initial(), { vote: false }))
    expect($('[data-test="gl-vote-yes"]')).toBeNull()
    expect(text('[data-test="gl-vote-initial"]')).toContain(
      'The named approvers decide this step: Me, Mia Moreno.',
    )
  })

  it("an owner or admin closes the vote early; a 409 shows the API's message", async () => {
    await mountPipeline(answer(initial(), { decide: true }))
    expect(text('[data-test="gl-vote-close"]')).toBe('Close vote now (0–1)')
    vi.mocked(api.v1GreenlightClose).mockResolvedValue(
      reply(409, {
        error: { code: 'greenlight_quorum_missing', message: 'More than half the pool must vote.' },
      }),
    )
    $('[data-test="gl-vote-close"]')!.click()
    await confirmYes()
    expect(api.v1GreenlightClose).toHaveBeenCalledWith(PROJECT_ID, { stage: 'initial', round: 1 })
    expect(toastState.toasts.map((x) => [x.tone, x.message])).toEqual([
      ['error', 'More than half the pool must vote.'],
    ])
  })

  it('no close without a vote, and none for a member', async () => {
    await mountPipeline(
      answer(initial({ tally: { yes: 0, no: 0, abstain: 0, pool: 2 } }), { decide: true }),
    )
    expect($('[data-test="gl-vote-close"]')).toBeNull()
  })
})

describe('GreenlightPipeline: quadrants, ready, committee', () => {
  it('the exec vote stays shut until all four quadrants are scored; a score is saved', async () => {
    const quad = at('quadrant', {
      pool: [{ ...person(ME, 'Me'), vote: null }],
      tally: { yes: 0, no: 0, abstain: 0, pool: 1 },
    })
    await mountPipeline(answer(quad, { vote: true }))
    expect(text('[data-test="gl-vote-locked"]')).toBe(
      'Score all four quadrants to open the exec vote. Scores can be set at any time.',
    )
    expect($('[data-test="gl-vote-yes"]')).toBeNull()
    expect(text('[data-test="gl-quadrant-production"]')).toContain(
      'Budget against script: can it be made?',
    )

    const scored = {
      ...quad,
      quadrants: quad.quadrants.map((q) => ({ ...q, score: 'strong' })),
    }
    vi.mocked(api.v1GreenlightQuadrantsUpdate).mockResolvedValue(ok(answer(scored, { vote: true })))
    $('[data-test="gl-quadrant-creative"] [data-test="gl-score-strong"]')!.click()
    await flushPromises()
    expect(api.v1GreenlightQuadrantsUpdate).toHaveBeenCalledWith(PROJECT_ID, 'creative', {
      score: 'strong',
    })
    expect($('[data-test="gl-vote-locked"]')).toBeNull()
    expect(text('[data-test="gl-vote-yes"]')).toBe('Exec sign-off')
  })

  it('Ready: "Send" once the check-list is complete; "Needs development" with a note', async () => {
    const ready = at('ready', { devLoops: 1 })
    const first = await mountPipeline(answer(ready))
    expect(text('[data-test="gl-send-hint"]')).toContain('Answer all 22 items')
    expect($('[data-test="gl-send"]')).toBeNull()

    vi.mocked(api.v1GreenlightNeedsDevelopment).mockResolvedValue(
      ok(answer({ ...ready, devLoops: 2 })),
    )
    $('[data-test="gl-needs-dev"]')!.click()
    await flushPromises()
    const note = $('[data-test="gl-needs-dev-note"]') as HTMLTextAreaElement
    note.value = 'Rework the budget'
    note.dispatchEvent(new Event('input'))
    $('[data-test="gl-needs-dev-confirm"]')!.click()
    await flushPromises()
    expect(api.v1GreenlightNeedsDevelopment).toHaveBeenCalledWith(PROJECT_ID, {
      note: 'Rework the budget',
    })
    expect(text('[data-test="gl-devloops"]')).toBe('2 development loops')

    first.unmount()
    const complete = { ...ready, checklist: { ...ready.checklist, answered: 22, complete: true } }
    await mountPipeline(answer(complete))
    expect($$('.pm-button--primary').map((b) => b.textContent?.trim())).toEqual([
      'Send to the greenlight committee',
    ])
    vi.mocked(api.v1GreenlightSend).mockResolvedValue(ok(answer(at('committee'))))
    $('[data-test="gl-send"]')!.click()
    await flushPromises()
    expect(api.v1GreenlightSend).toHaveBeenCalledWith(PROJECT_ID)
  })

  it('Committee: the dossier and the vote; greenlit shows the tally and Reopen for managers', async () => {
    const committee = at('committee', {
      approvers: { initial: [person(ME, 'Me')], gutcheck: [person('u-leo', 'Leo Lara')] },
      votes: [
        { stage: 'initial', round: 1, person: person(ME, 'Me'), value: 'yes' },
        { stage: 'gutcheck', round: 1, person: person('u-leo', 'Leo Lara'), value: 'yes' },
      ],
      pool: [{ ...person(ME, 'Me'), vote: null }],
      tally: { yes: 0, no: 0, abstain: 0, pool: 1 },
    })
    const first = await mountPipeline(answer(committee, { vote: true }))
    expect($$('[data-test="gl-dossier"] dd').map((dd) => dd.textContent?.trim())).toEqual([
      '0/6',
      'Me (Yes)',
      'Leo Lara (Yes)',
      'Creative: Not scored · Finance / ROI: Not scored · Production: Not scored · Business affairs / Legal: Not scored',
      '0/22',
    ])
    expect(text('[data-test="gl-vote-yes"]')).toBe('Approve for production')

    first.unmount()
    const greenlit: PipelineData = {
      ...committee,
      status: 'greenlit',
      round: 1,
      log: [
        {
          id: 'e1',
          stage: 'committee',
          round: 1,
          event: 'greenlit',
          tally: { yes: 2, no: 1, abstain: 0, pool: 3 },
          note: null,
          actor: person(ME, 'Me'),
          createdAt: new Date().toISOString(),
        },
      ],
    }
    await mountPipeline(answer(greenlit, { decide: true }))
    expect(text('[data-test="gl-greenlit"]')).toBe('Greenlit · 2–1')
    expect(text('[data-test="gl-status"]')).toBe('Greenlit')
    expect(text('[data-test="gl-log"] h2')).toBe('Final greenlight decision')
    vi.mocked(api.v1GreenlightReopen).mockResolvedValue(ok(answer({ ...committee, round: 2 })))
    $('[data-test="gl-reopen"]')!.click()
    await confirmYes()
    expect(api.v1GreenlightReopen).toHaveBeenCalledWith(PROJECT_ID, { round: 1 })
  })

  it('Not approved at a stage: ✕ there, "Not approved here" and Reconsider for managers only', async () => {
    const passed = at('gutcheck', {
      status: 'passed',
      droppedAtStage: 'gutcheck',
      log: [
        {
          id: 'e2',
          stage: 'gutcheck',
          round: 1,
          event: 'rejected',
          tally: { yes: 0, no: 1, abstain: 0, pool: 1 },
          note: null,
          actor: person('u-leo', 'Leo Lara'),
          createdAt: new Date().toISOString(),
        },
      ],
    })
    const first = await mountPipeline(answer(passed, { decide: false }))
    expect($('[data-test="gl-step-gutcheck"]')?.dataset.state).toBe('passed')
    expect(text('[data-test="gl-status"]')).toBe('Not approved')
    expect(text('[data-test="gl-passed-here"]')).toBe('Not approved here · 0–1')
    expect($('[data-test="gl-reconsider"]')).toBeNull()
    expect(text('[data-test="gl-log-entry"]')).toContain('Not approved')

    first.unmount()
    await mountPipeline(answer(passed, { decide: true }))
    vi.mocked(api.v1GreenlightReconsider).mockResolvedValue(
      ok(answer(at('gutcheck', { round: 2 }))),
    )
    $('[data-test="gl-reconsider"]')!.click()
    await confirmYes()
    expect(api.v1GreenlightReconsider).toHaveBeenCalledWith(PROJECT_ID, {
      stage: 'gutcheck',
      round: 1,
    })
    expect($('[data-test="gl-step-gutcheck"]')?.dataset.state).toBe('current')
  })
})

describe('GreenlightPipeline: notes', () => {
  it('lists notes with author; the team posts one; delete only where allowed', async () => {
    const withNotes = at('initial', {
      notes: [
        {
          id: 'n1',
          author: person('u-mia', 'Mia Moreno'),
          body: 'Love the script',
          createdAt: new Date().toISOString(),
          editedAt: null,
          can: { edit: false, delete: false },
        },
      ],
    })
    await mountPipeline(answer(withNotes))
    expect(text('[data-test="gl-note"]')).toContain('Mia Moreno')
    expect(text('[data-test="gl-note"]')).toContain('Love the script')
    expect($('[data-test="gl-note-delete"]')).toBeNull()

    vi.mocked(api.v1GreenlightNotesStore).mockResolvedValue(ok(answer(withNotes), 201))
    const field = $('[data-test="gl-note-new"]') as HTMLTextAreaElement
    field.value = 'Budget looks tight'
    field.dispatchEvent(new Event('input'))
    await flushPromises()
    $('[data-test="gl-note-post"]')!.click()
    await flushPromises()
    expect(api.v1GreenlightNotesStore).toHaveBeenCalledWith(PROJECT_ID, {
      body: 'Budget looks tight',
    })
  })
})
