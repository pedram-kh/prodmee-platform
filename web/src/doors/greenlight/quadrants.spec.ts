import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { defineComponent, h } from 'vue'

import * as api from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { createAppI18n } from '@/i18n'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import { provideGreenlight } from './context'
import GreenlightQuadrants from './GreenlightQuadrants.vue'
import { answer, ME, ok, person, pipeline, PROJECT_ID } from './fixtures'
import { joinNames, tallyLine } from './scores'
import type { PipelineAnswer, PipelineCan, PipelineData, QuadrantView } from './types'

/* P3 walk (Pedram's ruling D1–D5): the quadrants scored per person. */

vi.mock('@/api/generated/prodmee', async (original) => ({
  ...(await original<typeof import('@/api/generated/prodmee')>()),
  v1GreenlightQuadrantsUpdate: vi.fn(),
}))

const $ = (sel: string) => document.querySelector<HTMLElement>(sel)
const $$ = (sel: string) => [...document.querySelectorAll<HTMLElement>(sel)]
const text = (el: Element | null) => el?.textContent?.replace(/\s+/g, ' ').trim() ?? ''

const at = '2026-11-27T10:00:00Z'

/** Creative scored by three: the owner (Strong, a note), Mia (OK) and Leo, no longer counted (Weak). */
function scored(): PipelineData {
  const base = pipeline({ stage: 'quadrant' })
  return {
    ...base,
    quadrants: base.quadrants.map((q): QuadrantView =>
      q.quadrant === 'creative'
        ? {
            ...q,
            scores: [
              {
                person: person(ME, 'Me'),
                score: 'strong',
                note: 'Strong voice\nSharp',
                updatedAt: at,
              },
              { person: person('u-mia', 'Mia Moreno'), score: 'ok', note: null, updatedAt: at },
              {
                person: person('u-leo', 'Leo Lara', false),
                score: 'weak',
                note: 'Too long',
                updatedAt: at,
              },
            ],
            tally: { strong: 1, ok: 1, weak: 0 },
            mine: { score: 'strong', note: 'Strong voice\nSharp' },
          }
        : q,
    ),
  }
}

function mountQuadrants(a: PipelineAnswer) {
  const Host = defineComponent({
    setup() {
      const context = provideGreenlight(() => {})
      context.answer.value = a
      return () => h(GreenlightQuadrants)
    },
  })
  return mountUi(Host)
}

beforeEach(() => {
  document.body.innerHTML = ''
  setActivePinia(createPinia())
  setToken('uuid|t')
  setCompany('0192f0c8-0000-7000-8000-00000000000a')
  vi.clearAllMocks()
})

