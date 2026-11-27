import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { defineComponent, h, ref } from 'vue'

import * as api from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import { provideGreenlight } from './context'
import GreenlightChecklistDialog from './GreenlightChecklistDialog.vue'
import GreenlightIntakeDialog from './GreenlightIntakeDialog.vue'
import { answer, ok, pipeline, PROJECT_ID } from './fixtures'
import type { PipelineAnswer } from './types'

/* P3 A7: the intake form and the 22-document check-list, with what they save. */

vi.mock('@/api/generated/prodmee', async (original) => ({
  ...(await original<typeof import('@/api/generated/prodmee')>()),
  v1GreenlightIntake: vi.fn(),
  v1GreenlightChecklist: vi.fn(),
}))

const $ = (sel: string) => document.querySelector<HTMLElement>(sel)
const $$ = (sel: string) => [...document.querySelectorAll<HTMLElement>(sel)]

/** A dialog inside a pipeline context, opened. */
async function mountDialog(
  dialog: unknown,
  a: PipelineAnswer,
  props: Record<string, unknown> = {},
  locale: 'en' | 'es' = 'en',
) {
  const open = ref(true)
  const Host = defineComponent({
    setup() {
      const context = provideGreenlight(() => {})
      context.answer.value = a
      return () =>
        h(dialog as never, {
          open: open.value,
          'onUpdate:open': (v: boolean) => (open.value = v),
          ...props,
        })
    },
  })
  // The watch on `open` fills the form when it opens: open it after mounting.
  open.value = false
  const wrapper = mountUi(Host, {}, locale)
  await flushPromises()
  open.value = true
  await flushPromises()
  return { wrapper, open }
}

function type(sel: string, value: string): void {
  const el = $(sel) as HTMLInputElement
  el.value = value
  el.dispatchEvent(new Event('input'))
}

beforeEach(() => {
  document.body.innerHTML = ''
  setActivePinia(createPinia())
  setToken('uuid|t')
  setCompany('0192f0c8-0000-7000-8000-00000000000a')
  vi.clearAllMocks()
})

describe('GreenlightIntakeDialog', () => {
  it('three sections, the six required fields starred, the 17 documents, no "Step"', async () => {
    await mountDialog(GreenlightIntakeDialog, answer(pipeline()))
    const dialog = $('[role="dialog"]')!
    expect(dialog.querySelector('h2')?.textContent?.trim()).toBe('Project intake form')
    expect(dialog.textContent).not.toMatch(/Step \d/)
    expect($$('.gli__heading').map((x) => x.textContent?.trim())).toEqual([
      'Business affairs',
      'Finance · final confirmed financing',
      'CAP project evaluation · initial requirements',
    ])
    const starred = $$('.pm-field__label')
      .map((l) => l.textContent?.trim() ?? '')
      .filter((l) => l.endsWith(' *'))
    expect(starred).toEqual([
      'Producer(s) *',
      'Director *',
      'Writer(s) *',
      'Production company *',
      'Genre *',
      'Total budget *',
    ])
    expect($$('[data-test^="gl-provided-"]')).toHaveLength(17)
    await expectNoA11yViolations(dialog)
  })

  it('fills empty fields from the project and sends only what changed (and what was offered)', async () => {
    const stored = pipeline({
      intake: { ...pipeline().intake, fields: { director: 'Ana Ruiz' } },
    })
    const { open } = await mountDialog(GreenlightIntakeDialog, answer(stored))
    expect(($('[data-test="gl-intake-genre"]') as HTMLInputElement).value).toBe('Drama')
    expect(($('[data-test="gl-intake-prodco"]') as HTMLInputElement).value).toBe('Acme Films')
    expect(($('[data-test="gl-intake-director"]') as HTMLInputElement).value).toBe('Ana Ruiz')
    expect($('[data-test="gl-intake-prefilled"]')).not.toBeNull()

    type('[data-test="gl-intake-producers"]', 'Pía Pérez')
    $('[data-test="gl-provided-script"]')!.click()
    await flushPromises()
    expect($('[data-test="gl-provided-script"]')?.getAttribute('aria-pressed')).toBe('true')
    vi.mocked(api.v1GreenlightIntake).mockResolvedValue(ok(answer(stored)))
    $('[data-test="gl-intake-save"]')!.click()
    await flushPromises()
    expect(api.v1GreenlightIntake).toHaveBeenCalledWith(PROJECT_ID, {
      fields: {
        producers: 'Pía Pérez',
        prodco: 'Acme Films',
        genre: 'Drama',
        logline: 'A town waits for rain.',
      },
      documentsProvided: ['script'],
    })
    expect(open.value).toBe(false)
  })

  it('read-only without `run`: no save, the fields cannot be typed in, nothing offered', async () => {
    const a = answer(pipeline({ intake: { ...pipeline().intake, prefill: null } }), { run: false })
    await mountDialog(GreenlightIntakeDialog, a)
    expect($('[data-test="gl-intake-save"]')).toBeNull()
    expect(($('[data-test="gl-intake-producers"]') as HTMLInputElement).readOnly).toBe(true)
    expect(($('[data-test="gl-provided-script"]') as HTMLButtonElement).disabled).toBe(true)
    expect(($('[data-test="gl-intake-genre"]') as HTMLInputElement).value).toBe('')
    expect($('[role="dialog"]')?.textContent).toContain(
      "Only the project's team edits the intake form.",
    )
  })
})

