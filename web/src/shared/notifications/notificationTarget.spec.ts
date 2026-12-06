import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import type { NotificationResource } from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { useAuthStore } from '@/shared/auth/authStore'
import { useCompanyStore } from '@/shared/company/companyStore'
import {
  CONTENT_ACCESS_TYPES,
  CONTENT_OFFER_TYPES,
  leadsSomewhere,
  notificationTarget,
} from './notificationTarget'

/* P3 A8: the five greenlight notifications lead to the pipeline (or the Greenlight page). */

vi.mock('@/api/generated/prodmee', async (original) => ({
  ...(await original<typeof import('@/api/generated/prodmee')>()),
  v1GreenlightShow: vi.fn(),
  v1ProjectsShow: vi.fn(),
  v1TasksShow: vi.fn(),
  v1EventsShow: vi.fn(),
}))

const ACME = '0192f0c8-0000-7000-8000-00000000000a'
const BETA = '0192f0c8-0000-7000-8000-00000000000b'
const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never

function note(
  type: string,
  data: Record<string, unknown> = { project: 'p1' },
): NotificationResource {
  return {
    id: 'n1',
    type,
    data,
    company: { id: ACME, name: 'Acme Films' },
    readAt: null,
    createdAt: '2026-11-27T10:00:00Z',
  } as unknown as NotificationResource
}

const pipelineAnswer = (openProject: boolean) =>
  reply(200, { data: { project: { id: 'p1' }, pipeline: null, can: { openProject } } })

beforeEach(() => {
  setActivePinia(createPinia())
  setToken('uuid|t')
  setCompany(BETA)
  const company = useCompanyStore()
  company.companies = [
    { id: ACME, name: 'Acme Films', role: 'member' },
    { id: BETA, name: 'Beta Studio', role: 'owner' },
  ] as never
  company.select(BETA)
  vi.clearAllMocks()
})

describe('greenlight notification targets', () => {
  const projectTypes = [
    'greenlight_vote_needed',
    'greenlight_decided',
    'greenlight_needs_development',
    'greenlight_approver_named',
  ]

  it('every greenlight type leads somewhere', () => {
    for (const type of [...projectTypes, 'greenlight_committee_added'])
      expect(leadsSomewhere(note(type)), type).toBe(true)
  })

  it.each(projectTypes)(
    '%s: the pipeline page for someone on the project too (CH-007 F6), in its company',
    async (type) => {
      vi.mocked(api.v1GreenlightShow).mockResolvedValue(pipelineAnswer(true))
      expect(await notificationTarget(note(type))).toBe('/greenlight/p1')
      expect(api.v1GreenlightShow).toHaveBeenCalledWith('p1', { headers: { 'X-Company': ACME } })
      expect(useCompanyStore().activeId).toBe(ACME)
    },
  )

  it('the pipeline-only page for an approver or committee member not on the project', async () => {
    vi.mocked(api.v1GreenlightShow).mockResolvedValue(pipelineAnswer(false))
    expect(await notificationTarget(note('greenlight_vote_needed'))).toBe('/greenlight/p1')
  })

  it('a pipeline they can no longer see: the notifications page, the company unchanged', async () => {
    vi.mocked(api.v1GreenlightShow).mockResolvedValue(reply(404, {}))
    expect(await notificationTarget(note('greenlight_decided'))).toBe('/notifications')
    expect(useCompanyStore().activeId).toBe(BETA)
  })

  it('put on the committee: the Greenlight page of that company', async () => {
    expect(await notificationTarget(note('greenlight_committee_added', {}))).toBe('/greenlight')
    expect(api.v1GreenlightShow).not.toHaveBeenCalled()
    expect(useCompanyStore().activeId).toBe(ACME)
  })
})

// CH-010: a task notice opens the task on the Tasks page of the notification's company, when the
// person still sees it (asked there first); otherwise the notifications page.
describe('task notification targets', () => {
  const types = [
    'task_assigned',
    'task_due_tomorrow',
    'task_commented',
    'task_assignee_lost_access',
  ]

  it("lead to the task, asked in the notification's company, which becomes active", async () => {
    for (const type of types) {
      expect(leadsSomewhere(note(type, { task: 't1' }))).toBe(true)
    }
    vi.mocked(api.v1TasksShow).mockResolvedValue(reply(200, { data: { id: 't1' } }))
    expect(await notificationTarget(note('task_assigned', { task: 't1' }))).toBe('/tasks?task=t1')
    expect(api.v1TasksShow).toHaveBeenCalledWith('t1', { headers: { 'X-Company': ACME } })
    expect(useCompanyStore().activeId).toBe(ACME)
  })

  it('lead to the notifications page when the task is gone or out of sight, keeping the company', async () => {
    vi.mocked(api.v1TasksShow).mockResolvedValue(reply(404, {}))
    expect(await notificationTarget(note('task_due_tomorrow', { task: 't1' }))).toBe(
      '/notifications',
    )
    expect(await notificationTarget(note('task_commented', {}))).toBe('/notifications')
    expect(useCompanyStore().activeId).toBe(BETA)
  })
})

