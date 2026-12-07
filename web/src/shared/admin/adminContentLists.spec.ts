import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { h } from 'vue'

import * as api from '@/api/generated/prodmee'
import { setToken } from '@/api/session'
import { useContentListsStore } from '@/doors/content/contentListsStore'
import PmConfirm from '@/shared/design-system/PmConfirm.vue'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import AdminContentListsPage from './AdminContentListsPage.vue'

/*
 * P4 run 3 (V4): Admin → Content lists. Add, rename (both names), reorder and hide; nothing is
 * deleted. Each change answers with the lists, which the writers' and producers' screens use too.
 */

vi.mock('qrcode', () => ({ default: { toDataURL: vi.fn(async () => 'data:image/png;base64,QR') } }))
vi.mock('@/api/generated/prodmee', async (original) => ({
  ...(await original<typeof import('@/api/generated/prodmee')>()),
  v1AdminSecondFactorShow: vi.fn(),
  v1AdminSecondFactorVerify: vi.fn(),
  v1AdminContentListsIndex: vi.fn(),
  v1AdminContentListsStore: vi.fn(),
  v1AdminContentListsUpdate: vi.fn(),
  v1AdminContentListsOrder: vi.fn(),
}))

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const later = new Date(Date.now() + 3_600_000).toISOString()
const fresh = reply(200, {
  data: { enrolled: true, enrolmentOpen: false, verifiedUntil: later, lockedUntil: null },
})
const item = (
  code: string,
  nameEn: string,
  nameEs: string,
  over: Record<string, unknown> = {},
) => ({
  code,
  nameEn,
  nameEs,
  builtin: true,
  hidden: false,
  inUse: false,
  ...over,
})
const lists = (formats: object[], genres: object[] = [item('drama', 'Drama', 'Drama')]) =>
  reply(200, { data: { formats, genres } })
const BASE = [item('series', 'Series', 'Serie'), item('film', 'Film', 'Película')]

beforeEach(() => {
  document.body.innerHTML = ''
  setActivePinia(createPinia())
  setToken('uuid|t')
  vi.clearAllMocks()
  vi.mocked(api.v1AdminSecondFactorShow).mockResolvedValue(fresh)
})

async function mountPage() {
  const wrapper = mountUi({ render: () => h('div', [h(AdminContentListsPage), h(PmConfirm)]) })
  await flushPromises()
  return wrapper
}

describe('admin content lists (V4)', () => {
  it('shows both lists with both names and a hidden option marked, accessibly', async () => {
    vi.mocked(api.v1AdminContentListsIndex).mockResolvedValue(
      lists([...BASE, item('vertical', 'Vertical', 'Vertical', { hidden: true, inUse: true })]),
    )
    const wrapper = await mountPage()
    const row = wrapper.get('[data-test="admin-list-row-format-film"]')
    expect(row.text()).toContain('Film')
    expect(row.text()).toContain('Película')
    const hidden = wrapper.get('[data-test="admin-list-row-format-vertical"]')
    expect(hidden.find('[data-test="admin-list-hidden"]').exists()).toBe(true)
    expect(hidden.text()).toContain('In use')
    expect(hidden.find('[data-test="admin-list-show"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="admin-list-row-genre-drama"]').exists()).toBe(true)
    await expectNoA11yViolations(document.body)
  })

  it('hides an option and shares the new lists with the rest of the app', async () => {
    vi.mocked(api.v1AdminContentListsIndex).mockResolvedValue(lists(BASE))
    vi.mocked(api.v1AdminContentListsUpdate).mockResolvedValue(
      lists([BASE[0]!, item('film', 'Film', 'Película', { hidden: true })]),
    )
    const wrapper = await mountPage()
    await wrapper
      .get('[data-test="admin-list-row-format-film"] [data-test="admin-list-hide"]')
      .trigger('click')
    await flushPromises()
    expect(api.v1AdminContentListsUpdate).toHaveBeenCalledWith('format', 'film', { hidden: true })
    expect(
      wrapper
        .find('[data-test="admin-list-row-format-film"] [data-test="admin-list-hidden"]')
        .exists(),
    ).toBe(true)
    // Writers and producers read the same lists: the film option is no longer offered, still named.
    const store = useContentListsStore()
    expect(store.offered('format').map((i) => i.code)).toEqual(['series'])
    expect(store.offered('format', 'film').map((i) => i.code)).toEqual(['series', 'film'])
  })

  it('moves an option by sending the whole new order', async () => {
    vi.mocked(api.v1AdminContentListsIndex).mockResolvedValue(lists(BASE))
    vi.mocked(api.v1AdminContentListsOrder).mockResolvedValue(lists([BASE[1]!, BASE[0]!]))
    const wrapper = await mountPage()
    const first = wrapper.get('[data-test="admin-list-row-format-series"]')
    expect(first.get('[data-test="admin-list-up"]').attributes('disabled')).toBeDefined()
    await first.get('[data-test="admin-list-down"]').trigger('click')
    await flushPromises()
    expect(api.v1AdminContentListsOrder).toHaveBeenCalledWith('format', {
      codes: ['film', 'series'],
    })
  })

  it('adds an option with both names, trimmed; a refusal is shown in the dialog', async () => {
    vi.mocked(api.v1AdminContentListsIndex).mockResolvedValue(lists(BASE))
    vi.mocked(api.v1AdminContentListsStore)
      .mockResolvedValueOnce(
        reply(422, {
          error: {
            code: 'validation_failed',
            fields: { nameEn: ['Another option already has this name.'] },
          },
        }),
      )
      .mockResolvedValue(
        reply(201, {
          data: {
            formats: [...BASE, item('podcast', 'Podcast', 'Pódcast', { builtin: false })],
            genres: [],
          },
        }),
      )
    const wrapper = await mountPage()
    await wrapper.get('[data-test="admin-list-add-format"]').trigger('click')
    await flushPromises()
    const save = () => document.querySelector<HTMLButtonElement>('[data-test="admin-list-save"]')!
    expect(save().disabled).toBe(true)
    const en = document.querySelector<HTMLInputElement>('[data-test="admin-list-name-en"]')!
    const es = document.querySelector<HTMLInputElement>('[data-test="admin-list-name-es"]')!
    en.value = ' Podcast '
    en.dispatchEvent(new Event('input'))
    es.value = 'Pódcast'
    es.dispatchEvent(new Event('input'))
    await flushPromises()
    save().click()
    await flushPromises()
    expect(api.v1AdminContentListsStore).toHaveBeenCalledWith({
      kind: 'format',
      nameEn: 'Podcast',
      nameEs: 'Pódcast',
    })
    expect(document.querySelector('[data-test="admin-list-refusal"]')?.textContent).toContain(
      'Another option already has this name.',
    )
    save().click()
    await flushPromises()
    expect(wrapper.find('[data-test="admin-list-row-format-podcast"]').exists()).toBe(true)
  })
})
