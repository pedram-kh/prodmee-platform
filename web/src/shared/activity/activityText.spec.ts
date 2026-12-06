import { describe, expect, it } from 'vitest'

import { V1CompanyActivityEvent } from '@/api/generated/prodmee'
import en from '@/i18n/en.json'
import es from '@/i18n/es.json'
import { createAppI18n } from '@/i18n'
import { activityText, COMPANY_EVENTS, CONTENT_EVENTS } from './activityText'

type Tree = Record<string, unknown>
const at = (tree: Tree, path: string): unknown =>
  path.split('.').reduce<unknown>((node, key) => (node as Tree | undefined)?.[key], tree)

describe('activity events (plan T5)', () => {
  it("are the API's company events, each with an EN and ES sentence and name", () => {
    expect([...COMPANY_EVENTS].sort()).toEqual(Object.values(V1CompanyActivityEvent).sort())
    for (const code of COMPANY_EVENTS) {
      for (const tree of [en, es] as Tree[]) {
        expect(typeof at(tree, `activity.events.${code}`), code).toBe('string')
        expect(typeof at(tree, `activity.eventNames.${code}`), code).toBe('string')
      }
    }
  })
})

describe('activityText: a project person row (P2-02 walk F3)', () => {
  const row = (event: string, person: { id: string; name: string | null } | null) =>
    ({
      id: 'a1',
      event,
      createdAt: '2026-11-15T10:00:00Z',
      actor: { id: 'u1', name: 'Olga' },
      subject: { type: 'project', id: 'p1', label: 'La frontera' },
      person,
      properties: { person: person?.id },
    }) as never

  it('names the person added and removed, in English and Spanish', () => {
    const mia = { id: 'u2', name: 'Mia' }
    for (const [locale, added, removed] of [
      ['en', 'Olga added Mia to La frontera', 'Olga removed Mia from La frontera'],
      ['es', 'Olga añadió a Mia a La frontera', 'Olga quitó a Mia de La frontera'],
    ] as const) {
      const i18n = createAppI18n(locale)
      const t = i18n.global.t as (key: string, values?: Record<string, unknown>) => string
      expect(activityText(row('project.person_added', mia), t)).toBe(added)
      expect(activityText(row('project.person_removed', mia), t)).toBe(removed)
    }
  })

  it('says "someone" when the account is gone', () => {
    const t = createAppI18n('en').global.t as (
      key: string,
      values?: Record<string, unknown>,
    ) => string
    expect(activityText(row('project.person_added', { id: 'u2', name: null }), t)).toBe(
      'Olga added someone to La frontera',
    )
  })

  // P2-02 half 2 walk G2: a partner's own row names the shared project while it is shared.
  it('a partnership row with no title reads "a project no longer shared", in English and Spanish', () => {
    for (const [locale, text] of [
      ['en', 'a project no longer shared'],
      ['es', 'un proyecto que ya no se comparte'],
    ] as const) {
      const t = createAppI18n(locale).global.t as (
        key: string,
        values?: Record<string, unknown>,
      ) => string
      const entry = {
        id: 'a2',
        event: 'project.link_added',
        createdAt: '2026-11-16T10:00:00Z',
        actor: { id: 'u1', name: 'Gala' },
        subject: { type: 'partnership', id: 'g1', label: null },
        person: null,
        properties: {},
      } as never
      expect(activityText(entry, t)).toContain(text)
    }
  })
})

describe('activityText: a task row (CH-010)', () => {
  it('names a status move by the task statuses, in English and Spanish', () => {
    const row = {
      id: 'a1',
      event: 'task.status_changed',
      createdAt: '2026-12-01T10:00:00Z',
      actor: { id: 'u1', name: 'Olga' },
      subject: { type: 'task', id: 't1', label: 'Send the deck' },
      person: null,
      properties: { from: 'todo', to: 'in_progress' },
    } as never
    const en = createAppI18n('en').global.t
    const es = createAppI18n('es').global.t
    expect(activityText(row, en as never)).toBe(
      'Olga moved the task Send the deck from To do to In progress',
    )
    expect(activityText(row, es as never)).toBe(
      'Olga movió la tarea Send the deck de Por hacer a En curso',
    )
  })
})

describe('content events (P4)', () => {
  it('each of the eighteen has an EN and ES name (run 1: twelve; run 2: the writer’s six answers)', () => {
    expect(CONTENT_EVENTS).toHaveLength(18)
    for (const code of CONTENT_EVENTS) {
      for (const tree of [en, es] as Tree[]) {
        expect(typeof at(tree, `activity.eventNames.${code}`), code).toBe('string')
      }
    }
    const i18n = createAppI18n('es')
    expect(i18n.global.t('activity.eventNames.story.unpublished')).not.toBe(
      'activity.eventNames.story.unpublished',
    )
  })
})

describe('deal events (P4 run 2)', () => {
  const row = (event: string, properties: Record<string, unknown>, actor = true) =>
    ({
      id: 'a1',
      event,
      createdAt: '2026-12-07T10:00:00Z',
      actor: actor ? { id: 'u1', name: 'Olga' } : null,
      subject: { type: 'offer', id: 'o1', label: null },
      person: null,
      properties,
    }) as never
  const en = createAppI18n('en').global.t as (k: string, v?: Record<string, unknown>) => string
  const es = createAppI18n('es').global.t as (k: string, v?: Record<string, unknown>) => string

  it('each of the twelve reads as a plain sentence in both languages', () => {
    const codes = COMPANY_EVENTS.filter((c) => c.startsWith('content.'))
    expect(codes).toHaveLength(12)
    for (const code of codes) {
      for (const t of [en, es]) {
        const text = activityText(row(code, { story: 's1', offer: 'o1' }), t)
        expect(text, code).not.toContain('activity.events')
        expect(text, code).not.toMatch(/[{}]/)
      }
    }
  })

  it("names an offer's deal type and why Prodmee paused one", () => {
    expect(
      activityText(
        row('content.offer_made', {
          story: 's1',
          offer: 'o1',
          deal_type: 'option',
          exclusive: true,
        }),
        en,
      ),
    ).toBe('Olga made an offer on a story (Option)')
    expect(
      activityText(
        row('content.offer_made', { story: 's1', offer: 'o1', deal_type: 'writing_fee' }),
        es,
      ),
    ).toBe('Olga hizo una oferta por una historia (Encargo de escritura)')
    expect(
      activityText(
        row('content.offer_frozen', { story: 's1', offer: 'o1', reason: 'optioned' }, false),
        en,
      ),
    ).toBe('An offer on a story was paused: the story is under option elsewhere')
    expect(
      activityText(row('content.offer_accepted', { story: 's1', offer: 'o1', project: 'p1' }), en),
    ).toBe('Olga accepted an offer on a story: it is now a project')
  })
})