describe('GreenlightChecklistDialog', () => {
  it('22 items with their acceptance notes; a choice is saved at once as an explicit value', async () => {
    const a = answer(pipeline())
    await mountDialog(GreenlightChecklistDialog, a)
    expect($$('li[data-test^="gl-check-"]')).toHaveLength(22)
    expect($('[data-test="gl-check-1"]')?.textContent).toContain('1. Intake form')
    expect($('[data-test="gl-check-1"]')?.textContent).toContain(
      'Completed and approved by Film Committee',
    )
    expect($('[data-test="gl-checklist-summary"]')?.textContent?.trim()).toBe(
      '0 of 22 answered · 0 flagged',
    )
    await expectNoA11yViolations($('[role="dialog"]')!)

    const answered = pipeline()
    answered.checklist = {
      ...answered.checklist,
      answered: 1,
      flags: 1,
      items: answered.checklist.items.map((i) =>
        i.itemNo === 1 ? { ...i, received: 'yes', result: 'flag' } : i,
      ),
    }
    vi.mocked(api.v1GreenlightChecklist).mockResolvedValue(ok(answer(answered)))
    $('[data-test="gl-check-1"] [data-test="gl-received-yes"]')!.click()
    await flushPromises()
    expect(api.v1GreenlightChecklist).toHaveBeenCalledWith(PROJECT_ID, 1, { received: 'yes' })
    expect(
      $('[data-test="gl-check-1"] [data-test="gl-received-yes"]')?.getAttribute('aria-pressed'),
    ).toBe('true')
    expect($('[data-test="gl-checklist-summary"]')?.textContent?.trim()).toBe(
      '1 of 22 answered · 1 flagged',
    )

    // Walk F5: the note is a multi-line field (2000 at most) that grows with its text; line
    // breaks are kept.
    const note = $('[data-test="gl-check-2"] [data-test="gl-check-note"]') as HTMLTextAreaElement
    expect(note.tagName).toBe('TEXTAREA')
    expect(note.getAttribute('maxlength')).toBe('2000')
    expect(note.getAttribute('rows')).toBe('1')
    Object.defineProperty(note, 'scrollHeight', { configurable: true, value: 96 })
    note.dispatchEvent(new Event('focus'))
    note.value = 'Logline still missing\nAsk the writer'
    note.dispatchEvent(new Event('input'))
    expect(note.style.height).toBe('96px')
    note.dispatchEvent(new Event('blur'))
    await flushPromises()
    expect(api.v1GreenlightChecklist).toHaveBeenLastCalledWith(PROJECT_ID, 2, {
      note: 'Logline still missing\nAsk the writer',
    })
  })

  it('leaving a note and clicking a choice at once saves both, one after the other', async () => {
    const a = answer(pipeline())
    await mountDialog(GreenlightChecklistDialog, a)
    let release: () => void = () => {}
    vi.mocked(api.v1GreenlightChecklist).mockImplementationOnce(
      () => new Promise((resolve) => (release = () => resolve(ok(a)))),
    )
    vi.mocked(api.v1GreenlightChecklist).mockResolvedValue(ok(a))
    const note = $('[data-test="gl-check-4"] [data-test="gl-check-note"]') as HTMLTextAreaElement
    note.dispatchEvent(new Event('focus'))
    note.value = 'Signed'
    note.dispatchEvent(new Event('input'))
    note.dispatchEvent(new Event('blur'))
    await flushPromises()
    const yes = $('[data-test="gl-check-4"] [data-test="gl-received-yes"]') as HTMLButtonElement
    // Still enabled while the note is being saved.
    expect(yes.disabled).toBe(false)
    yes.click()
    await flushPromises()
    expect(api.v1GreenlightChecklist).toHaveBeenCalledTimes(1)
    release()
    await flushPromises()
    expect(vi.mocked(api.v1GreenlightChecklist).mock.calls).toEqual([
      [PROJECT_ID, 4, { note: 'Signed' }],
      [PROJECT_ID, 4, { received: 'yes' }],
    ])
  })

  it('read-only without `run`: a note is shown with its line breaks', async () => {
    const withNote = pipeline()
    withNote.checklist = {
      ...withNote.checklist,
      items: withNote.checklist.items.map((i) =>
        i.itemNo === 3 ? { ...i, note: 'Draft 4\nPolish pending' } : i,
      ),
    }
    await mountDialog(GreenlightChecklistDialog, answer(withNote, { run: false }), {
      send: vi.fn(),
    })
    expect(
      ($('[data-test="gl-check-1"] [data-test="gl-received-yes"]') as HTMLButtonElement).disabled,
    ).toBe(true)
    expect($('[data-test="gl-check-note"]')).toBeNull()
    const shown = $('[data-test="gl-check-3"] [data-test="gl-check-note-text"]')!
    expect(shown.textContent?.trim()).toBe('Draft 4\nPolish pending')
    expect(shown.classList).toContain('glc__said')
    // Only the team sends.
    expect($('[data-test="gl-checklist-send"]')).toBeNull()
  })

  it('walk F6: at Ready the footer has "Send", disabled with the items left until all 22 are answered', async () => {
    const send = vi.fn().mockResolvedValue(true)
    const ready = pipeline({ stage: 'ready' })
    ready.checklist = { ...ready.checklist, answered: 15 }
    const first = await mountDialog(GreenlightChecklistDialog, answer(ready), { send })
    const button = $('[data-test="gl-checklist-send"]') as HTMLButtonElement
    expect(button.textContent?.trim()).toBe('Send to the greenlight committee')
    expect(button.classList).toContain('pm-button--success')
    expect(button.disabled).toBe(true)
    expect($('[data-test="gl-checklist-send-left"]')?.textContent?.trim()).toBe(
      '7 items left to answer',
    )
    await expectNoA11yViolations($('[role="dialog"]')!)
    first.wrapper.unmount()
    document.body.innerHTML = ''

    // Not at Ready: no Send in the footer.
    const early = await mountDialog(
      GreenlightChecklistDialog,
      answer(pipeline({ stage: 'quadrant' })),
      {
        send,
      },
    )
    expect($('[data-test="gl-checklist-send"]')).toBeNull()
    early.wrapper.unmount()
    document.body.innerHTML = ''

    const complete = pipeline({ stage: 'ready' })
    complete.checklist = { ...complete.checklist, answered: 22, complete: true }
    const { open } = await mountDialog(GreenlightChecklistDialog, answer(complete), { send })
    expect($('[data-test="gl-checklist-send-left"]')).toBeNull()
    const enabled = $('[data-test="gl-checklist-send"]') as HTMLButtonElement
    expect(enabled.disabled).toBe(false)
    enabled.click()
    await flushPromises()
    expect(send).toHaveBeenCalledOnce()
    expect(open.value).toBe(false)
  })

  it('Spanish: the items left, singular and plural', async () => {
    const one = pipeline({ stage: 'ready' })
    one.checklist = { ...one.checklist, answered: 21 }
    const first = await mountDialog(GreenlightChecklistDialog, answer(one), { send: vi.fn() }, 'es')
    expect($('[data-test="gl-checklist-send-left"]')?.textContent?.trim()).toBe(
      'Falta 1 punto por responder',
    )
    first.wrapper.unmount()
    document.body.innerHTML = ''
    const seven = pipeline({ stage: 'ready' })
    seven.checklist = { ...seven.checklist, answered: 15 }
    await mountDialog(GreenlightChecklistDialog, answer(seven), { send: vi.fn() }, 'es')
    expect($('[data-test="gl-checklist-send-left"]')?.textContent?.trim()).toBe(
      'Faltan 7 puntos por responder',
    )
  })
})
