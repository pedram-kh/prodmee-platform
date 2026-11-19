import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { h, ref } from 'vue'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import { setToken } from '@/api/session'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import NewProjectDialog from './NewProjectDialog.vue'
import { useSlateStore, type SlateMeta } from './slateStore'

/*
 * P2-04 re-walk STOP: Create pressed before the format list (/slate/meta) arrived was refused by
 * the browser's own check of the empty, required Formato select: no request, focus moved to it.
 * Until the lists are in, the dialog is busy and Create cannot be pressed.
 */
vi.mock('@/api/generated/prodmee', () => ({
  v1ProjectsStore: vi.fn(),
}))

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const meta = JSON.parse(
  readFileSync(resolve(process.cwd(), '../contracts/slate-meta.json'), 'utf8'),
) as SlateMeta

beforeEach(() => {
  document.body.innerHTML = ''
  setActivePinia(createPinia())
  setToken('uuid|t')
  vi.clearAllMocks()
  vi.mocked(api.v1ProjectsStore).mockResolvedValue(reply(500))
})

function mountDialog() {
  const open = ref(true)
  return mountUi({
    render: () =>
      h(NewProjectDialog, {
        open: open.value,
        'onUpdate:open': (v: boolean) => (open.value = v),
      }),
  })
}

const dialog = () => document.querySelector<HTMLElement>('[role="dialog"]')!
const create = () => document.querySelector<HTMLButtonElement>('[data-test="new-create"]')!
const format = () => document.querySelector<HTMLSelectElement>('[data-test="new-format"]')!
const form = () => document.querySelector<HTMLFormElement>('[data-test="new-project-form"]')!

describe('NewProjectDialog', () => {
  it('is busy, and Create cannot be pressed, until the format list has arrived', async () => {
    mountDialog()
    await flushPromises()
    const title = document.querySelector<HTMLInputElement>('[data-test="new-title"]')!
    title.value = 'Faro'
    title.dispatchEvent(new Event('input'))

    // The lists are not in yet: the Formato select is empty.
    expect(format().options).toHaveLength(0)
    expect(dialog().getAttribute('aria-busy')).toBe('true')
    expect(create().disabled).toBe(true)
    expect(create().getAttribute('aria-busy')).toBe('true')
    create().click()
    form().dispatchEvent(new Event('submit', { cancelable: true }))
    await flushPromises()
    expect(api.v1ProjectsStore).not.toHaveBeenCalled()

    // They arrive: the dialog settles, Formato holds Series, and Create sends.
    useSlateStore().meta = meta
    await flushPromises()
    expect(dialog().hasAttribute('aria-busy')).toBe(false)
    expect(format().value).toBe('c:series')
    expect(format().validity.valueMissing).toBe(false)
    expect(create().disabled).toBe(false)
    await expectNoA11yViolations(document.body)
    create().click()
    await flushPromises()
    expect(api.v1ProjectsStore).toHaveBeenCalledTimes(1)
    expect(vi.mocked(api.v1ProjectsStore).mock.calls[0]?.[0]).toMatchObject({
      title: 'Faro',
      format: { code: 'series' },
    })
  })
})