// CH-010 part B: an invitation opens the event on the calendar at its day (in the person's zone),
// in the notification's company, when the person still sees it.
describe('event invitation target', () => {
  it("leads to the event at its day, asked in the notification's company", async () => {
    useAuthStore().user = { id: 'u1', name: 'Ana', timeZone: 'America/Mexico_City' } as never
    expect(leadsSomewhere(note('event_invited', { event: 'e1' }))).toBe(true)
    vi.mocked(api.v1EventsShow).mockResolvedValue(
      reply(200, { data: { id: 'e1', allDay: false, startsAt: '2027-03-11T05:30:00Z' } }),
    )
    expect(await notificationTarget(note('event_invited', { event: 'e1' }))).toBe(
      '/calendar?event=e1&day=2027-03-10',
    )
    expect(api.v1EventsShow).toHaveBeenCalledWith('e1', { headers: { 'X-Company': ACME } })
    expect(useCompanyStore().activeId).toBe(ACME)
  })

  it('leads to the notifications page when the event is gone or out of sight', async () => {
    vi.mocked(api.v1EventsShow).mockResolvedValue(reply(404, {}))
    expect(await notificationTarget(note('event_invited', { event: 'e1' }))).toBe('/notifications')
    expect(useCompanyStore().activeId).toBe(BETA)
  })
})

describe('content_story_unpublished (P4)', () => {
  it("leads to the writer's story page, whatever the active company", async () => {
    const n = {
      ...note('content_story_unpublished', { story: 's1', title: 'La frontera' }),
      company: null,
    }
    expect(leadsSomewhere(n as never)).toBe(true)
    expect(await notificationTarget(n as never)).toBe('/write/stories/s1')
    expect(useCompanyStore().activeId).toBe(BETA)
  })

  it('without a story id: My content', async () => {
    expect(await notificationTarget(note('content_story_unpublished', {}))).toBe('/write')
  })
})

describe('deal and access notices (P4 run 2)', () => {
  const writers = (type: string, data: Record<string, unknown>) =>
    ({ ...note(type, data), company: null }) as never

  it("a writer's offer notice opens the offer room; a request opens the story page", async () => {
    for (const type of CONTENT_OFFER_TYPES) {
      const n = writers(type, { story: 's1', offer: 'o1' })
      expect(leadsSomewhere(n), type).toBe(true)
      expect(await notificationTarget(n), type).toBe('/write/offers/o1')
    }
    expect(await notificationTarget(writers('content_access_requested', { story: 's1' }))).toBe(
      '/write/stories/s1',
    )
    // The writer's routes need no company: the active one is left alone.
    expect(useCompanyStore().activeId).toBe(BETA)
  })

  it("a producer's notice opens its company's deal room or story page, in that company", async () => {
    for (const type of CONTENT_OFFER_TYPES) {
      useCompanyStore().select(BETA)
      expect(await notificationTarget(note(type, { story: 's1', offer: 'o1' })), type).toBe(
        '/content/offers/o1',
      )
      expect(useCompanyStore().activeId).toBe(ACME)
    }
    for (const type of CONTENT_ACCESS_TYPES) {
      expect(leadsSomewhere(note(type, { story: 's1' })), type).toBe(true)
      expect(await notificationTarget(note(type, { story: 's1' })), type).toBe(
        '/content/stories/s1',
      )
    }
  })

  it('a company the person is no longer in leads to the notifications page', async () => {
    const n = {
      ...note('content_offer_accepted', { story: 's1', offer: 'o1' }),
      company: { id: '0192f0c8-0000-7000-8000-0000000000ff', name: 'Gone' },
    }
    expect(await notificationTarget(n as never)).toBe('/notifications')
    expect(useCompanyStore().activeId).toBe(BETA)
  })

  it('every new type has its text and its settings label, in English and Spanish', async () => {
    const { default: en } = await import('@/i18n/en.json')
    const { default: es } = await import('@/i18n/es.json')
    for (const type of [...CONTENT_OFFER_TYPES, ...CONTENT_ACCESS_TYPES]) {
      for (const tree of [en, es] as unknown as Record<
        string,
        Record<string, Record<string, unknown>>
      >[]) {
        expect(typeof tree['notifications']!['types']![type], type).toBe('string')
        expect(typeof tree['preferences']!['types']![type], type).toBe('string')
      }
    }
  })
})