describe('GreenlightQuadrants: per person', () => {
  it("lists everyone's score and note by name, the count among those who count, then the person's own", async () => {
    const wrapper = mountQuadrants(answer(scored()))
    await flushPromises()
    const creative = $('[data-test="gl-quadrant-creative"]')!
    const rows = [...creative.querySelectorAll('[data-test="gl-quadrant-score"]')]
    expect(rows.map((r) => text(r.querySelector('.glq__who')))).toEqual([
      'Me',
      'Mia Moreno',
      'Leo Lara · No longer counted',
    ])
    expect(rows.map((r) => text(r.querySelector('[data-test="gl-quadrant-score-pill"]')))).toEqual([
      'Strong',
      'OK',
      'Weak',
    ])
    expect(rows[2]!.classList).toContain('glq__score--gone')
    // A note keeps its line breaks.
    const note = rows[0]!.querySelector('[data-test="gl-quadrant-score-note"]')!
    expect(note.textContent?.trim()).toBe('Strong voice\nSharp')
    expect(text(creative.querySelector('[data-test="gl-quadrant-tally"]'))).toBe('1 Strong, 1 OK')
    // The person's own control and note.
    const mine = creative.querySelector('[data-test="gl-quadrant-mine"]')!
    expect(
      [...mine.querySelectorAll('[aria-pressed="true"]')].map((b) => b.textContent?.trim()),
    ).toEqual(['Strong'])
    expect(
      (mine.querySelector('[data-test="gl-quadrant-note"]') as HTMLTextAreaElement).value,
    ).toBe('Strong voice\nSharp')
    // A quadrant nobody scored says so, with no count line.
    const finance = $('[data-test="gl-quadrant-finance"]')!
    expect(text(finance.querySelector('[data-test="gl-quadrant-none"]'))).toBe('No scores yet.')
    expect(finance.querySelector('[data-test="gl-quadrant-tally"]')).toBeNull()
    await expectNoA11yViolations(wrapper.element as HTMLElement)
  })

  it('a committee member not on the team (`score` without `run`) scores their own, attaches nothing', async () => {
    const can: Partial<PipelineCan> = { run: false, score: true }
    mountQuadrants(answer(scored(), can))
    await flushPromises()
    expect($$('[data-test="gl-quadrant-mine"]')).toHaveLength(4)
    expect($('[data-test="gl-quadrant-attach"]')).toBeNull()
    expect($('[data-test="gl-quadrant-file-remove"]')).toBeNull()

    const after = scored()
    after.quadrants = after.quadrants.map((q) =>
      q.quadrant === 'finance'
        ? {
            ...q,
            scores: [{ person: person(ME, 'Me'), score: 'weak', note: null, updatedAt: at }],
            tally: { strong: 0, ok: 0, weak: 1 },
            mine: { score: 'weak', note: null },
          }
        : q,
    )
    vi.mocked(api.v1GreenlightQuadrantsUpdate).mockResolvedValue(ok(answer(after, can)))
    ;(
      $('[data-test="gl-quadrant-finance"] [data-test="gl-score-weak"]') as HTMLButtonElement
    ).click()
    await flushPromises()
    expect(api.v1GreenlightQuadrantsUpdate).toHaveBeenCalledWith(PROJECT_ID, 'finance', {
      score: 'weak',
    })
    expect(text($('[data-test="gl-quadrant-finance"] [data-test="gl-quadrant-score-pill"]'))).toBe(
      'Weak',
    )
    expect(text($('[data-test="gl-quadrant-finance"] [data-test="gl-quadrant-tally"]'))).toBe(
      '1 Weak',
    )

    // Their own note, saved when the field is left.
    const field = $(
      '[data-test="gl-quadrant-business"] [data-test="gl-quadrant-note"]',
    ) as HTMLTextAreaElement
    vi.mocked(api.v1GreenlightQuadrantsUpdate).mockResolvedValue(ok(answer(scored(), can)))
    field.dispatchEvent(new Event('focus'))
    field.value = 'Rights are clean'
    field.dispatchEvent(new Event('input'))
    field.dispatchEvent(new Event('blur'))
    await flushPromises()
    expect(api.v1GreenlightQuadrantsUpdate).toHaveBeenLastCalledWith(PROJECT_ID, 'business', {
      note: 'Rights are clean',
    })
  })

  it('without `score`: the scores are shown, no control of their own', async () => {
    mountQuadrants(answer(scored(), { run: false, score: false }))
    await flushPromises()
    expect($$('[data-test="gl-quadrant-score"]')).toHaveLength(3)
    expect($('[data-test="gl-quadrant-mine"]')).toBeNull()
    expect($('[data-test="gl-score-strong"]')).toBeNull()
  })
})

describe('the count line and the names', () => {
  it('in English and Spanish, singular and plural', () => {
    const en = createAppI18n('en').global
    const es = createAppI18n('es').global
    const tally = { strong: 2, ok: 1, weak: 0 }
    expect(tallyLine(en.t, tally)).toBe('2 Strong, 1 OK')
    expect(tallyLine(es.t, tally)).toBe('2 Fuertes, 1 Correcto')
    expect(tallyLine(es.t, { strong: 0, ok: 0, weak: 1 })).toBe('1 Débil')
    expect(tallyLine(en.t, { strong: 0, ok: 0, weak: 0 })).toBe('')
    expect(joinNames(['Ann'], 'en')).toBe('Ann')
    expect(joinNames(['Ann', 'Ben'], 'en')).toBe('Ann and Ben')
    expect(joinNames(['Ann', 'Ben', 'Cid'], 'es')).toBe('Ann, Ben y Cid')
  })
})
