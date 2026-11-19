import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import type { PreproResource } from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import ProjectPrepro from './ProjectPrepro.vue'
import { detail } from './fixtures'

/* P2-05 B-S4: pre-production lists and folders (QB3 = B, C4, DB-9). */

vi.mock('@/api/generated/prodmee', async (original) => ({
  ...(await original<typeof import('@/api/generated/prodmee')>()),
  v1ProjectsPreproIndex: vi.fn(),
  v1ProjectsPreproStore: vi.fn(),
  v1ProjectsPreproUpdate: vi.fn(),
  v1ProjectsPreproDestroy: vi.fn(),
  v1ProjectsDocumentsIndex: vi.fn(),
}))

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const lists = (over: Partial<PreproResource> = {}): PreproResource => ({
  currency: 'EUR',
  exponent: 2,
  seesCosts: true,
  items: [
    {
      id: 'i1',
      list: 'cast',
      name: 'Ana Torres',
      detail: 'Lead',
      costMinor: 500000,
      can: { remove: true },
    },
  ],
  can: { edit: true, setCost: true },
  ...over,
})

async function mountPrepro(data: PreproResource) {
  vi.mocked(api.v1ProjectsPreproIndex).mockResolvedValue(reply(200, { data }))
  vi.mocked(api.v1ProjectsDocumentsIndex).mockResolvedValue(
    reply(200, {
      data: [],
      meta: {
        collections: [{ key: 'prepro_breakdown', types: ['application/pdf'], limit: 20 }],
        perCollection: 20,
      },
    }),
  )
  const wrapper = mountUi(ProjectPrepro, { props: { project: detail() } })
  await flushPromises()
  return wrapper
}

beforeEach(() => {
  document.body.innerHTML = ''
  setActivePinia(createPinia())
  setToken('uuid|t')
  setCompany('0192f0c8-0000-7000-8000-00000000000a')
  vi.clearAllMocks()
})

describe('ProjectPrepro', () => {
  it('four lists with costs for the owner; the folders load as the prepro section', async () => {
    const wrapper = await mountPrepro(lists())
    expect(wrapper.findAll('h3.depth__subtitle').map((h) => h.text())).toEqual([
      'Cast · 1',
      'Crew · 0',
      'Locations · 0',
      'Equipment · 0',
    ])
    expect((wrapper.get('[data-test="prepro-cost"]').element as HTMLInputElement).value).toBe(
      '5000.00',
    )
    expect(api.v1ProjectsDocumentsIndex).toHaveBeenCalledWith('p1', { section: 'prepro' })
    expect(wrapper.text()).toContain('Pre-production documents')
    expect(wrapper.text()).toContain('Script breakdown')
    await expectNoA11yViolations(wrapper.element)
  })

  it('C4: a partner with edit adds items with no cost field and never sends a cost', async () => {
    const wrapper = await mountPrepro(lists({ can: { edit: true, setCost: false } }))
    expect(wrapper.find('[data-test="prepro-cost"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="prepro-new-cost"]').exists()).toBe(false)
    expect(wrapper.get('[data-test="prepro-cost-read"]').text()).toBe('€5,000.00')
    vi.mocked(api.v1ProjectsPreproStore).mockResolvedValue(reply(200, { data: lists() }))
    const form = wrapper.get('[data-test="prepro-form-crew"]')
    await form.get('[data-test="prepro-new-name"]').setValue('Gaffer')
    await form.trigger('submit')
    await flushPromises()
    expect(api.v1ProjectsPreproStore).toHaveBeenCalledWith('p1', {
      list: 'crew',
      name: 'Gaffer',
      detail: null,
    })
  })

  it('QB3 = B: an external sees names and details, no costs, no forms', async () => {
    const wrapper = await mountPrepro(
      lists({
        currency: null,
        seesCosts: false,
        items: [
          {
            id: 'i1',
            list: 'cast',
            name: 'Ana',
            detail: 'Lead',
            costMinor: null,
            can: { remove: false },
          },
        ],
        can: { edit: false, setCost: false },
      }),
    )
    expect(wrapper.text()).toContain('Ana')
    expect(wrapper.find('[data-test="prepro-cost-read"]').exists()).toBe(false)
    expect(wrapper.find('form').exists()).toBe(false)
    expect(wrapper.text()).not.toContain('Costs count as spent')
  })

  it('the owner adds an item with a cost in minor units', async () => {
    const wrapper = await mountPrepro(lists())
    vi.mocked(api.v1ProjectsPreproStore).mockResolvedValue(reply(200, { data: lists() }))
    const form = wrapper.get('[data-test="prepro-form-locations"]')
    await form.get('[data-test="prepro-new-name"]').setValue('Beach')
    await form.get('[data-test="prepro-new-cost"]').setValue('1.250,75')
    await form.trigger('submit')
    await flushPromises()
    expect(api.v1ProjectsPreproStore).toHaveBeenCalledWith('p1', {
      list: 'locations',
      name: 'Beach',
      detail: null,
      costMinor: 125075,
    })
  })
})
